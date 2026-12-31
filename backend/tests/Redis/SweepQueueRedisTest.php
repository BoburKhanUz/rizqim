<?php

namespace Tests\Redis;

use App\Jobs\CostSoldLines;
use App\Jobs\ReadMenuPhoto;
use App\Models\Alert;
use App\Services\Admin\Monitoring\AlertEvaluator;
use App\Services\Admin\Monitoring\AlertKind;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

/**
 * The cost and stock sweep (App\Jobs\CostSoldLines) on a real Redis: its own queue through its own connection
 * (`sweep`: the default Redis with a retry_after above the job's timeout), seen by the monitoring through the
 * default connection. Its ShouldBeUnique lock: SweepUniqueLockRedisTest.
 */
class SweepQueueRedisTest extends RedisTestCase
{
    public function test_the_sweep_connection_is_the_default_redis_with_a_reservation_longer_than_the_job_may_run(): void
    {
        $this->assertSame('sweep', CostSoldLines::connectionName());
        $this->assertSame('sweep', CostSoldLines::queueName());
        $this->assertSame('redis', config('queue.connections.sweep.driver'));
        $this->assertSame(300, config('queue.connections.sweep.retry_after'));
        $this->assertGreaterThan((new CostSoldLines(1))->timeout, config('queue.connections.sweep.retry_after'));
        $this->assertSame(config('queue.connections.redis.connection'), config('queue.connections.sweep.connection'));
    }

    public function test_a_sweep_lands_in_its_queue_and_both_connections_see_it(): void
    {
        $this->dispatchSweep(1);

        $this->assertSame([1, 0, 0], $this->keys('sweep'));
        $this->assertSame([0, 0, 0], $this->keys('default'));
        $payload = json_decode((string) Redis::connection('default')->lindex('queues:sweep', 0), true);
        $this->assertSame(CostSoldLines::class, $payload['displayName']);
        // What QueueInspector reads: Laravel's `createdAt`; Horizon's `pushedAt` does not exist
        $this->assertEqualsWithDelta(time(), $payload['createdAt'], 3);
        $this->assertArrayNotHasKey('pushedAt', $payload);

        // The monitoring reads through the default connection (HealthReport::backlog)
        $this->assertSame(1, Queue::size('sweep'));
        $this->assertSame(1, Queue::connection('sweep')->size('sweep'));
    }

    public function test_a_pop_through_the_sweep_connection_reserves_the_job_for_300_seconds(): void
    {
        $this->dispatchSweep(1);

        $this->freezeSecond();
        $job = $this->redisQueue('sweep')->pop('sweep');
        $this->assertNotNull($job);
        $this->assertSame('sweep', $job->getConnectionName());
        $this->assertSame([0, 0, 1], $this->keys('sweep'));
        $score = (int) Redis::connection('default')->zscore('queues:sweep:reserved', $job->getReservedJob());
        $this->assertSame(now()->getTimestamp() + 300, $score);
        $this->travelBack();

        // Reserved jobs count in the size; a running one has no age
        $this->assertSame(1, Queue::size('sweep'));
        $this->assertNull($this->inspector()->oldestAgeSeconds('sweep'));
    }

    /** The queue of photos is built the same way: whoever reads one keeps it longer than reading may take. */
    public function test_a_photo_being_read_is_nobody_elses_for_360_seconds(): void
    {
        ReadMenuPhoto::dispatch(1, 1);
        $this->assertSame([1, 0, 0], $this->keys('photos'));
        $this->assertSame(1, Queue::size('photos'));

        $this->freezeSecond();
        $job = $this->redisQueue('photos')->pop('photos');
        $this->assertNotNull($job);
        $this->assertSame(now()->getTimestamp() + 360, (int) Redis::connection('default')->zscore('queues:photos:reserved', $job->getReservedJob()));
    }

    public function test_a_sweep_still_within_its_300_seconds_is_not_lost_although_the_default_reservation_is_over(): void
    {
        $this->onlyRule(AlertKind::SWEEP_QUEUE_AGE);
        $this->assertLessThan(290, (int) config('queue.connections.redis.retry_after'));

        // Taken 290 seconds ago by the sweep worker: past the default connection's retry_after, within its own
        $this->dispatchSweep(1, 300);
        $this->assertNotNull($this->ago(290, fn () => $this->redisQueue('sweep')->pop('sweep')));

        $this->assertNull($this->inspector()->oldestAgeSeconds('sweep'));
        // And no second worker takes it
        $this->assertNull($this->redisQueue('sweep')->pop('sweep'));
        $this->assertSame(0, app(AlertEvaluator::class)->run()['opened']);
    }

    public function test_a_sweep_that_waited_14_minutes_raises_nothing(): void
    {
        $this->onlyRule(AlertKind::SWEEP_QUEUE_AGE);
        $this->dispatchSweep(1, 14 * 60);

        $this->assertEqualsWithDelta(14 * 60, $this->inspector()->oldestAgeSeconds('sweep'), 3);
        $this->assertSame(0, app(AlertEvaluator::class)->run()['opened']);
        $this->getJson('/health')->assertJsonPath('status', 'ok')->assertJsonPath('checks.queue.sweep_backlog', 1);
    }

    public function test_sweep_queue_age_fires_after_16_minutes_with_no_worker(): void
    {
        $this->onlyRule(AlertKind::SWEEP_QUEUE_AGE);
        $this->dispatchSweep(1, 16 * 60);
        $this->dispatchSweep(2, 11 * 60);

        $this->assertEqualsWithDelta(16 * 60, $this->inspector()->oldestAgeSeconds('sweep'), 3);
        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.queue.status', 'backlog')
            ->assertJsonPath('checks.queue.sweep_backlog', 2)
            ->assertJsonPath('checks.queue.sweep_oldest_age_seconds', fn (int $seconds) => abs($seconds - 16 * 60) <= 3);

        $this->assertSame(1, app(AlertEvaluator::class)->run()['opened']);
        $alert = Alert::query()->sole();
        $this->assertSame(['sweep_queue_age', 'sweep', 'warning', 2], [$alert->kind, $alert->subject_key, $alert->severity, $alert->details['size']]);
        $this->assertStringContainsString('16 daqiqadan beri', $alert->title);
    }
}
