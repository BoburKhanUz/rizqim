<?php

namespace App\Support\RedisAway;

use Illuminate\Cache\CacheManager;
use Illuminate\Cache\RateLimiter;
use Illuminate\Queue\QueueManager;
use Illuminate\Redis\RedisManager;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\ServiceProvider;

/**
 * Selling goes on while the shared Redis is away (docs/OPERATIONS.md, section 53): the one place where the framework's
 * Redis connections, cache store, rate limiter and queue get their other road. Nothing changes while Redis is up.
 */
final class RedisAwayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->callAfterResolving('redis', fn (RedisManager $redis) => self::guard($redis));
        $this->callAfterResolving('cache', function (CacheManager $cache) {
            $cache->extend('redis', function ($app, array $config) {
                /** @var CacheManager $this */
                if (!isset($config['away'])) {
                    return $this->createRedisDriver($config);
                }
                $connection = $config['connection'] ?? 'default';
                $store = new StandInStore($app['redis'], $this->getPrefix($config), $connection, $this->getSerializableClasses($config), $config['away'] === 'database');

                return $this->repository($store->setLockConnection($config['lock_connection'] ?? $connection), $config);
            });
        });
        $this->callAfterResolving('queue', fn (QueueManager $queue) => $queue->addConnector('redis', fn () => new ParkingConnector($this->app['redis'])));
        $this->app->extend(RateLimiter::class, fn (RateLimiter $limiter, $app) => new StandInLimiter($app['cache']->driver($app['config']->get('cache.limiter'))));
        $this->app->bind(ThrottleRequests::class, ThrottleWithoutRedis::class);
    }

    public function boot(): void
    {
        $this->app->terminating(fn () => Recovery::attempt());
    }

    public static function guard(RedisManager $redis): RedisManager
    {
        return $redis->extend('phpredis', fn () => new GuardedConnector);
    }
}
