<?php

namespace App\Support\RedisAway;

use Closure;
use Illuminate\Cache\PhpRedisLock;
use Illuminate\Cache\RedisLock;
use Illuminate\Cache\RedisStore;
use Illuminate\Contracts\Redis\Factory;
use Illuminate\Redis\Connections\PhpRedisConnection;
use RedisException;

/**
 * The Redis cache store of the application (config/cache.php, `away`). With Redis up it is RedisStore. While Redis is
 * away nothing throws:
 *
 * - `away` => 'miss' (the default store): a read finds nothing and a value is not kept, so everybody reads the source.
 *   Counters (add, increment) and locks are kept in the database. A forgotten key is owed to Redis (StandIn::owe): it
 *   is deleted there before Redis is read again, or a permission taken away meanwhile would come back with it.
 * - `away` => 'database' (the store of the limits and of what sign-in remembers): values are kept in the database too,
 *   and move to Redis when it is back.
 *
 * A store without `away` is Laravel's own and throws: for code that has its own answer to that.
 */
final class StandInStore extends RedisStore
{
    /** As the framework's database store has it */
    private const FOREVER = 315360000;

    public function __construct(Factory $redis, string $prefix, string $connection, mixed $serializable, private readonly bool $keeps)
    {
        parent::__construct($redis, $prefix, $connection, $serializable);
    }

    public function outage(): Outage
    {
        return Outage::of($this->connection);
    }

    public function get($key)
    {
        return $this->ask(fn () => parent::get($key), fn () => $this->kept([$key])[$key]);
    }

    public function many(array $keys)
    {
        return $this->ask(fn () => parent::many($keys), fn () => $this->kept($keys));
    }

    public function put($key, $value, $seconds)
    {
        return $this->ask(fn () => parent::put($key, $value, $seconds), fn () => $this->keep([$key => $value], $seconds));
    }

    public function putMany(array $values, $seconds)
    {
        return $this->ask(fn () => parent::putMany($values, $seconds), fn () => $this->keep($values, $seconds));
    }

    public function forever($key, $value)
    {
        return $this->ask(fn () => parent::forever($key, $value), fn () => $this->keep([$key => $value], self::FOREVER));
    }

    public function add($key, $value, $seconds)
    {
        return $this->ask(fn () => parent::add($key, $value, $seconds), fn () => $this->addHere($key, $value, $seconds));
    }

    public function increment($key, $value = 1)
    {
        return $this->ask(fn () => parent::increment($key, $value), fn () => $this->count($key, (int) $value));
    }

    public function decrement($key, $value = 1)
    {
        return $this->ask(fn () => parent::decrement($key, $value), fn () => $this->count($key, -(int) $value));
    }

    public function forget($key)
    {
        return $this->ask(fn () => parent::forget($key), function () use ($key) {
            StandIn::connection()->table(StandIn::table())->whereIn('key', [$this->value($key), $this->counter($key)])->delete();
            StandIn::owe($this->connection, [$this->prefix . $key]);

            return true;
        });
    }

    public function lock($name, $seconds = 0, $owner = null)
    {
        return new StandInLock($this->outage(), $this->lockConnection, $this->prefix . $name, (int) $seconds, $owner,
            function (string $owner) use ($name, $seconds): RedisLock {
                $connection = $this->lockConnection();
                $lock = $connection instanceof PhpRedisConnection ? PhpRedisLock::class : RedisLock::class;

                return new $lock($connection, $this->prefix . $name, (int) $seconds, $owner);
            });
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $redis
     * @param  Closure(): T  $otherwise
     * @return T
     */
    private function ask(Closure $redis, Closure $otherwise): mixed
    {
        if ($this->outage()->state() === null) {
            try {
                return $redis();
            } catch (RedisException $e) {
                if (!$e instanceof RedisAway && Outage::kindOf($e) === null) {
                    throw $e;
                }
            }
        }

        return $otherwise();
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<string, mixed>
     */
    private function kept(array $keys): array
    {
        $found = $this->keeps && $keys !== []
            ? StandIn::store()->many([...array_map($this->value(...), $keys), ...array_map($this->counter(...), $keys)])
            : [];
        $kept = [];
        foreach ($keys as $key) {
            $kept[$key] = $found[$this->value($key)] ?? $found[$this->counter($key)] ?? null;
        }

        return $kept;
    }

    /**
     * A value that is put replaces everything under its key: a count here, and what Redis has, also when the value has
     * expired by the time Redis is back.
     *
     * @param  array<string|int, mixed>  $values
     */
    private function keep(array $values, mixed $seconds): bool
    {
        if (!$this->keeps || $values === []) {
            return false;
        }
        $keys = array_map(strval(...), array_keys($values));
        StandIn::owe($this->connection, array_map(fn (string $key) => $this->prefix . $key, $keys));
        StandIn::connection()->table(StandIn::table())->whereIn('key', array_map($this->counter(...), $keys))->delete();

        return StandIn::store()->putMany(array_combine(array_map($this->value(...), $keys), $values), $seconds);
    }

    /** add(key, 0) begins a count; anything else added is a value */
    private function addHere(string $key, mixed $value, mixed $seconds): bool
    {
        $store = StandIn::store();
        [$count, $kept] = [$value === 0, $this->value($key)];
        if ($store->get($count ? $kept : $this->counter($key)) !== null) {
            return false;
        }

        return $store->add($count ? $this->counter($key) : $kept, $value, $seconds);
    }

    /** INCRBY: a key that is not there starts from nothing. A value that was put is counted on as it is */
    private function count(string $key, int $by): int
    {
        $store = StandIn::store();
        $count = $store->increment($this->value($key), $by);
        if ($count === false) {
            $count = $store->increment($this->counter($key), $by);
        }
        if ($count === false) {
            $count = $store->add($this->counter($key), $by, 86400) ? $by : $store->increment($this->counter($key), $by);
        }

        return (int) $count;
    }

    private function value(string|int $key): string
    {
        return StandIn::VALUES . $this->prefix . $key;
    }

    private function counter(string|int $key): string
    {
        return StandIn::COUNTS . $this->prefix . $key;
    }
}
