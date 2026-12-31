<?php

namespace Tests\Feature\Admin\Monitoring;

use App\Jobs\CostSoldLines;
use App\Jobs\SendOwnerDailyReport;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Services\Admin\Monitoring\AlertEvaluator;
use App\Services\Admin\Monitoring\AlertKind;
use App\Services\Admin\Monitoring\QueueInspector;
use App\Support\HealthReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\RedisQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\Feature\MonitoringFixtures;
use Tests\TestCase;

/**
 * Wave V review, S1: the owners' nightly reports are dispatched with ->delay() (OwnerDailyReports), so on Redis they
 * wait in the sorted set `queues:reports:delayed` and only a worker moves them to the list. With `queue-reports` dead
 * the list stays empty, and an age read from the head of the list alone was null: /health said ok and
 * `reports_queue_age` found nothing, forty minutes into a night without reports. The age is now "overdue since": the
 * longest a job has been due and not started, over the list, the delayed set (score = the moment it becomes due) and
 * the reserved set (score = the moment its reservation ran out: a worker that died in the middle of a job; N3).
 *
 * This suite runs without Redis (phpunit.xml), so the three keys are an in-memory double that answers the two
 * commands QueueInspector sends as Redis does. What is in them is Laravel's own: the payload of
 * RedisQueue::createPayload and the score of RedisQueue::availableAt, written at the moment of the dispatch, the way
 * LuaScripts::later, ::migrateExpiredJobs and ::pop leave them.
 * The same cases on a real Redis, through Laravel's own dispatch and pop: tests/Redis (the "Redis" testsuite).
 */
class StalledQueueOverdueAgeTest extends TestCase
{
    use MonitoringFixtures;
    use RefreshDatabase;

    private StalledQueueRedisDouble $redis;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        HealthReport::beat();
        config([
            'queue.default' => 'redis', 'orders.reports.queue' => 'reports',
            'health.queue_backlog_warn' => 500, 'health.reports_backlog_warn' => 0, 'health.sweep_backlog_warn' => 0,
            'health.reports_age_warn_minutes' => 30, 'health.sweep_age_warn_minutes' => 15,
        ]);
        AlertRule::ensureAll();

