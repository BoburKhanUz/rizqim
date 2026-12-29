<?php

namespace Tests\Feature\RedisAway;

use App\Domain\Marketplace\MarketplaceRevision;
use App\Domain\Marketplace\ReadModelCache;
use App\Domain\Realtime\ChangeRevision;
use App\Support\RedisAway\Outage;
use App\Support\RedisAway\StandIn;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Facade;
use ReflectionProperty;

/**
 * The application as production configures it (cache, queue, sessions and revisions in Redis), with a Redis that is not
 * there: a closed port by default. Every request() starts as a new PHP-FPM process does, without the connections and the
 * in-process state of the one before.
 */
trait WithoutRedis
{
    /** @param array<string, mixed> $server host, port of the Redis that is away; by default a closed port of this process */
    protected function takeRedisAway(array $server = []): void
    {
        $server += ['host' => '127.' . (getmypid() >> 16 & 127) . '.' . (getmypid() >> 8 & 255) . '.' . (getmypid() & 254 | 1), 'port' => 1];
        config([
            'database.redis.default' => $server + (array) config('database.redis.default'),
            'database.redis.cache' => $server + (array) config('database.redis.cache'),
            'database.redis_away.read_timeout_in_console' => true,
            'cache.default' => 'redis',
            'cache.limiter' => 'redis_state',
            'marketplace.cache_store' => 'redis_strict',
            'realtime.revision_store' => 'redis_strict',
            'queue.default' => 'redis',
            'queue.connections.sweep' => ['retry_after' => 300] + (array) config('queue.connections.redis'),
            'session.driver' => 'redis',
        ]);
        $this->newProcess();
        $this->beforeApplicationDestroyed(fn () => $this->forgetOutage());
    }

    protected function outage(): Outage
    {
        return Outage::of('default');
    }

    /** The mark is a file: it outlives the test */
    protected function forgetOutage(): void
    {
        array_map(unlink(...), glob(storage_path('framework/redis-*.*')) ?: []);
        $this->lookAgain();
    }

    /** What this process believes about Redis is forgotten; the files are read anew */
    protected function lookAgain(): void
    {
        // Connections hold their Outage, so the objects stay
        foreach ((new ReflectionProperty(Outage::class, 'known'))->getValue() as $outage) {
            foreach (['state' => null, 'recent' => false, 'unwritten' => false, 'lookedAt' => -1.0] as $property => $value) {
                (new ReflectionProperty(Outage::class, $property))->setValue($outage, $value);
            }
        }
        StandIn::$owes = false;
    }

    /** What the next PHP-FPM process would build anew */
    protected function newProcess(): void
    {
        foreach (['redis', 'cache', 'cache.store', 'queue', 'queue.connection', 'session', 'session.store', ChangeRevision::class,
            MarketplaceRevision::class, ReadModelCache::class] as $service) {
            $this->app->forgetInstance($service);
            Facade::clearResolvedInstance($service);
        }
        // The named limiters are registered at boot, so the limiter itself stays and gets the new store
        (new ReflectionProperty(RateLimiter::class, 'cache'))->setValue(
            $this->app->make(RateLimiter::class),
            $this->app->make('cache')->driver(config('cache.limiter')),
        );
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();
    }
}
