<?php

namespace Tests\Feature\Admin\Monitoring;

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\MenuImport;
use App\Models\MenuImportPhoto;
use App\Models\Store;
use App\Services\Admin\Monitoring\AlertEvaluator;
use App\Services\Admin\Monitoring\AlertKind;
use App\Services\Admin\Monitoring\Checks\QueueAgeCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\Feature\MonitoringFixtures;
use Tests\TestCase;

/**
 * Wave S: the age of the oldest waiting job in the cost and stock sweep's queue (`sweep_queue_age`: 15 minutes warn,
 * 60 are critical) and in the reports queue (`reports_queue_age`: 30 and 120). Each is driven into a warning, raised
 * to critical and back to resolved; a queue that cannot be read leaves its alert alone.
 */
class QueueAgeAlertsTest extends TestCase
{
    use MonitoringFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        AlertRule::ensureAll();
        config(['queue.default' => 'database']);
    }

    private function run_(): array
    {
        return app(AlertEvaluator::class)->run();
    }

    /**
     * @return \Illuminate\Support\Collection<int, Alert>
     */
    private function unresolved(AlertKind $kind)
    {
        return Alert::query()->where('kind', $kind->value)->unresolved()->orderBy('id')->get();
    }

    private function waiting(string $queue, int $minutes, ?int $reservedAt = null): void
    {
        $at = time() - $minutes * 60;
        DB::table('jobs')->insert(['queue' => $queue, 'payload' => '{}', 'attempts' => 0, 'reserved_at' => $reservedAt, 'available_at' => $at, 'created_at' => $at]);
    }

    public function test_the_defaults_are_the_agreed_thresholds_and_each_rule_watches_its_own_queue(): void
    {
        $this->assertSame(['threshold' => 15, 'threshold_secondary' => 60, 'window_minutes' => null], AlertKind::SWEEP_QUEUE_AGE->defaults());
        $this->assertSame(['threshold' => 30, 'threshold_secondary' => 120, 'window_minutes' => null], AlertKind::REPORTS_QUEUE_AGE->defaults());
        $this->assertSame('sweep', QueueAgeCheck::queueOf('sweep_queue_age'));
        $this->assertSame('reports', QueueAgeCheck::queueOf('reports_queue_age'));
        $this->assertNull(QueueAgeCheck::queueOf('queue_backlog'));

        $this->assertSame('photos', QueueAgeCheck::queueOf('photos_queue_age'));

        config(['queue.sweep.queue' => 'costing', 'orders.reports.queue' => 'exports']);
        $this->assertSame(['costing', 'exports', 'photos'], QueueAgeCheck::queues());

        $rules = AlertRule::ensureAll();
        $this->assertSame([15, 60, true], [$rules['sweep_queue_age']->threshold, $rules['sweep_queue_age']->threshold_secondary, $rules['sweep_queue_age']->enabled]);
        $this->assertSame([30, 120, true], [$rules['reports_queue_age']->threshold, $rules['reports_queue_age']->threshold_secondary, $rules['reports_queue_age']->enabled]);
    }

    public function test_the_sweep_queue_warns_after_15_minutes_is_critical_after_60_and_resolves_when_it_drains(): void
    {
        $this->onlyRule(AlertKind::SWEEP_QUEUE_AGE);

        // 14 minutes: fine. A job being run (reserved) or one of another queue is not a job waiting in this one
        $this->waiting('sweep', 14);
        $this->waiting('sweep', 90, time() - 30);
        $this->waiting('reports', 500);
        $this->assertSame(0, $this->run_()['opened']);

        $this->waiting('sweep', 16);
        $this->assertSame(1, $this->run_()['opened']);
        $alert = $this->unresolved(AlertKind::SWEEP_QUEUE_AGE)->sole();
        $this->assertSame(['sweep', 'warning'], [$alert->subject_key, $alert->severity]);
        $this->assertStringContainsString('Sweep navbatidagi eng eski vazifa 16 daqiqadan beri kutmoqda', $alert->title);
        $this->assertSame(['sweep', 3, 15, 60], [$alert->details['queue'], $alert->details['size'], $alert->details['threshold_minutes'], $alert->details['critical_minutes']]);
        $this->assertGreaterThanOrEqual(16 * 60, $alert->details['oldest_age_seconds']);

        // Raised in place, not a second alert
        $this->waiting('sweep', 61);
        $this->assertSame(0, $this->run_()['opened']);
        $alert = $this->unresolved(AlertKind::SWEEP_QUEUE_AGE)->sole();
        $this->assertSame('critical', $alert->severity);
        $this->assertStringContainsString('61 daqiqadan beri', $alert->title);

        DB::table('jobs')->where('queue', 'sweep')->delete();
        $this->assertSame(1, $this->run_()['resolved']);
        $this->assertCount(0, $this->unresolved(AlertKind::SWEEP_QUEUE_AGE));
    }

    public function test_the_reports_queue_has_its_own_later_thresholds(): void
    {
        $this->onlyRule(AlertKind::REPORTS_QUEUE_AGE);

        // What a sweep job would already be warned about is ordinary for a night of reports
        $this->waiting('reports', 20);
        $this->waiting('sweep', 500);
        $this->assertSame(0, $this->run_()['opened']);

        $this->waiting('reports', 31);
        $this->assertSame(1, $this->run_()['opened']);
        $alert = $this->unresolved(AlertKind::REPORTS_QUEUE_AGE)->sole();
        $this->assertSame(['reports', 'warning'], [$alert->subject_key, $alert->severity]);
        $this->assertStringContainsString('Hisobotlar navbatidagi eng eski vazifa 31 daqiqadan beri kutmoqda', $alert->title);

        $this->waiting('reports', 121);
        $this->run_();
        $this->assertSame('critical', $this->unresolved(AlertKind::REPORTS_QUEUE_AGE)->sole()->severity);
    }

    public function test_the_thresholds_are_the_rules_and_a_rule_switched_off_resolves_its_alert(): void
    {
        $rule = $this->onlyRule(AlertKind::SWEEP_QUEUE_AGE, ['threshold' => 5, 'threshold_secondary' => 10]);
        $this->waiting('sweep', 7);
        $this->run_();
        $this->assertSame('warning', $this->unresolved(AlertKind::SWEEP_QUEUE_AGE)->sole()->severity);

        $rule->forceFill(['threshold_secondary' => 6])->save();
        $this->run_();
        $this->assertSame('critical', $this->unresolved(AlertKind::SWEEP_QUEUE_AGE)->sole()->severity);

        $rule->forceFill(['enabled' => false])->save();
        $this->run_();
        $this->assertCount(0, $this->unresolved(AlertKind::SWEEP_QUEUE_AGE));
    }

    public function test_a_queue_that_cannot_be_read_leaves_the_alert_as_it_is(): void
    {
        $this->onlyRule(AlertKind::SWEEP_QUEUE_AGE);
        $this->waiting('sweep', 20);
        $this->run_();
        $this->assertCount(1, $this->unresolved(AlertKind::SWEEP_QUEUE_AGE));

        // Unknown is never "fine"
        Queue::shouldReceive('size')->andThrow(new \RuntimeException('queue down'));
        $totals = $this->run_();
        $this->assertSame(0, $totals['resolved']);
        $this->assertCount(1, $this->unresolved(AlertKind::SWEEP_QUEUE_AGE));
    }

    /**
     * The head of the list as Laravel itself writes it (RedisQueue::createPayload), pushed `$minutes` ago. A payload
     * written by hand hid that Laravel's key is `createdAt` (`pushedAt` is Horizon's, which is not installed).
     */
    private function redisPayload(int $minutes): string
    {
        $queue = new \Illuminate\Queue\RedisQueue(app('redis'), 'default');
        $queue->setContainer(app());
        $create = new \ReflectionMethod($queue, 'createPayload');

        $this->travel(-$minutes)->minutes();
        try {
            return (string) $create->invoke($queue, new \App\Jobs\CostSoldLines(1), 'sweep', '');
        } finally {
            $this->travelBack();
        }
    }

    private function redisHead(string $queue, ?string $payload): void
    {
        config(['queue.default' => 'redis']);
        $connection = \Mockery::mock();
        $connection->shouldReceive('lindex')->with("queues:{$queue}", 0)->andReturn($payload);
        // Wave V review: the delayed and the reserved set are read too (StalledQueueOverdueAgeTest); empty here
        $connection->shouldReceive('zrangebyscore')->andReturn([]);
        Redis::shouldReceive('connection')->andReturn($connection);
    }

    public function test_on_redis_the_age_is_read_from_the_head_of_the_queues_list(): void
    {
        $payload = $this->redisPayload(17);
        // Laravel 12 without Horizon: whole seconds under `createdAt`, and no `pushedAt`
        $decoded = json_decode($payload, true);
        $this->assertArrayNotHasKey('pushedAt', $decoded);
        $this->assertIsInt($decoded['createdAt']);

        $this->onlyRule(AlertKind::SWEEP_QUEUE_AGE);
        Queue::shouldReceive('size')->with('sweep')->andReturn(4);
        $this->redisHead('sweep', $payload);

        $this->assertSame(1, $this->run_()['opened']);
        $alert = $this->unresolved(AlertKind::SWEEP_QUEUE_AGE)->sole();
        $this->assertSame(['warning', 4], [$alert->severity, $alert->details['size']]);
        $this->assertStringContainsString('17 daqiqadan beri', $alert->title);
    }

    public function test_on_redis_the_backlog_rule_sees_the_age_of_the_oldest_job_too(): void
    {
        $this->redisHead('default', $this->redisPayload(12));
        $age = app(\App\Services\Admin\Monitoring\QueueInspector::class)->oldestAgeSeconds('default');
        $this->assertGreaterThanOrEqual(12 * 60, $age);
        $this->assertLessThan(12 * 60 + 30, $age);
    }

    public function test_on_redis_a_horizon_payload_is_read_by_its_pushed_at(): void
    {
        $this->redisHead('sweep', json_encode(['uuid' => 'x', 'pushedAt' => (string) (microtime(true) - 300)]));
        $inspector = app(\App\Services\Admin\Monitoring\QueueInspector::class);
        $this->assertEqualsWithDelta(300, $inspector->oldestAgeSeconds('sweep'), 2);
    }

    public function test_on_redis_an_empty_queue_or_an_unreadable_head_has_no_age(): void
    {
        $this->redisHead('sweep', null);
        $this->assertNull(app(\App\Services\Admin\Monitoring\QueueInspector::class)->oldestAgeSeconds('sweep'));
    }

    /**
     * The photos' line has one long job after another: eight photos waiting eleven minutes are an ordinary evening. It is ill
     * when nothing in it begins for as long as a waiting photo is kept (config menu.photo.still_minutes).
     */
    public function test_the_photos_line_alarms_when_it_stands_still_and_not_when_it_is_long(): void
    {
        $this->assertSame(config('menu.photo.still_minutes'), AlertKind::PHOTOS_QUEUE_AGE->defaults()['threshold'], 'when the photos in it are given up');
        $this->assertLessThan(config('menu.photo.queued_minutes'), AlertKind::PHOTOS_QUEUE_AGE->defaults()['threshold_secondary'], 'before a moving line loses one');
        AlertRule::query()->whereNotIn('kind', ['photos_queue_age', 'queue_backlog'])->update(['enabled' => false]);
        $photo = $this->photoStarted(4);
        foreach (range(1, 8) as $_) {
            $this->waiting('photos', 11);
        }
        $this->run_();
        $this->assertSame(0, Alert::query()->count(), 'eight photos waiting in a line that moves');

        // Long though it moves: more workers are wanted
        $this->waiting('photos', 41);
        $this->run_();
        $this->assertSame(['photos', 'warning', 9], $this->photosAlert());

        $photo->update(['started_at' => now()->subMinutes(11)]);
        $this->run_();
        $this->assertSame(['photos', 'critical', 9], $this->photosAlert());

        // Moving again, and short
        $photo->update(['started_at' => now()]);
        DB::table('jobs')->delete();
        $this->waiting('photos', 2);
        $this->run_();
        $this->assertCount(0, $this->unresolved(AlertKind::PHOTOS_QUEUE_AGE));
        $this->assertCount(0, $this->unresolved(AlertKind::QUEUE_BACKLOG));
    }

    /** Nothing was read for days: the line stands from the moment somebody waits in it. */
    public function test_the_photos_line_after_a_quiet_time(): void
    {
        $this->onlyRule(AlertKind::PHOTOS_QUEUE_AGE);
        $this->photoStarted(3 * 1440);
        $this->waiting('photos', 9);
        $this->run_();
        $this->assertCount(0, $this->unresolved(AlertKind::PHOTOS_QUEUE_AGE));
        DB::table('menu_import_photos')->delete();
        $this->waiting('photos', 11);
        $this->run_();
        $this->assertSame(['photos', 'critical', 2], $this->photosAlert());
        $this->assertSame(11, $this->unresolved(AlertKind::PHOTOS_QUEUE_AGE)->sole()->details['still_minutes']);
    }

    /**
     * @return array{string, string, int}
     */
    private function photosAlert(): array
    {
        $alert = $this->unresolved(AlertKind::PHOTOS_QUEUE_AGE)->sole();

        return [$alert->subject_key, $alert->severity, $alert->details['size']];
    }

    private function photoStarted(int $minutesAgo): MenuImportPhoto
    {
        $import = MenuImport::create(['store_id' => Store::firstOrCreate(['slug' => 'rasmli'], ['name' => 'Rasmli', 'commission_rate' => 10, 'status' => 'active'])->id]);

        return $import->readings()->create(['store_id' => $import->store_id, 'n' => 1, 'width' => 1, 'height' => 1, 'started_at' => now()->subMinutes($minutesAgo)]);
    }
}
