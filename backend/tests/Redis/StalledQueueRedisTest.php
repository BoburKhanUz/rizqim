<?php

namespace Tests\Redis;

use App\Jobs\SendTelegramRequest;
use App\Models\Alert;
use App\Services\Admin\Monitoring\AlertEvaluator;
use App\Services\Admin\Monitoring\AlertKind;
use Illuminate\Support\Facades\Bus;

/**
 * Wave V review, S1, end to end on a real Redis: a night of owner reports with `queue-reports` dead. Every report is
 * dispatched with ->delay(), so all of them wait in `queues:reports:delayed` and the list stays empty; /health and
 * the `reports_queue_age` rule must still see them.
 */
class StalledQueueRedisTest extends RedisTestCase
{
    public function test_reports_nobody_moved_out_of_the_delayed_set_are_seen_by_health_and_by_the_rule(): void
    {
        $this->onlyRule(AlertKind::REPORTS_QUEUE_AGE);
        // The reviewer's probe: twenty stores' reports dispatched forty minutes ago, and no worker
        $this->dispatchReportWave(20, 40 * 60);
        $this->assertSame([0, 20, 0], $this->keys('reports'));

        $this->assertEqualsWithDelta(40 * 60, $this->inspector()->oldestAgeSeconds('reports'), 3);

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.redis.status', 'ok')
            ->assertJsonPath('checks.queue.status', 'backlog')
            ->assertJsonPath('checks.queue.reports_backlog', 20)
            ->assertJsonPath('checks.queue.reports_oldest_age_seconds', fn (int $seconds) => abs($seconds - 40 * 60) <= 3);

        $this->assertSame(1, app(AlertEvaluator::class)->run()['opened']);
        $alert = Alert::query()->sole();
        $this->assertSame(['reports_queue_age', 'reports', 'warning', 20], [$alert->kind, $alert->subject_key, $alert->severity, $alert->details['size']]);
        $this->assertStringContainsString('40 daqiqadan beri', $alert->title);
    }

    public function test_a_nightly_wave_that_waits_for_its_turn_raises_nothing(): void
    {
        $this->onlyRule(AlertKind::REPORTS_QUEUE_AGE);
        // Ten seconds into the wave of 2000 stores, five a second: fifty are due (the oldest for ten seconds), the
        // other 1950 are not yet. The size alone would look like a pile; nothing is late
        $this->dispatchReportWave(2000, 10);
        $this->assertSame([0, 2000, 0], $this->keys('reports'));
        $this->assertEqualsWithDelta(10, $this->inspector()->oldestAgeSeconds('reports'), 5);

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.queue.status', 'ok')
            ->assertJsonPath('checks.queue.reports_backlog', 2000);
        $this->assertSame(0, app(AlertEvaluator::class)->run()['opened']);
        $this->assertSame(0, Alert::query()->count());
    }

    public function test_the_alert_is_resolved_once_a_worker_drains_the_queue(): void
    {
        $this->onlyRule(AlertKind::REPORTS_QUEUE_AGE);
        $this->dispatchReportWave(3, 40 * 60);
        $this->assertSame(1, app(AlertEvaluator::class)->run()['opened']);

        while (($job = $this->redisQueue()->pop('reports')) !== null) {
            $job->delete();
        }
        $this->assertSame(1, app(AlertEvaluator::class)->run()['resolved']);
        $this->getJson('/health')->assertJsonPath('status', 'ok')->assertJsonPath('checks.queue.reports_backlog', 0);
    }

    public function test_the_default_queue_is_still_judged_by_its_size_and_the_backlog_rule_by_size_and_age(): void
    {
        // threshold: jobs; threshold_secondary: minutes of the oldest job
        $rule = $this->onlyRule(AlertKind::QUEUE_BACKLOG);
        $message = fn () => new SendTelegramRequest('sendMessage', ['chat_id' => '-100123', 'text' => 'Buyurtma tayyor']);

        // A few fresh jobs: fine for /health and for the rule
        for ($i = 0; $i < 3; $i++) {
            Bus::dispatch($message());
        }
        $this->assertSame([3, 0, 0], $this->keys('default'));
        $this->getJson('/health')->assertJsonPath('status', 'ok')->assertJsonPath('checks.queue.default_backlog', 3);
        $this->assertSame(0, app(AlertEvaluator::class)->run()['opened']);

        // One job that has been due longer than the rule's age limit, with no worker: the rule fires on age alone
        $this->assertNotNull($rule->threshold_secondary);
        $this->ago($rule->threshold_secondary * 60 + 120, fn () => Bus::dispatch($message()->delay(60)));
        $this->assertEqualsWithDelta($rule->threshold_secondary * 60 + 60, $this->inspector()->oldestAgeSeconds('default'), 3);
        $this->assertSame(1, app(AlertEvaluator::class)->run()['opened']);
        $this->assertSame(['queue_backlog', 'default'], [Alert::query()->sole()->kind, Alert::query()->sole()->subject_key]);
        // /health judges `default` by its size only
        $this->getJson('/health')->assertJsonPath('checks.queue.status', 'ok');

        // Over the size limit of /health
        config(['health.queue_backlog_warn' => 4]);
        Bus::dispatch($message());
        $this->getJson('/health')->assertJsonPath('status', 'degraded')->assertJsonPath('checks.queue.status', 'backlog')->assertJsonPath('checks.queue.default_backlog', 5);
    }
}
