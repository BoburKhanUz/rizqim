<?php

namespace App\Support\RedisAway;

use Closure;
use Illuminate\Cache\LuaScripts;
use Illuminate\Cache\RedisStore;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Redis\RedisManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RedisException;
use stdClass;
use Throwable;

/**
 * The way back from an outage. attempt() runs after a response, in an idle queue worker and in `redis:catch-up` (every
 * minute), never while somebody waits: it asks Redis whether it takes writes again, pays what is owed (StandIn), moves
 * the values, and only then lets the others read Redis (Outage::over). The parked jobs follow.
 *
 * One process at a time pays and moves, whatever container it is in (inTurn). A row leaves the database in the
 * transaction that brought it to Redis, so a process that dies half way loses nothing: its rows are still there and are
 * brought again. Again is once: a deletion and a value that is set are the same the second time, and a count remembers
 * in Redis how much of its row is in it (ADD_ONCE).
 */
final class Recovery
{
    /** Jobs moved by whoever noticed that Redis is back; the rest is the command's */
    private const JOBS_AT_ONCE = 200;

    /** Rows of one turn: they are locked meanwhile */
    private const ROWS_AT_ONCE = 200;

    /** A job reserved for longer than any worker may run it: its worker is gone */
    private const RESERVED_SECONDS = 600;

    /**
     * KEYS: the count, what of this row was added. ARGV: the row's number, its seconds left, '1': the key was forgotten
     * before the count began. In one step, so there is no moment between the count and the note.
     */
    private const ADD_ONCE = <<<'LUA'
        if ARGV[3] == '1' then redis.call('del', KEYS[1], KEYS[2]) end
        local by = tonumber(ARGV[1]) - tonumber(redis.call('get', KEYS[2]) or 0)
        local known = redis.call('exists', KEYS[1]) == 1
        if type(redis.pcall('incrby', KEYS[1], by)) == 'table' then
            redis.call('set', KEYS[1], ARGV[1])
            known = false
        end
        if not known then redis.call('expire', KEYS[1], ARGV[2]) end
        redis.call('set', KEYS[2], ARGV[1], 'EX', math.min(tonumber(ARGV[2]), 172800))
        return 1
        LUA;

