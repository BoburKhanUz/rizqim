<?php

namespace Tests\Redis;

use App\Jobs\CostSoldLines;
use App\Jobs\SendOwnerDailyReport;
use App\Models\AlertRule;
use App\Services\Admin\Monitoring\QueueInspector;
use App\Support\HealthReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\RedisQueue;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\Feature\MonitoringFixtures;
use Tests\Feature\RedisAway\WithoutRedis;
use Tests\TestCase;
use Throwable;

/**
 * The "Redis" testsuite (phpunit.xml): the queue and the cache on a real Redis, as in production, with the Postgres
 * test database of the other suites. It is not part of the default run (`php artisan test` needs no Redis:
 * phpunit.xml, defaultTestSuite); CI runs it as its own step, a developer with
 * `REDIS_PORT=... php artisan test --testsuite=Redis`.
 *
 * Why it exists: the Redis paths of the queue monitoring were tested with hand-made doubles only, and twice a bug
 * lived exactly there (the age read Horizon's `pushedAt` instead of Laravel's `createdAt`; jobs dispatched with
 * ->delay() wait in `queues:{q}:delayed`, so a dead worker was invisible). Everything here goes through Laravel's
 * own API (Bus::dispatch, ->delay(), RedisQueue::pop, the worker): no payload and no score is built by hand.
 *
 * Rules of the suite:
 *  - a missing Redis is a FAILURE with a message, never a skip: a skipped suite would be green and prove nothing;
 *  - the tests use two Redis databases of their own (REDIS_TEST_DB, REDIS_TEST_CACHE_DB; 14 and 15 by default) and
 *    flush them before and after every test. They refuse to run on the databases the application itself is
 *    configured for (REDIS_DB, REDIS_CACHE_DB), so a developer's local queue and cache are never flushed;
 *  - the host, port and password are the application's own (REDIS_HOST, REDIS_PORT, REDIS_PASSWORD).
 *
 * The clock: RedisQueue reads Carbon (InteractsWithTime), so a dispatch or a pop "in the past" is made under
 * $this->travel(); QueueInspector and HealthReport read time(), so the assertions run at the real present.
 */
abstract class RedisTestCase extends TestCase
{
    use MonitoringFixtures;
    use RefreshDatabase;
    use WithoutRedis;

    /** The Redis connections (config/database.php) the suite owns and flushes */
    private const CONNECTIONS = ['default', 'cache'];

    /** Set once the suite's databases answered: tearDown flushes only what setUp reached */
    private bool $redisReady = false;

    protected function setUp(): void
    {
        parent::setUp();

        // A test that made this Redis refuse writes has left the mark of an outage
        $this->forgetOutage();
        $this->useRedis();
        $this->flushRedis();

        Http::preventStrayRequests();
        HealthReport::beat();
        config([
            'orders.reports.queue' => 'reports', 'queue.sweep.queue' => 'sweep',
            'health.queue_backlog_warn' => 500, 'health.reports_backlog_warn' => 0, 'health.sweep_backlog_warn' => 0,
            'health.reports_age_warn_minutes' => 30, 'health.sweep_age_warn_minutes' => 15,
        ]);
        AlertRule::ensureAll();
    }