        $this->redis = new StalledQueueRedisDouble;
        Redis::shouldReceive('connection')->andReturn($this->redis);
        // What LuaScripts::size counts: the list, the delayed set and the reserved set
        Queue::shouldReceive('size')->andReturnUsing(fn (?string $queue = null) => $this->redis->size('queues:' . ($queue ?? 'default')));
    }

    private function inspector(): QueueInspector
    {
        return app(QueueInspector::class);
    }

    /**
     * Laravel's payload and score for a job dispatched `$agoSeconds` ago with ->delay($delay) (null: no delay).
     *
     * @return array{string, int}
     */
    private function dispatched(object $job, string $queue, int $agoSeconds, ?int $delay): array
    {
        $redisQueue = new RedisQueue(app('redis'), 'default');
        $redisQueue->setContainer(app());
        $createPayload = new \ReflectionMethod($redisQueue, 'createPayload');
        $availableAt = new \ReflectionMethod($redisQueue, 'availableAt');

        $this->travel(-$agoSeconds)->seconds();
        try {
            return [(string) $createPayload->invoke($redisQueue, $job, $queue, '', $delay), (int) $availableAt->invoke($redisQueue, $delay ?? 0)];
        } finally {
            $this->travelBack();
        }
    }

    /** LuaScripts::later: the job waits in the delayed set until its score. */
    private function delayed(object $job, string $queue, int $agoSeconds, int $delay): void
    {
        [$payload, $score] = $this->dispatched($job, $queue, $agoSeconds, $delay);
        $this->redis->zsets["queues:{$queue}:delayed"][$payload] = $score;
    }

    /** LuaScripts::push, or LuaScripts::migrateExpiredJobs once a worker moved a due job: the payload as it was. */
    private function ready(object $job, string $queue, int $agoSeconds, ?int $delay = null): void
    {
        [$payload] = $this->dispatched($job, $queue, $agoSeconds, $delay);
        $this->redis->lists["queues:{$queue}"][] = $payload;
    }

    /** LuaScripts::pop: taken `$takenAgoSeconds` ago by a worker whose connection has `$retryAfter`. */
    private function reserved(object $job, string $queue, int $takenAgoSeconds, int $retryAfter): void
    {
        [$payload] = $this->dispatched($job, $queue, $takenAgoSeconds, null);
        $decoded = json_decode($payload, true);
        $decoded['attempts']++;
        $this->redis->zsets["queues:{$queue}:reserved"][json_encode($decoded)] = time() - $takenAgoSeconds + $retryAfter;
    }

    private function report(int $store): SendOwnerDailyReport
    {
        return new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, $store, '2027-01-04', $store);
    }

    public function test_reports_nobody_moved_out_of_the_delayed_set_are_seen_by_health_and_by_the_rule(): void
    {
        $this->onlyRule(AlertKind::REPORTS_QUEUE_AGE);
        // The reviewer's probe: twenty stores' reports dispatched forty minutes ago, five a second, and no worker
        for ($place = 0; $place < 20; $place++) {
            $this->delayed($this->report($place + 1), 'reports', 40 * 60, intdiv($place, 5));
        }
        $this->assertSame([], $this->redis->lists);
        $this->assertCount(20, $this->redis->zsets['queues:reports:delayed']);

        $age = $this->inspector()->oldestAgeSeconds('reports');
        $this->assertNotNull($age);
        $this->assertEqualsWithDelta(40 * 60, $age, 3);

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.queue.status', 'backlog')
            ->assertJsonPath('checks.queue.reports_backlog', 20)
            ->assertJsonPath('checks.queue.reports_oldest_age_seconds', fn (int $seconds) => abs($seconds - 40 * 60) <= 3);

        $this->assertSame(1, app(AlertEvaluator::class)->run()['opened']);
        $alert = Alert::query()->sole();
        $this->assertSame(['reports_queue_age', 'reports', 'warning', 20], [$alert->kind, $alert->subject_key, $alert->severity, $alert->details['size']]);
        $this->assertStringContainsString('40 daqiqadan beri', $alert->title);
    }

    public function test_a_report_dispatched_with_no_delay_at_all_waits_in_the_delayed_set_too(): void
    {
        // ->delay(0), the first five stores of a wave: Laravel still writes it to the delayed set
        $this->delayed($this->report(1), 'reports', 31 * 60, 0);

        $this->assertEqualsWithDelta(31 * 60, $this->inspector()->oldestAgeSeconds('reports'), 3);
        $this->getJson('/health')->assertJsonPath('checks.queue.status', 'backlog');
    }

    public function test_reports_that_wait_for_their_turn_are_not_overdue(): void
    {
        $this->onlyRule(AlertKind::REPORTS_QUEUE_AGE);
        // Ten seconds into the wave of 2000 stores: fifty are due (the oldest for ten seconds), 1950 are not yet
        for ($place = 0; $place < 2000; $place++) {
            $this->delayed($this->report($place + 1), 'reports', 10, intdiv($place, 5));
        }
        $this->assertEqualsWithDelta(10, $this->inspector()->oldestAgeSeconds('reports'), 3);

        $this->getJson('/health')->assertJsonPath('status', 'ok')->assertJsonPath('checks.queue.reports_backlog', 2000);
        $this->assertSame(0, app(AlertEvaluator::class)->run()['opened']);

        // A job that is not due yet has no age, however long ago it was dispatched
        $this->redis->zsets = [];
        $this->delayed($this->report(1), 'reports', 50 * 60, 60 * 60);
        $this->assertNull($this->inspector()->oldestAgeSeconds('reports'));
        $this->getJson('/health')->assertJsonPath('status', 'ok')->assertJsonPath('checks.queue.reports_oldest_age_seconds', null);
    }

    public function test_a_job_in_the_list_is_as_old_as_the_time_since_it_became_due(): void
    {
        // Dispatched 40 minutes ago to run 35 minutes later, moved to the list by the worker: due for 5 minutes, and
        // not "40 minutes old" (N1: the same age the database queue gives, from available_at)
        $this->ready($this->report(1), 'reports', 40 * 60, 35 * 60);
        $this->assertEqualsWithDelta(5 * 60, $this->inspector()->oldestAgeSeconds('reports'), 3);
        $this->getJson('/health')->assertJsonPath('checks.queue.status', 'ok');

        // Without a delay it is the time since the dispatch, as before (wave S, B1: Laravel's `createdAt`)
        $this->ready(new CostSoldLines(1), 'sweep', 17 * 60);
        $this->assertEqualsWithDelta(17 * 60, $this->inspector()->oldestAgeSeconds('sweep'), 3);
        $this->getJson('/health')->assertJsonPath('checks.queue.status', 'backlog');
    }

    public function test_a_job_whose_worker_died_is_overdue_since_its_reservation_ran_out(): void
    {
        $this->onlyRule(AlertKind::SWEEP_QUEUE_AGE);
        // Being run: taken 100 seconds ago, the reservation holds for 300
        $this->reserved(new CostSoldLines(1), 'sweep', 100, 300);
        $this->assertNull($this->inspector()->oldestAgeSeconds('sweep'));
        $this->assertSame(0, app(AlertEvaluator::class)->run()['opened']);

        // Taken 21 minutes ago and never finished: anyone could have taken it again for 16 minutes, nobody did
        $this->reserved(new CostSoldLines(2), 'sweep', 21 * 60, 300);
        $this->assertEqualsWithDelta(16 * 60, $this->inspector()->oldestAgeSeconds('sweep'), 3);
        $this->getJson('/health')->assertJsonPath('checks.queue.status', 'backlog')->assertJsonPath('checks.queue.sweep_backlog', 2);
        $this->assertSame(1, app(AlertEvaluator::class)->run()['opened']);
        $this->assertSame(['sweep_queue_age', 'warning'], [Alert::query()->sole()->kind, Alert::query()->sole()->severity]);
    }

    /** Phase 8: while the order alarm shares `default` nothing changes; with a queue of its own it is watched by the minute. */
    public function test_the_order_alarms_own_queue_is_watched_by_the_minute(): void
    {
        config(['partner.alerts.queue' => 'default']);
        $this->assertNotContains('alerts', $this->inspector()->names());
        $this->assertArrayNotHasKey('alerts_backlog', $this->getJson('/health')->assertJsonPath('status', 'ok')->json('checks.queue'));

        config(['partner.alerts.queue' => 'alerts']);
        $this->assertContains('alerts', $this->inspector()->names());
        $job = new \App\Domain\Partner\Alerts\Jobs\RingOrderAlert(1);
        $this->delayed($job, 'alerts', 60, 30); // due for 30 seconds
        $this->getJson('/health')->assertJsonPath('status', 'ok')->assertJsonPath('checks.queue.alerts_backlog', 1);
        $this->delayed($job, 'alerts', 180, 0); // nobody reads the queue: no phone rings
        $this->getJson('/health')->assertJsonPath('status', 'degraded')->assertJsonPath('checks.queue.status', 'backlog')
            ->assertJsonPath('checks.queue.alerts_oldest_age_seconds', fn (int $age) => abs($age - 180) <= 3);
    }

    /** The alarm shares a queue: two minutes behind is as silent there, once a store has the alarm. */
    public function test_on_a_shared_queue_the_alarm_is_watched_by_the_minute_once_a_store_has_it(): void
    {
        $store = \App\Models\Store::create(['name' => 'Signalli', 'slug' => 'signalli', 'commission_rate' => 10, 'status' => 'active']);
        $flag = \App\Features\Features::PARTNER_APP;
        foreach (['default', 'reports'] as $queue) {
            $this->redis->lists = $this->redis->zsets = [];
            config(['partner.alerts.queue' => $queue]);
            $this->ready(new \App\Domain\Partner\Alerts\Jobs\RingOrderAlert(1), $queue, 180);

            \Laravel\Pennant\Feature::for($store)->deactivate($flag);
            $this->assertArrayNotHasKey('alerts_oldest_age_seconds', $this->getJson('/health')->assertJsonPath('status', 'ok')->json('checks.queue'), $queue);

            \Laravel\Pennant\Feature::for($store)->activate($flag);
            $checks = $this->getJson('/health')->assertJsonPath('status', 'degraded')->assertJsonPath('checks.queue.status', 'backlog')
                ->assertJsonPath('checks.queue.alerts_oldest_age_seconds', fn (int $age) => abs($age - 180) <= 3)->json('checks.queue');
            $this->assertArrayNotHasKey('alerts_backlog', $checks, 'the number of jobs is the shared queue\'s, already there');

            $this->redis->lists = [];
            $this->ready(new \App\Domain\Partner\Alerts\Jobs\RingOrderAlert(1), $queue, 60);
            $this->getJson('/health')->assertJsonPath('status', 'ok');
        }
    }

    public function test_the_age_is_the_longest_of_the_three_places(): void
    {
        $this->ready($this->report(1), 'reports', 2 * 60);
        $this->delayed($this->report(2), 'reports', 9 * 60, 60);
        $this->reserved($this->report(3), 'reports', 8 * 60, 180);
        $this->assertEqualsWithDelta(8 * 60, $this->inspector()->oldestAgeSeconds('reports'), 3);

        $this->ready($this->report(4), 'default', 12 * 60);
        $this->delayed($this->report(5), 'default', 60, 0);
        $this->assertEqualsWithDelta(12 * 60, $this->inspector()->oldestAgeSeconds('default'), 3);

        $this->assertNull($this->inspector()->oldestAgeSeconds('sweep'));
    }

    public function test_on_the_database_queue_a_job_whose_worker_died_is_overdue_since_retry_after(): void
    {
        config(['queue.default' => 'database', 'queue.connections.database.retry_after' => 180, 'queue.connections.sweep.retry_after' => 300, 'queue.connections.photos.retry_after' => 360]);
        $job = fn (string $queue, int $takenAgo) => DB::table('jobs')->insert([
            'queue' => $queue, 'payload' => '{}', 'attempts' => 1, 'reserved_at' => time() - $takenAgo, 'available_at' => time() - $takenAgo - 5, 'created_at' => time() - $takenAgo - 5,
        ]);

        // Being run
        $job('reports', 170);
        $job('sweep', 290);
        $job('photos', 350);
        $this->assertNull($this->inspector()->oldestAgeSeconds('reports'));
        $this->assertNull($this->inspector()->oldestAgeSeconds('sweep'));
        $this->assertNull($this->inspector()->oldestAgeSeconds('photos'));

        // The reservation of the default connection is 180 seconds, the sweep worker's (connection `sweep`) is 300
        $job('reports', 180 + 31 * 60);
        $job('sweep', 300 + 16 * 60);
        $this->assertEqualsWithDelta(31 * 60, $this->inspector()->oldestAgeSeconds('reports'), 3);
        $this->assertEqualsWithDelta(16 * 60, $this->inspector()->oldestAgeSeconds('sweep'), 3);

        // The larger of a waiting job's and a lost job's
        DB::table('jobs')->insert(['queue' => 'reports', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => time() - 45 * 60, 'created_at' => time() - 45 * 60]);
        $this->assertEqualsWithDelta(45 * 60, $this->inspector()->oldestAgeSeconds('reports'), 3);
    }
}

