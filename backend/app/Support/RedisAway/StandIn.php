<?php

namespace App\Support\RedisAway;

use Illuminate\Cache\DatabaseStore;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What the database keeps for the cache while Redis is away, in the framework's own tables `cache` and `cache_locks`:
 *
 *     redis-away:{key}   a value that was put (a lockout, a ticket, an id): set in Redis when it is back, as it is
 *     redis-count:{key}  what was counted meanwhile (add 0, increment): added to the count Redis has
 *     redis-owed:{hash}  a key Redis still has and must not: deleted there before Redis is read again
 */
final class StandIn
{
    public const VALUES = 'redis-away:';

    public const COUNTS = 'redis-count:';

    public const OWED = 'redis-owed:';

    private const OWED_SECONDS = 172800;

    /** This process owes something: Recovery looks right after the response */
    public static bool $owes = false;

    /** What must outlive an outage: lockouts, codes, tickets, heartbeats, the cart on the customer's screen. The default store unless that is Redis (config cache.limiter) */
    public static function memory(): Repository
    {
        return Cache::store(config('cache.limiter'));
    }

    /** The table by its whole keys (VALUES or COUNTS, and the key as Redis has it) */
    public static function store(): DatabaseStore
    {
        return new DatabaseStore(self::connection(), self::table());
    }

    public static function debt(string $connection, string $key, ?string $owner = null): string
    {
        return self::OWED . sha1($connection . '|' . $key . '|' . $owner);
    }

    /**
     * The keys (with their prefix) are to be deleted on a Redis connection; with $owner only while that owner holds them.
     *
     * @param  list<string>  $keys
     */
    public static function owe(string $connection, array $keys, ?string $owner = null): void
    {
        $until = now()->getTimestamp() + self::OWED_SECONDS;
        foreach (array_chunk($keys, 500) as $chunk) {
            self::connection()->table(self::table())->upsert(array_map(fn (string $key) => [
                'key' => self::debt($connection, $key, $owner),
                'value' => json_encode(['connection' => $connection, 'key' => $key, 'owner' => $owner], JSON_THROW_ON_ERROR),
                'expiration' => $until,
            ], $chunk), 'key');
        }
        self::$owes = self::$owes || $keys !== [];
    }

    /**
     * The keys of a cache store that could not be deleted now. Nothing for a store that is not on the guarded Redis; a
     * failure is reported, not thrown: it is called after a commit.
     *
     * @param  list<string>  $keys
     */
    public static function oweForgetting(string $store, array $keys): void
    {
        $config = (array) config("cache.stores.{$store}");
        $connection = (string) ($config['connection'] ?? 'default');
        if (($config['driver'] ?? null) !== 'redis' || !config("database.redis.{$connection}.guard")) {
            return;
        }
        $prefix = (string) ($config['prefix'] ?? config('cache.prefix'));
        rescue(fn () => self::owe($connection, array_map(fn (string $key) => $prefix . $key, $keys)));
    }

    public static function connection(): Connection
    {
        return DB::connection(config('cache.stores.database.connection'));
    }

    public static function queueConnection(): Connection
    {
        return DB::connection(config('queue.connections.database.connection'));
    }

    public static function table(): string
    {
        return (string) config('cache.stores.database.table', 'cache');
    }

    public static function lockTable(): string
    {
        return (string) (config('cache.stores.database.lock_table') ?? 'cache_locks');
    }
}
