<?php

namespace App\Support;

use App\Features\Features;
use App\Support\RedisAway\StandIn;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * What GET /health reports. "fail" (HTTP 503) only for the database or Redis, because the app cannot serve without
 * them; a stale scheduler or a long queue is "degraded" (HTTP 200) so a Docker healthcheck does not restart a working
 * web container because of a background problem. Nothing here exposes versions, hosts, credentials or exception text
 * (details go to the log).
 */
class HealthReport
{
    public const HEARTBEAT_KEY = 'health:scheduler-heartbeat';

    /** Scheduled every minute (bootstrap/app.php): proves the scheduler process is alive. */
    public static function beat(): void
    {
        StandIn::memory()->put(self::HEARTBEAT_KEY, time(), 600);
    }

    /** Seconds since the last heartbeat, null if there was none (never ran, or the cache was cleared). */
    public static function heartbeatAge(): ?int
    {
        try {
            $beat = StandIn::memory()->get(self::HEARTBEAT_KEY);
        } catch (Throwable $e) {
            Log::warning('Health: heartbeat could not be read', ['exception' => $e::class]);

            return null;
        }

        return is_numeric($beat) ? max(0, time() - (int) $beat) : null;
    }

    public static function schedulerIsFresh(): bool
    {
        $age = self::heartbeatAge();

        return $age !== null && $age <= (int) config('health.scheduler_max_age');
    }

    /**
     * @return array{status: string, checks: array<string, array<string, mixed>>}
     */
    public function report(): array
    {
        $database = $this->database();
        $redis = $this->redis();
        $queue = $this->queue();
        $scheduler = $this->scheduler();

        if ($database['status'] === 'fail' || $redis['status'] === 'fail') {
            $status = 'fail';
        } elseif ($scheduler['status'] !== 'ok' || $queue['status'] !== 'ok') {
            $status = 'degraded';
        } else {
            $status = 'ok';
        }

        return [
            'status' => $status,
            'checks' => [
                'database' => $database,
                'redis' => $redis,
                'queue' => $queue,
                'scheduler' => $scheduler,
            ],
        ];
    }

    /**
     * The public form of report(): one verdict per component (ok, degraded or fail) and no numbers, so a stranger
     * learns nothing about queue sizes, latency or the scheduler's timing. The overall status and the HTTP code are
     * the detailed report's.
     *
     * @param  array{status: string, checks: array<string, array<string, mixed>>}  $report
     * @return array{status: string, checks: array<string, array{status: string}>}
     */
    public static function summarize(array $report): array
    {
        $checks = [];
        foreach ($report['checks'] as $name => $check) {
            $status = (string) ($check['status'] ?? 'fail');
            // not_used (Redis is not part of this deployment) is as good as ok; backlog, unknown, stale and missing
            // are the "works, but look at it" states
            $checks[$name] = ['status' => match ($status) {
                'ok', 'not_used' => 'ok',
                'fail' => 'fail',
                default => 'degraded',
            }];
        }

        return ['status' => $report['status'], 'checks' => $checks];
    }

    /** @return array<string, mixed> */
    private function database(): array
    {
        try {
            $started = microtime(true);
            DB::select('select 1');

            return ['status' => 'ok', 'latency_ms' => round((microtime(true) - $started) * 1000, 1)];
        } catch (Throwable $e) {
            Log::error('Health: database check failed', ['exception' => $e::class]);

            return ['status' => 'fail'];
        }
    }

    /** @return array<string, mixed> */
    private function redis(): array
    {
        if (!$this->redisIsUsed()) {
            return ['status' => 'not_used'];
        }

        try {
            $started = microtime(true);
            // The queue and the sessions use the "default" connection, the cache uses "cache" (separate database)
            foreach (['default', 'cache'] as $connection) {
                Redis::connection($connection)->ping();
            }

            return ['status' => 'ok', 'latency_ms' => round((microtime(true) - $started) * 1000, 1)];
        } catch (Throwable $e) {
            Log::error('Health: redis check failed', ['exception' => $e::class]);

            return ['status' => 'fail'];
        }
    }

    private function redisIsUsed(): bool
    {
        $cacheStore = (string) config('cache.default');

        return config("cache.stores.{$cacheStore}.driver") === 'redis'
            || config('queue.default') === 'redis'
            || config('session.driver') === 'redis';
    }

