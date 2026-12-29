<?php

namespace App\Domain\Courier\Tracking;

use Closure;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use LogicException;
use Throwable;

/**
 * Phase 7, K3-S5: the GeoStore in `redis-geo` (config database.redis.geo): a small Redis that keeps nothing on disk and may
 * drop any key.
 *
 *     courier:pos:{courier}   hash s(hift) lat lng acc at(ms) m(easured, ms)          Gps::keepSeconds() after the point
 *     courier:hb:{courier}    hash s(hift) d(evice) loc seen mock pace pushed told    24 hours
 *     courier:over:{shift}    a shift that ended a moment ago: 0; or moved: the       60 seconds
 *                             one device that is heard
 *     geo:pressure            upload_s under pressure
 *     geo:swept, geo:since    GeoStore::listeningSince
 *     geo:missed              GeoStore::miss: from:until
 *     geo:batches:{minute}    how many batches came
 *
 * What reads and writes at once is a script: two batches of a phone, and the end of its shift, may meet.
 *
 * Down: one warning without the command, and for DOWN_SECONDS nobody of this container asks again. A Redis that is gone
 * costs a quarter of a second a time (its name may cost more), and it is asked in the middle of other requests. The mark
 * is a file: the location route writes nothing to the shared Redis.
 */
final class RedisGeo implements GeoStore
{
    private const DOWN = 'courier-geo-down';

    private const DOWN_SECONDS = 10;

    /** The end of a shift (or its move to another phone) and a batch that passed the guard before it: longer than any request of the pool */
    private const OVER_SECONDS = 60;

    private const BEGIN = <<<'LUA'
        redis.call('SET', KEYS[3], ARGV[2], 'EX', ARGV[5])
        local hb = redis.call('HMGET', KEYS[2], 's', 'd')
        if hb[1] ~= ARGV[1] or hb[2] ~= ARGV[2] then
            redis.call('DEL', KEYS[1], KEYS[2])
        end
        redis.call('HSET', KEYS[2], 's', ARGV[1], 'd', ARGV[2], 'loc', ARGV[3])
        redis.call('EXPIRE', KEYS[2], ARGV[4])
        return 1
        LUA;

    private const BATCH = <<<'LUA'
        redis.call('INCR', KEYS[4])
        redis.call('EXPIRE', KEYS[4], 900)
        local heard = redis.call('GET', KEYS[3])
        if heard and heard ~= ARGV[2] then
            return 0
        end
        local shift = redis.call('HGET', KEYS[2], 's')
        if shift and shift ~= ARGV[1] then
            if tonumber(shift) > tonumber(ARGV[1]) then
                return 0
            end
            redis.call('DEL', KEYS[1], KEYS[2])
        end
        redis.call('HSET', KEYS[2], 's', ARGV[1], 'd', ARGV[2], 'loc', ARGV[3], 'pace', ARGV[13])
        if ARGV[5] ~= '' then
            redis.call('HSET', KEYS[2], 'mock', ARGV[5])
        end
        redis.call('EXPIRE', KEYS[2], ARGV[4])
        if ARGV[8] ~= '' then
            local measured = redis.call('HGET', KEYS[1], 'm') or redis.call('HGET', KEYS[1], 'at')
            if not measured or tonumber(measured) < tonumber(ARGV[11]) then
                redis.call('HSET', KEYS[1], 's', ARGV[1], 'lat', ARGV[8], 'lng', ARGV[9], 'acc', ARGV[10], 'at', ARGV[11], 'm', ARGV[11])
                redis.call('EXPIRE', KEYS[1], ARGV[12])
            end
        end
        if ARGV[6] == '1' and redis.call('EXISTS', KEYS[1]) == 1 then
            redis.call('HSET', KEYS[1], 'at', ARGV[3] .. '000')
            redis.call('EXPIRE', KEYS[1], ARGV[7])
        end
        return 1
        LUA;

    private const SEEN = <<<'LUA'
        if redis.call('HGET', KEYS[1], 'd') == ARGV[1] then
            redis.call('HSET', KEYS[1], 'seen', ARGV[2])
        end
        return 1
        LUA;

    private const WIPE = <<<'LUA'
        if ARGV[1] ~= '' then
            redis.call('SET', KEYS[3], '0', 'EX', ARGV[2])
        end
        for i = 1, 2 do
            local shift = redis.call('HGET', KEYS[i], 's')
            if ARGV[1] == '' or shift == ARGV[1] then
                redis.call('DEL', KEYS[i])
            end
        end
        return 1
        LUA;

