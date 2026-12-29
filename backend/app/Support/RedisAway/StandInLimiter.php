<?php

namespace App\Support\RedisAway;

use Illuminate\Cache\RateLimiter;
use RedisException;

/**
 * The rate limiter over the store of config('cache.limiter'): while Redis is away it counts in the database (StandInStore,
 * `away` => 'database'). So a limit nobody thought about keeps holding; which ones are let go is ThrottleWithoutRedis's.
 */
final class StandInLimiter extends RateLimiter
{
    public function outage(): ?Outage
    {
        $store = $this->cache->getStore();

        return $store instanceof StandInStore ? $store->outage() : null;
    }

    protected function withoutSerializationOrCompression(callable $callback)
    {
        $store = $this->cache->getStore();
        if ($store instanceof StandInStore) {
            try {
                $store->connection();
            } catch (RedisException) {
                return $callback();
            }
        }

        return parent::withoutSerializationOrCompression($callback);
    }
}