    /**
     * `default` is judged by its size. `reports` and `sweep` are judged by how long their most overdue job has been
     * due and not started (wave V; QueueInspector::oldestAgeSeconds): their ordinary rhythm is one job per store at
     * once (the nightly owner reports; the cost and stock sweep every five minutes), so at 500+ stores their size says
     * nothing, while a worker that stopped shows as a job that stays due, also when Redis still holds it in the
     * delayed or the reserved set. A size limit for them applies only when the environment sets one (0 = none).
     *
     * Phase 8: the order alarm's queue, once it has one of its own (PARTNER_ALERTS_QUEUE), by the age too, in minutes: a
     * worker that does not read it means that no phone rings.
     *
     * @return array<string, mixed>
     */
    private function queue(): array
    {
        $default = $this->backlog('default');
        $reportsQueue = (string) config('orders.reports.queue', 'reports');
        $reports = $this->backlog($reportsQueue);
        // Wave S: the cost and stock sweep has its own queue (and worker)
        $sweepQueue = \App\Jobs\CostSoldLines::queueName();
        $sweep = $this->backlog($sweepQueue);
        $reportsAge = $this->oldestAge($reportsQueue, $reports);
        $sweepAge = $this->oldestAge($sweepQueue, $sweep);
        $alertsQueue = (string) config('partner.alerts.queue', 'default');
        $ownAlerts = !in_array($alertsQueue, ['default', $reportsQueue, $sweepQueue], true);
        // Phase 8: a ring lives 30 seconds, so a queue two minutes behind is a silent alarm, whatever the queue is
        // called. On a shared one that is looked at only once a store has the alarm: until then nothing changes here
        $alarmInUse = $ownAlerts || $this->someStoreHasTheAlarm();
        $alerts = $alarmInUse ? $this->backlog($alertsQueue) : 0;
        $alertsAge = $this->oldestAge($alertsQueue, $alerts);

        $status = 'ok';
        if ($default === null || $reports === null || $sweep === null || $alerts === null) {
            $status = 'unknown';
        } elseif ($default > (int) config('health.queue_backlog_warn')
            || self::over($reports, $reportsAge, (int) config('health.reports_backlog_warn', 0), (int) config('health.reports_age_warn_minutes', 30))
            || self::over($sweep, $sweepAge, (int) config('health.sweep_backlog_warn', 0), (int) config('health.sweep_age_warn_minutes', 15))
            || self::over($alerts, $alertsAge, 0, (int) config('health.alerts_age_warn_minutes', 2))) {
            $status = 'backlog';
        }

        return [
            'status' => $status,
            'default_backlog' => $default,
            'reports_backlog' => $reports,
            'reports_oldest_age_seconds' => $reportsAge,
            'sweep_backlog' => $sweep,
            'sweep_oldest_age_seconds' => $sweepAge,
        ] + ($ownAlerts ? ['alerts_backlog' => $alerts] : []) + ($alarmInUse ? ['alerts_oldest_age_seconds' => $alertsAge] : []);
    }

    /** Read straight from Pennant's table (as Features::enabledFor); a database that is down is another check's to say. */
    public function someStoreHasTheAlarm(): bool
    {
        try {
            return DB::table('features')->where('name', Features::PARTNER_APP)->where('value', 'true')->exists();
        } catch (Throwable) {
            return false;
        }
    }

    /** Seconds the most overdue job of a queue has been due; null when nothing is due or the queue is unreadable. */
    private function oldestAge(string $queue, ?int $size): ?int
    {
        if ($size === null || $size === 0) {
            return null;
        }

        // Resolved here, not injected: QueueInspector itself is built on this class
        return app(\App\Services\Admin\Monitoring\QueueInspector::class)->oldestAgeSeconds($queue);
    }

    private static function over(int $size, ?int $ageSeconds, int $sizeLimit, int $ageLimitMinutes): bool
    {
        return ($sizeLimit > 0 && $size > $sizeLimit)
            || ($ageLimitMinutes > 0 && $ageSeconds !== null && $ageSeconds > $ageLimitMinutes * 60);
    }

    /** Jobs waiting in a queue, null if the size could not be read (also P4-15: Monitoring → Holat). */
    public function backlog(string $queue): ?int
    {
        try {
            return Queue::size($queue);
        } catch (Throwable $e) {
            Log::warning('Health: queue size could not be read', ['exception' => $e::class]);

            return null;
        }
    }

    /** @return array<string, mixed> */
    private function scheduler(): array
    {
        $age = self::heartbeatAge();

        return [
            'status' => $age === null ? 'missing' : ($age > (int) config('health.scheduler_max_age') ? 'stale' : 'ok'),
            'last_heartbeat_age_seconds' => $age,
        ];
    }
}