    /** After a response and between jobs: nothing to do costs one look at a file */
    public static function attempt(): void
    {
        try {
            $away = false;
            foreach (self::servers() as [$outage, $connections]) {
                $away = $away || $outage->state() !== null;
                if ($outage->claimProbe()) {
                    self::comeBack($outage, $connections);
                }
            }
            if (!$away && StandIn::$owes) {
                self::settle(self::unguarded());
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * `redis:catch-up`: asks now, whatever this container believes, and leaves nothing behind.
     *
     * @return array{away: bool, jobs: int}
     */
    public static function catchUp(int $seconds): array
    {
        $jobs = 0;
        try {
            foreach (self::servers() as [$outage, $connections]) {
                if ($outage->claimProbe(now: true)) {
                    $jobs += self::comeBack($outage, $connections, patience: 5);
                } else { // a new container has no mark: what others owe is paid before it reads Redis
                    self::ask($connections);
                }
            }
            $away = collect(self::servers())->contains(fn (array $server) => $server[0]->state() !== null);
            if (!$away) {
                self::settle(self::unguarded(), patience: 5);
                $jobs += self::moveJobs(PHP_INT_MAX, $seconds);
            }
        } catch (RedisException $e) {
            if (!$e instanceof RedisAway) {
                report($e);
            }
            $away = true;
        }
        $now = now()->getTimestamp();
        foreach ([StandIn::VALUES, StandIn::COUNTS, StandIn::OWED] as $prefix) {
            StandIn::connection()->table(StandIn::table())->where('key', 'like', $prefix . '%')->where('expiration', '<', $now)->delete();
        }
        StandIn::connection()->table(StandIn::lockTable())->where('key', 'like', StandIn::VALUES . '%')->where('expiration', '<', $now)->delete();

        return ['away' => $away, 'jobs' => $jobs];
    }

    /** How many jobs wait in the database for Redis */
    public static function parked(): int
    {
        return StandIn::queueConnection()->table((string) config('queue.connections.database.table', 'jobs'))->where('queue', 'like', ParkedJobs::NAME . '%')->count();
    }

    /**
     * @param  list<string>  $connections
     * @return int the jobs moved
     */
    private static function comeBack(Outage $outage, array $connections, int $patience = 0): int
    {
        try {
            self::ask($connections);
        } catch (RedisAway) {
            return 0; // still away
        }
        if (!self::settle(self::unguarded(), $patience)) {
            return 0; // somebody else is at it: the mark stays until all is paid
        }
        $outage->over();

        return self::moveJobs(self::JOBS_AT_ONCE, 5);
    }

    /**
     * Written, not only asked: a full Redis answers PING.
     *
     * @param  list<string>  $connections
     *
     * @throws RedisAway
     */
    private static function ask(array $connections): void
    {
        try {
            $redis = self::unguarded();
            foreach ($connections as $name) {
                $redis->connection($name)->command('setex', ['redis-away:probe', 10, '1']);
            }
        } catch (Throwable $e) { // an unknown host name is an ErrorException
            throw new RedisAway('Redis is away: ' . $e->getMessage(), 0, $e);
        }
    }

    /** Whether nothing is owed any more; false: another process has the turn, for longer than $patience seconds */
    private static function settle(RedisManager $redis, int $patience = 0): bool
    {
        foreach ([self::payDebts(...), self::moveValues(...)] as $work) {
            do {
                $until = microtime(true) + $patience;
                while (($left = self::inTurn(fn () => $work($redis))) === null) {
                    if (microtime(true) >= $until) {
                        return false;
                    }
                    usleep(50_000);
                }
            } while ($left);
        }
        StandIn::$owes = false;

        return true;
    }

    /**
     * In a transaction and under its lock (not a session's: PgBouncer), so the turn ends with the process.
     *
     * @param  Closure(): bool  $work
     * @return bool|null null: it is another process's turn
     */
    private static function inTurn(Closure $work): ?bool
    {
        return StandIn::connection()->transaction(fn (ConnectionInterface $database): ?bool => $database
            ->scalar('SELECT pg_try_advisory_xact_lock(?)', [crc32('redis-away:settle')], false) ? $work() : null);
    }

    /** One turn of deletions; whether there may be more */
    private static function payDebts(RedisManager $redis): bool
    {
        $rows = self::rows([StandIn::OWED]);
        foreach ($rows as $row) {
            $debt = json_decode((string) $row->value, true);
            $connection = $redis->connection($debt['connection']);
            $debt['owner'] === null
                ? $connection->command('del', [$debt['key']])
                : $connection->command('eval', [LuaScripts::releaseLock(), [$debt['key'], $debt['owner']], 1]);
        }

        return self::done($rows->pluck('key'));
    }

    /**
     * One turn of the values kept meanwhile; whether there may be more. What was put is set, as it is: it is newer than
     * what Redis has. Only what was counted (StandIn::COUNTS) is added.
     */
    private static function moveValues(RedisManager $redis): bool
    {
        $rows = self::rows([StandIn::VALUES, StandIn::COUNTS]);
        $connection = (string) config('cache.stores.redis.connection', 'cache');
        $to = new RedisStore($redis, '', $connection);
        $values = StandIn::store()->many($rows->pluck('key')->all());
        // Forgotten since the debts were paid: paid here, or it would take the value with it later
        $debts = $rows->mapWithKeys(fn (stdClass $row) => [$row->key => StandIn::debt($connection, self::inRedis($row->key))]);
        $notes = [];
        $owed = self::table()->whereIn('key', $debts->values())->lock('FOR UPDATE SKIP LOCKED')->pluck('key')->flip();
        foreach ($rows as $row) {
            [$key, $value, $left] = [self::inRedis($row->key), $values[$row->key], (int) $row->expiration - now()->getTimestamp()];
            if ($value === null || $left <= 0) {
                continue;
            }
            if (str_starts_with($row->key, StandIn::COUNTS)) {
                $notes[] = $note = 'redis-away:added:' . sha1($row->key . '|' . $row->expiration);
                $moved = $to->connection()->command('eval', [self::ADD_ONCE, [$key, $note, (int) $value, $left, $owed->has($debts[$row->key]) ? '1' : '0'], 2]);
            } else {
                $moved = $to->put($key, $value, $left);
            }
            if (!$moved) {
                throw new RedisException('Refused: ' . $key); // the rows stay
            }
        }

        if ($notes !== []) { // the rows are gone then, and a new one of the same key counts from nothing
            StandIn::connection()->afterCommit(fn () => rescue(fn () => $to->connection()->command('del', $notes), report: false));
        }

        return self::done($rows->pluck('key')->merge($owed->keys()));
    }

    /**
     * @param  list<string>  $prefixes
     * @return Collection<int, stdClass>
     */
    private static function rows(array $prefixes): Collection
    {
        // A row somebody is writing is his: it comes with the next turn, or with what he owes himself
        return self::table()->where(function (Builder $query) use ($prefixes) {
            foreach ($prefixes as $prefix) {
                $query->orWhere('key', 'like', $prefix . '%');
            }
        })->orderBy('key')->limit(self::ROWS_AT_ONCE)->lock('FOR UPDATE SKIP LOCKED')->get();
    }

    /** @param Collection<int, string> $keys */
    private static function done(Collection $keys): bool
    {
        return $keys->isNotEmpty() && self::table()->whereIn('key', $keys)->delete() > 0;
    }

    private static function table(): Builder
    {
        return StandIn::connection()->table(StandIn::table());
    }

    /** redis-away:{key}, redis-count:{key} */
    private static function inRedis(string $key): string
    {
        return Str::after($key, ':');
    }

    private static function moveJobs(int $most, int $seconds): int
    {
        $database = StandIn::queueConnection();
        $table = (string) config('queue.connections.database.table', 'jobs');
        $until = time() + $seconds;
        $moved = 0;
        while ($moved < $most && time() < $until) {
            // One at a time: a job is in Redis or here, and twice only if the database fails between the two
            $one = $database->transaction(function () use ($database, $table) {
                $job = $database->table($table)->where('queue', 'like', ParkedJobs::NAME . '%')
                    ->where(fn ($query) => $query->whereNull('reserved_at')->orWhere('reserved_at', '<', now()->getTimestamp() - self::RESERVED_SECONDS))
                    ->orderBy('id')->lock('FOR UPDATE SKIP LOCKED')->first();
                if ($job === null) {
                    return false;
                }
                [, $connection, $queue] = explode(':', (string) $job->queue, 3);
                $payload = json_decode((string) $job->payload, flags: JSON_THROW_ON_ERROR);
                $payload->attempts = (int) $job->attempts;
                (new ParkingQueue(app('redis'), 'default', $connection))->takeBack(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $queue, (int) $job->available_at);
                $database->table($table)->where('id', $job->id)->delete();

                return true;
            });
            if (!$one) {
                break;
            }
            $moved++;
        }
        if ($moved > 0) {
            Log::warning('Redis is back: jobs that waited in the database are in the queue', ['jobs' => $moved]);
        }

        return $moved;
    }

    /** @return list<array{0: Outage, 1: list<string>}> the servers of the guarded connections */
    private static function servers(): array
    {
        $servers = [];
        foreach ((array) config('database.redis') as $name => $connection) {
            if (is_array($connection) && ($connection['guard'] ?? false)) {
                $outage = Outage::of((string) $name);
                $servers[spl_object_id($outage)] ??= [$outage, []];
                $servers[spl_object_id($outage)][1][] = (string) $name;
            }
        }

        return array_values($servers);
    }

    /** Connections of its own that do not look at the mark: this is who takes it away */
    private static function unguarded(): RedisManager
    {
        $config = (array) config('database.redis');
        $limits = ['timeout' => (float) config('database.redis_away.connect_timeout', 0.5), 'read_timeout' => (float) config('database.redis_away.read_timeout', 1.0), 'max_retries' => 0];
        foreach ($config as $name => $connection) {
            if (is_array($connection) && ($connection['guard'] ?? false)) {
                $config[$name] = $limits + $connection;
            }
        }

        return new RedisManager(app(), (string) config('database.redis.client', 'phpredis'), $config);
    }
}
