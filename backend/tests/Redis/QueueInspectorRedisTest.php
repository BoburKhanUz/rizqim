<?php

namespace Tests\Redis;

use Illuminate\Support\Facades\Bus;

/**
 * QueueInspector::oldestAgeSeconds on a real Redis queue: "overdue since", read from the list (Laravel's `createdAt`
 * + `delay`), the delayed set and the reserved set, where RedisQueue and its Lua scripts really put a job.
 */
class QueueInspectorRedisTest extends RedisTestCase
{
    public function test_an_empty_queue_has_no_age(): void
    {
        $this->assertSame([0, 0, 0], $this->keys('reports'));
        $this->assertNull($this->inspector()->oldestAgeSeconds('reports'));
        $this->assertNull($this->inspector()->oldestAgeSeconds('sweep'));
        $this->assertNull($this->inspector()->oldestAgeSeconds('default'));
    }

    public function test_a_job_pushed_without_a_delay_is_due_since_its_dispatch(): void
    {
        // No delay: straight to the list. Its age comes from `createdAt` of Laravel's payload
        $this->dispatchSweep(1, 17 * 60);
        $this->assertSame([1, 0, 0], $this->keys('sweep'));

        $this->assertEqualsWithDelta(17 * 60, $this->inspector()->oldestAgeSeconds('sweep'), 3);
        $this->assertNull($this->inspector()->oldestAgeSeconds('reports'));
    }

    public function test_a_job_a_worker_moved_to_the_list_is_due_since_its_delay_ran_out_not_since_its_dispatch(): void
    {
        // Dispatched 40 minutes ago to run 35 minutes later
        $this->ago(40 * 60, fn () => Bus::dispatch($this->report(1)->delay(35 * 60)));
        $this->assertSame([0, 1, 0], $this->keys('reports'));
        // What a worker does before every pop (RedisQueue::migrate): the due job goes to the list, payload as it was
        $this->redisQueue()->migrateExpiredJobs('queues:reports:delayed', 'queues:reports');
        $this->assertSame([1, 0, 0], $this->keys('reports'));

        $this->assertEqualsWithDelta(5 * 60, $this->inspector()->oldestAgeSeconds('reports'), 3);
    }

    public function test_a_delayed_job_that_is_not_due_yet_has_no_age(): void
    {
        // However long ago it was dispatched: it may run in ten minutes
        $this->ago(50 * 60, fn () => Bus::dispatch($this->report(1)->delay(60 * 60)));
        $this->assertSame([0, 1, 0], $this->keys('reports'));

        $this->assertNull($this->inspector()->oldestAgeSeconds('reports'));
    }

    public function test_a_delayed_job_nobody_moved_is_overdue_since_its_delay_ran_out(): void
    {
        // No worker: the job stays in the delayed set, the list is empty
        $this->ago(40 * 60, fn () => Bus::dispatch($this->report(1)->delay(9 * 60)));
        $this->assertSame([0, 1, 0], $this->keys('reports'));
        $this->assertEqualsWithDelta(31 * 60, $this->inspector()->oldestAgeSeconds('reports'), 3);
    }

    public function test_a_job_dispatched_with_a_zero_delay_waits_in_the_delayed_set_too(): void
    {
        // ->delay(0): the first stores of a nightly wave. Laravel still writes it to the delayed set
        $this->ago(31 * 60, fn () => Bus::dispatch($this->report(1)->delay(0)));
        $this->assertSame([0, 1, 0], $this->keys('reports'));
        $this->assertEqualsWithDelta(31 * 60, $this->inspector()->oldestAgeSeconds('reports'), 3);
    }

    public function test_a_job_a_worker_is_running_is_not_counted(): void
    {
        $retryAfter = (int) config('queue.connections.redis.retry_after');
        $this->assertGreaterThan(100, $retryAfter);

        $this->ago(22 * 60, fn () => Bus::dispatch($this->report(1)));
        // A worker took it 100 seconds ago and is still at it: the reservation holds
        $job = $this->ago(100, fn () => $this->redisQueue()->pop('reports'));
        $this->assertNotNull($job);
        $this->assertSame([0, 0, 1], $this->keys('reports'));

        $this->assertNull($this->inspector()->oldestAgeSeconds('reports'));
    }

    public function test_a_job_whose_worker_died_is_overdue_since_its_reservation_ran_out(): void
    {
        $retryAfter = (int) config('queue.connections.redis.retry_after');

        $this->ago(30 * 60, fn () => Bus::dispatch($this->report(1)));
        // Taken 21 minutes + retry_after ago and never finished: anyone could have taken it again for 21 minutes
        $job = $this->ago(21 * 60 + $retryAfter, fn () => $this->redisQueue()->pop('reports'));
        $this->assertNotNull($job);
        $this->assertSame(1, $job->attempts());
        $this->assertSame([0, 0, 1], $this->keys('reports'));

        $this->assertEqualsWithDelta(21 * 60, $this->inspector()->oldestAgeSeconds('reports'), 3);
    }

    public function test_the_age_is_the_longest_of_the_three_places_and_ends_when_the_jobs_are_done(): void
    {
        $retryAfter = (int) config('queue.connections.redis.retry_after');

        // Lost by a worker: overdue for 8 minutes
        $this->ago(20 * 60, fn () => Bus::dispatch($this->report(1)));
        $this->ago(8 * 60 + $retryAfter, fn () => $this->redisQueue()->pop('reports'));
        // In the list for 2 minutes
        $this->ago(2 * 60, fn () => Bus::dispatch($this->report(2)));
        // In the delayed set, due for 5 minutes
        $this->ago(6 * 60, fn () => Bus::dispatch($this->report(3)->delay(60)));
        $this->assertSame([1, 1, 1], $this->keys('reports'));
        $this->assertEqualsWithDelta(8 * 60, $this->inspector()->oldestAgeSeconds('reports'), 3);

        // A worker comes back, takes everything (the lost job too: its reservation is over) and finishes it
        $done = 0;
        while (($job = $this->redisQueue()->pop('reports')) !== null) {
            $job->delete();
            $done++;
        }
        $this->assertSame(3, $done);
        $this->assertSame([0, 0, 0], $this->keys('reports'));
        $this->assertNull($this->inspector()->oldestAgeSeconds('reports'));
    }
}
