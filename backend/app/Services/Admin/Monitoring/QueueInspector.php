<?php

namespace App\Services\Admin\Monitoring;

use App\Support\HealthReport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * P4-15: the queues the app uses with their sizes (HealthReport::backlog) and how long their most overdue job has
 * been due (oldestAgeSeconds). Reads the database or Redis queue; any other driver (sync in tests) has no age.
 */
class QueueInspector
{
    public function __construct(
        private readonly HealthReport $health,
    ) {}

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_values(array_unique(array_filter([
            'default',
            // Phase 8: the alarm of a new order; `default` until the server's worker reads `alerts` too
            (string) config('partner.alerts.queue', 'default'),
            \App\Events\Broadcast\OrderBroadcast::QUEUE,
            (string) config('orders.reports.queue', 'reports'),
            \App\Jobs\CostSoldLines::queueName(),
            (string) config('queue.photos.queue'),
            (string) config('menu.images.queue', 'default'),
            (string) config('fiscal.retry.queue', 'default'),
        ], fn (string $name) => $name !== '')));
    }

    /**
     * @return list<array{name: string, size: int|null, oldest_age_seconds: int|null}>
     */
    public function snapshot(): array
    {
        return array_map(fn (string $name) => [
            'name' => $name,
            'size' => $this->health->backlog($name),
            'oldest_age_seconds' => $this->oldestAgeSeconds($name),
        ], $this->names());
    }

    /**
     * "Overdue since": the longest any job of the queue has been due and not started, in seconds; null when nothing
     * is due (an empty queue, only jobs that wait for their delay or are being run) or when it cannot be read.
     * The same meaning on both drivers:
     *
     *  - a waiting job is due from the moment it may run: `available_at` (database); on Redis the score of the
     *    delayed set, or `createdAt` + `delay` of the payload once a worker moved it to the list;
     *  - a job a worker took and never finished (the worker died) is due again when its reservation runs out:
     *    `reserved_at` + retry_after (database), the score of the reserved set (Redis).
     *
     * Wave V review, S1: Redis keeps a job dispatched with ->delay(), also ->delay(0), in `queues:{q}:delayed`, and
     * only a worker moves it to the list. Read from the head of the list alone, a queue whose worker was dead had no
     * age at all.
     */
    public function oldestAgeSeconds(string $queue): ?int
    {
        try {
            $connection = (string) config('queue.default');
            $driver = (string) config("queue.connections.{$connection}.driver");
            $now = time();

            if ($driver === 'database') {
                $table = (string) config("queue.connections.{$connection}.table", 'jobs');
                $waiting = DB::table($table)
                    ->where('queue', $queue)
                    ->whereNull('reserved_at')
                    ->where('available_at', '<=', $now)
                    ->min('available_at');
                $dueSince = [$waiting === null ? null : (int) $waiting];

                // What DatabaseQueue itself takes again (isReservedButExpired): reserved longer than retry_after ago
                $retryAfter = $this->retryAfter($connection, $queue);
                if ($retryAfter > 0) {
                    $lost = DB::table($table)
                        ->where('queue', $queue)
                        ->whereNotNull('reserved_at')
                        ->where('reserved_at', '<=', $now - $retryAfter)
                        ->min('reserved_at');
                    $dueSince[] = $lost === null ? null : (int) $lost + $retryAfter;
                }

                return self::overdue($dueSince, $now);
            }

            if ($driver === 'redis') {
                $redis = Redis::connection((string) config("queue.connections.{$connection}.connection", 'default'));

                return self::overdue([
                    self::dueSinceOfPayload($redis->lindex("queues:{$queue}", 0)),
                    // Score: the moment the job becomes due (RedisQueue::laterRaw)
                    self::lowestScoreUpTo($redis, "queues:{$queue}:delayed", $now),
                    // Score: the moment the reservation runs out, the worker's retry_after after it took the job
                    self::lowestScoreUpTo($redis, "queues:{$queue}:reserved", $now),
                ], $now);
            }
        } catch (Throwable $e) {
            Log::warning('Monitoring: oldest queue job age could not be read', ['queue' => $queue, 'exception' => $e::class]);
        }

        return null;
    }

    /**
     * @param  list<int|null>  $dueSince  unix seconds
     */
    private static function overdue(array $dueSince, int $now): ?int
    {
        $dueSince = array_filter($dueSince, fn (?int $at) => $at !== null && $at <= $now);

        return $dueSince === [] ? null : $now - min($dueSince);
    }

    /**
     * When the job at the head of a Redis list became due. Laravel writes `createdAt` (whole seconds,
     * Queue::createPayload) and `delay` (the seconds it was dispatched with; null for none): together the moment it
     * left the delayed set at the earliest. `pushedAt` (a float as a string) is Horizon's key, read only as a
     * fallback: Horizon is not installed. A job released for another try (release($backoff)) keeps its first
     * `createdAt` and `delay`, so in the list it looks due since its first turn.
     */
    private static function dueSinceOfPayload(mixed $head): ?int
    {
        $payload = is_string($head) ? json_decode($head, true) : null;
        if (!is_array($payload)) {
            return null;
        }
        if (is_numeric($payload['createdAt'] ?? null)) {
            return (int) $payload['createdAt'] + (is_numeric($payload['delay'] ?? null) ? max(0, (int) $payload['delay']) : 0);
        }

        return is_numeric($payload['pushedAt'] ?? null) ? (int) floor((float) $payload['pushedAt']) : null;
    }

    /**
     * The lowest score of a sorted set that is not above `$max`: ZRANGEBYSCORE key -inf max WITHSCORES LIMIT 0 1
     * (the bounds go as strings, as phpredis declares them).
     *
     * @param  \Illuminate\Redis\Connections\Connection  $redis
     */
    private static function lowestScoreUpTo($redis, string $key, int $max): ?int
    {
        $entries = $redis->zrangebyscore($key, '-inf', (string) $max, ['withscores' => true, 'limit' => ['offset' => 0, 'count' => 1]]);
        $score = is_array($entries) && $entries !== [] ? reset($entries) : null;

        return is_numeric($score) ? (int) floor((float) $score) : null;
    }

    /**
     * Seconds after which the database queue hands a reserved job to another worker. The workers of the sweep and of the
     * photos read through connections of their own with a longer one (config/queue.php, `connections.sweep` and `.photos`):
     * the longer of the two for their queues, so a job that is still running is never called lost.
     */
    private function retryAfter(string $connection, string $queue): int
    {
        $seconds = (int) config("queue.connections.{$connection}.retry_after", 0);
        $own = match ($queue) {
            \App\Jobs\CostSoldLines::queueName() => \App\Jobs\CostSoldLines::connectionName(),
            (string) config('queue.photos.queue') => (string) config('queue.photos.connection'),
            default => null,
        };
        if ($own !== null) {
            $seconds = max($seconds, (int) config("queue.connections.{$own}.retry_after", 0));
        }

        return $seconds;
    }
}