    protected function tearDown(): void
    {
        try {
            $this->travelBack();
            if ($this->redisReady) {
                $this->forgetOutage();
                $this->flushRedis();
                foreach (self::CONNECTIONS as $name) {
                    Redis::connection($name)->disconnect();
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    /**
     * Points the queue (connections `redis`, `sweep` and `photos`), the cache and its locks at the suite's two databases.
     * phpunit.xml starts the application with QUEUE_CONNECTION=sync and CACHE_STORE=array, so config/queue.php built
     * the `sweep` connection from `sync`: it is rebuilt here the way that file builds it on a Redis deployment (the
     * default connection with the sweep's own, longer retry_after).
     */
    private function useRedis(): void
    {
        $databases = [
            'default' => (int) env('REDIS_TEST_DB', 14),
            'cache' => (int) env('REDIS_TEST_CACHE_DB', 15),
        ];
        $own = [(int) config('database.redis.default.database'), (int) config('database.redis.cache.database')];
        if ($databases['default'] === $databases['cache'] || array_intersect($databases, $own) !== []) {
            $this->fail(sprintf(
                'The Redis suite flushes its databases, so they must be two of its own: REDIS_TEST_DB=%d and REDIS_TEST_CACHE_DB=%d '
                . 'must differ from each other and from the application\'s REDIS_DB=%d and REDIS_CACHE_DB=%d.',
                $databases['default'], $databases['cache'], $own[0], $own[1],
            ));
        }

        config([
            'database.redis.default.database' => $databases['default'],
            'database.redis.cache.database' => $databases['cache'],
            'cache.default' => 'redis',
            'queue.default' => 'redis',
            'queue.connections.sweep' => ['retry_after' => (int) config('queue.connections.sweep.retry_after')] + config('queue.connections.redis'),
            'queue.connections.photos' => ['retry_after' => (int) config('queue.connections.photos.retry_after')] + config('queue.connections.redis'),
        ]);
        // The Redis manager copies its configuration when it is first resolved: none may survive from before the switch
        foreach (['redis', 'queue', 'cache'] as $service) {
            $this->app->forgetInstance($service);
            \Illuminate\Support\Facades\Facade::clearResolvedInstance($service);
        }

        $where = config('database.redis.default.host') . ':' . config('database.redis.default.port');
        foreach ($databases as $name => $database) {
            try {
                $pong = Redis::connection($name)->ping();
                $selected = (int) Redis::connection($name)->client()->getDbNum();
            } catch (Throwable $e) {
                $this->fail(
                    "The Redis testsuite needs a real Redis and found none at {$where} (" . $e::class . ': ' . $e->getMessage() . '). '
                    . 'Start one and point REDIS_HOST / REDIS_PORT at it, e.g. `redis-server --port 6392 --save "" &` and '
                    . '`REDIS_PORT=6392 php artisan test --testsuite=Redis`. This suite never skips: the default `php artisan test` does not include it.'
                );
            }
            $this->assertNotFalse($pong, "Redis at {$where} did not answer PING");
            $this->assertSame($database, $selected, "The `{$name}` Redis connection is not on the suite's database");
        }
        $this->redisReady = true;
    }

    private function flushRedis(): void
    {
        foreach (self::CONNECTIONS as $name) {
            Redis::connection($name)->flushdb();
        }
    }

    protected function inspector(): QueueInspector
    {
        return app(QueueInspector::class);
    }

    /** The queue connection as a worker of `$connection` has it (null: the default one). */
    protected function redisQueue(?string $connection = null): RedisQueue
    {
        $queue = Queue::connection($connection);
        $this->assertInstanceOf(RedisQueue::class, $queue);

        return $queue;
    }

    /**
     * Runs `$then` as if it were `$seconds` ago (a dispatch, a worker's pop), and comes back to the present.
     */
    protected function ago(int $seconds, callable $then): mixed
    {
        $this->travel(-$seconds)->seconds();
        try {
            return $then();
        } finally {
            $this->travelBack();
        }
    }

    protected function report(int $store): SendOwnerDailyReport
    {
        return new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, $store, '2027-01-04', $store);
    }

    /**
     * A nightly wave as OwnerDailyReports::dispatchStore queues it: one report per store through the bus, each
     * ->delay()ed behind the others by reports.daily.rate_per_second.
     */
    protected function dispatchReportWave(int $stores, int $secondsAgo): void
    {
        $rate = max(1, (int) config('reports.daily.rate_per_second', 5));
        $this->ago($secondsAgo, function () use ($stores, $rate) {
            for ($position = 0; $position < $stores; $position++) {
                Bus::dispatch($this->report($position + 1)->delay(intdiv($position, $rate)));
            }
        });
    }

    /**
     * A sweep on its way to the queue as `costing:sweep` sends it: through the dispatcher, the job naming its own
     * connection and queue. The dispatcher does not ask the ShouldBeUnique lock (the command does, before it
     * dispatches): the lock is tested through the command itself, SweepUniqueLockRedisTest.
     */
    protected function dispatchSweep(int $store, int $secondsAgo = 0, ?string $from = null): void
    {
        $this->ago($secondsAgo, fn () => Bus::dispatch(new CostSoldLines($store, $from)));
    }

    /** The raw keys of a queue: [list length, delayed set size, reserved set size]. */
    protected function keys(string $queue): array
    {
        $redis = Redis::connection('default');

        return [(int) $redis->llen("queues:{$queue}"), (int) $redis->zcard("queues:{$queue}:delayed"), (int) $redis->zcard("queues:{$queue}:reserved")];
    }
}
