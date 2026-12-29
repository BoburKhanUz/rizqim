<?php

namespace App\Support\RedisAway;

use Illuminate\Queue\DatabaseQueue;
use Illuminate\Queue\Jobs\DatabaseJob;

/**
 * The jobs of a Redis queue that wait in the `jobs` table while Redis is away, under `parked:{redis connection}:{queue}`.
 * The queue's own workers run them from here (ParkingQueue::pop); what is left moves to Redis when it is back (Recovery).
 */
final class ParkedJobs extends DatabaseQueue
{
    public const NAME = 'parked:';

    public function __construct(private readonly string $redisConnection, string $default, int $retryAfter)
    {
        parent::__construct(StandIn::queueConnection(), (string) config('queue.connections.database.table', 'jobs'), $default, $retryAfter);
    }

    public function park(string $payload, ?string $queue, mixed $delay = 0): void
    {
        $this->pushToDatabase($queue, $payload, $delay);
    }

    public function getQueue($queue)
    {
        $queue = parent::getQueue($queue);

        return str_starts_with($queue, self::NAME) ? $queue : self::NAME . $this->redisConnection . ':' . $queue;
    }

    /** The job knows its queue by the name everybody else does: a failed one is retried by it */
    protected function marshalJob($queue, $job)
    {
        return new DatabaseJob($this->container, $this, $this->markJobAsReserved($job), $this->connectionName, explode(':', $queue, 3)[2]);
    }
}