    private const CLAIM = <<<'LUA'
        if redis.call('HGET', KEYS[1], 's') ~= ARGV[1] then
            return 0
        end
        local last = redis.call('HGET', KEYS[1], ARGV[2])
        if last and tonumber(last) > tonumber(ARGV[4]) then
            return 0
        end
        redis.call('HSET', KEYS[1], ARGV[2], ARGV[3])
        return 1
        LUA;

    private const LISTENING = <<<'LUA'
        local swept = redis.call('GET', KEYS[1])
        redis.call('SET', KEYS[1], ARGV[1], 'EX', 172800)
        if not swept or tonumber(ARGV[1]) - tonumber(swept) > tonumber(ARGV[2]) then
            redis.call('SET', KEYS[2], ARGV[1], 'EX', 172800)
        end
        return tonumber(redis.call('GET', KEYS[2]) or '0')
        LUA;

    public function read(array $courierIds): GeoState
    {
        $rows = $this->ask(fn (PhpRedisConnection $redis) => $redis->pipeline(function ($pipe) use ($courierIds) {
            $pipe->get('geo:pressure');
            foreach ($courierIds as $id) {
                $pipe->hgetall(self::signal($id));
                $pipe->hgetall(self::position($id));
            }
        }));
        if (!is_array($rows) || count($rows) !== 1 + 2 * count($courierIds)) {
            throw $this->down('incomplete answer');
        }

        $records = [];
        foreach ($courierIds as $i => $id) {
            [$hb, $pos] = [$rows[1 + 2 * $i], $rows[2 + 2 * $i]];
            if (!is_array($hb) || !isset($hb['s'])) {
                continue;
            }
            $records[$id] = new GeoRecord(
                (int) $hb['s'],
                isset($hb['loc']) ? (int) $hb['loc'] : null,
                isset($hb['seen']) ? (int) $hb['seen'] : null,
                ($hb['mock'] ?? '0') === '1',
                is_array($pos) && isset($pos['at']) && ($pos['s'] ?? null) === $hb['s']
                    ? new GeoPoint((float) $pos['lat'], (float) $pos['lng'], (float) $pos['acc'], (int) $pos['at'], isset($pos['m']) ? (int) $pos['m'] : null) : null,
                isset($hb['pace']) ? (int) $hb['pace'] : null,
            );
        }

        return new GeoState($records, is_numeric($rows[0]) ? (int) $rows[0] : null);
    }

    public function begin(int $courierId, int $shiftId, int $deviceId, int $now): void
    {
        $this->script(self::BEGIN, [self::position($courierId), self::signal($courierId), self::over($shiftId)], [$shiftId, $deviceId, $now, self::signalTtl(), self::OVER_SECONDS]);
    }

    public function admit(int $shiftId, int $deviceId): void
    {
        $this->ask(fn (PhpRedisConnection $redis) => $redis->command('setex', [self::over($shiftId), self::OVER_SECONDS, (string) $deviceId]));
    }

    public function batch(IngestClaims $claims, int $now, ?bool $mock, ?GeoPoint $point, bool $still, ?int $pace = null): bool
    {
        $pace ??= (int) config('courier.gps.active.upload_s');
        $keep = Gps::keepSeconds($pace);
        $left = $point !== null ? $keep - $point->ageSeconds($now) : 0;
        $place = $point !== null && $left > 0 ? [self::exact($point->lat), self::exact($point->lng), self::exact($point->accuracy), $point->at, $left] : ['', '', '', '', ''];

        return $this->script(self::BATCH,
            [self::position($claims->courierId), self::signal($claims->courierId), self::over($claims->shiftId), self::batches($now)],
            [$claims->shiftId, $claims->deviceId, $now, self::signalTtl(), $mock === null ? '' : (int) $mock, (int) $still, $keep, ...$place, $pace]) === 1;
    }

    public function seen(int $courierId, int $deviceId, int $now): void
    {
        $this->script(self::SEEN, [self::signal($courierId)], [$deviceId, $now]);
    }

    public function wipe(int $courierId, ?int $shiftId): void
    {
        $this->script(self::WIPE, [self::position($courierId), self::signal($courierId), self::over($shiftId ?? 0)], [$shiftId ?? '', self::OVER_SECONDS]);
    }