/**
 * The three keys of a Redis queue, answering the two commands QueueInspector sends as Redis does.
 */
final class StalledQueueRedisDouble
{
    /** @var array<string, list<string>> */
    public array $lists = [];

    /** @var array<string, array<string, int>> member => score */
    public array $zsets = [];

    public function size(string $queue): int
    {
        return count($this->lists[$queue] ?? []) + count($this->zsets["{$queue}:delayed"] ?? []) + count($this->zsets["{$queue}:reserved"] ?? []);
    }

    /** /health pings Redis once the queue is on it. */
    public function ping(): bool
    {
        return true;
    }

    /** LINDEX: phpredis answers false for a missing key or index. */
    public function lindex(string $key, int $index): string|false
    {
        return $this->lists[$key][$index] ?? false;
    }

    /**
     * ZRANGEBYSCORE key min max WITHSCORES LIMIT offset count, as phpredis returns it: member => score, lowest first.
     *
     * @param  array{withscores?: bool, limit?: array{offset: int, count: int}}  $options
     * @return array<string, float>
     */
    public function zrangebyscore(string $key, string|int $min, string|int $max, array $options = []): array
    {
        if ($min !== '-inf' || ($options['withscores'] ?? false) !== true || !isset($options['limit'])) {
            throw new \LogicException('The double answers only: ZRANGEBYSCORE key -inf max WITHSCORES LIMIT offset count');
        }
        $set = array_filter($this->zsets[$key] ?? [], fn (int $score) => $score <= (int) $max);
        asort($set);

        return array_map(fn (int $score) => (float) $score, array_slice($set, $options['limit']['offset'], $options['limit']['count'], true));
    }
}