    public function claim(int $courierId, int $shiftId, GeoClaim $field, int $now, int $before): bool
    {
        return $this->script(self::CLAIM, [self::signal($courierId)], [$shiftId, $field->value, $now, $before]) === 1;
    }

    public function listeningSince(int $now, int $gap): int
    {
        return $this->script(self::LISTENING, ['geo:swept', 'geo:since'], [$now, $gap]);
    }

    public function listenAnew(int $now): void
    {
        $this->ask(fn (PhpRedisConnection $redis) => $redis->command('setex', ['geo:since', 172800, (string) $now]));
    }

    public function miss(int $from, int $until): void
    {
        $this->ask(fn (PhpRedisConnection $redis) => $redis->command('setex', ['geo:missed', 172800, "{$from}:{$until}"]));
    }

    public function missed(): ?array
    {
        $said = $this->ask(fn (PhpRedisConnection $redis) => $redis->command('get', ['geo:missed']));
        [$from, $until] = array_pad(explode(':', is_string($said) ? $said : ''), 2, '');

        return is_numeric($from) && is_numeric($until) ? [(int) $from, (int) $until] : null;
    }

    public function press(?int $uploadSeconds, int $seconds): void
    {
        $this->ask(fn (PhpRedisConnection $redis) => $uploadSeconds === null
            ? $redis->command('del', ['geo:pressure'])
            : $redis->command('setex', ['geo:pressure', max(1, $seconds), (string) $uploadSeconds]));
    }

    public function vitals(int $now): array
    {
        $minutes = range(1, 5);
        /** @var array{0: mixed, 1: mixed, 2: mixed} $told */
        $told = $this->ask(fn (PhpRedisConnection $redis) => [
            $redis->command('mget', [array_map(fn (int $ago) => self::batches($now - 60 * $ago), $minutes)]),
            $redis->command('info', ['memory']),
            $redis->command('info', ['stats']),
        ]);
        $number = fn (mixed $info, string $key): ?int => is_array($info) && is_numeric($info[$key] ?? null) ? (int) $info[$key] : null;

        return [
            'batches_per_minute' => round(array_sum(array_map('intval', is_array($told[0]) ? $told[0] : [])) / count($minutes), 1),
            'memory_used_bytes' => $number($told[1], 'used_memory'),
            'memory_max_bytes' => $number($told[1], 'maxmemory') ?: null,
            'evicted_keys' => $number($told[2], 'evicted_keys'),
        ];
    }

    /**
     * @param  list<string>  $keys
     * @param  list<int|string>  $arguments
     */
    private function script(string $script, array $keys, array $arguments): int
    {
        $answer = $this->ask(fn (PhpRedisConnection $redis) => $redis->command('eval', [$script, [...$keys, ...array_map('strval', $arguments)], count($keys)]));

        // phpredis answers false to a script the server refused (out of memory, read only): as good as no answer
        return is_int($answer) ? $answer : throw $this->down('refused');
    }

    /**
     * @template T
     *
     * @param  Closure(PhpRedisConnection): T  $question
     * @return T
     *
     * @throws GeoDown
     */
    private function ask(Closure $question): mixed
    {
        if (rescue(fn () => Cache::store('file')->has(self::DOWN), false, false)) {
            throw new GeoDown();
        }
        try {
            $redis = Redis::connection((string) config('courier.gps.connection'));

            return $redis instanceof PhpRedisConnection ? $question($redis) : throw new LogicException('REDIS_CLIENT must be phpredis');
        } catch (Throwable $e) {
            throw $this->down($e::class);
        }
    }

    private function down(string $why): GeoDown
    {
        rescue(fn () => Cache::store('file')->put(self::DOWN, 1, self::DOWN_SECONDS), report: false);
        Log::warning('redis-geo does not answer: the couriers\' positions are not known', ['why' => $why]);

        return new GeoDown();
    }

    private static function position(int $courierId): string
    {
        return "courier:pos:{$courierId}";
    }

    private static function signal(int $courierId): string
    {
        return "courier:hb:{$courierId}";
    }

    private static function over(int $shiftId): string
    {
        return "courier:over:{$shiftId}";
    }

    private static function batches(int $now): string
    {
        return 'geo:batches:' . intdiv($now, 60);
    }

    private static function signalTtl(): int
    {
        return 3600 * (int) config('courier.gps.signal_ttl_hours');
    }

    /** As PHP would write it whatever the locale and `precision` */
    private static function exact(float $value): string
    {
        return json_encode(round($value, 6), JSON_THROW_ON_ERROR);
    }
}
