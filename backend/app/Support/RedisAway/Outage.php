<?php

namespace App\Support\RedisAway;

use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Log;
use RedisException;
use Throwable;

/**
 * Whether the shared Redis is away, as this container knows it (docs/OPERATIONS.md, section 53). The first command that
 * cannot reach it leaves a mark, a file every PHP process of the container sees; while the mark is there nobody asks
 * Redis (a request would wait for it) and everything takes its other road: StandInStore, StandInLock, StandInLimiter,
 * ParkingQueue. The mark stays until Recovery has reached Redis again and paid back what is owed to it, so a value
 * that was to be forgotten meanwhile is never read.
 *
 * GONE: it does not answer. FULL: it answers but takes no writes (`maxmemory`, a failed save, a read-only replica);
 * its connections stay open then, so workers and FLUSHDB can still free it.
 */
final class Outage
{
    public const GONE = 'gone';

    public const FULL = 'full';

    /** For this long after Redis came back, a lock taken in the database meanwhile is still honoured */
    private const RECENT_SECONDS = 3600;

    /** @var array<string, self> */
    private static array $known = [];

    private ?string $state = null;

    private bool $recent = false;

    private float $lookedAt = -1.0;

    /** The mark could not be written: this process remembers alone */
    private bool $unwritten = false;

    private function __construct(private readonly string $server) {}

    public static function of(string $connection): self
    {
        return self::at((new ConfigurationUrlParser)->parseConfiguration((array) config("database.redis.{$connection}")));
    }

    /** @param array<string, mixed> $server a connection's settings */
    public static function at(array $server): self
    {
        $name = ($server['host'] ?? '') . ':' . ($server['port'] ?? '');

        return self::$known[$name] ??= new self($name);
    }

    /** GONE, FULL or null: Redis serves */
    public function state(): ?string
    {
        $this->look();

        return $this->state;
    }

    public function recent(): bool
    {
        $this->look();

        return $this->recent;
    }

    /** @throws RedisAway */
    public function ensureReachable(): void
    {
        if ($this->state() === self::GONE) {
            throw new RedisAway('Redis is away');
        }
    }

    /**
     * What an error of Redis says about the whole server; null: only about its own command (a wrong type, a script).
     */
    public static function kindOf(Throwable $e): ?string
    {
        $message = $e->getMessage();
        if (preg_match('/\b(OOM command not allowed|MISCONF|READONLY|NOREPLICAS)\b/', $message) === 1) {
            return self::FULL;
        }

        return preg_match('/^(ERR|WRONGTYPE|NOSCRIPT|EXECABORT|CROSSSLOT|BUSYGROUP|UNKILLABLE)\b/', $message) === 1 ? null : self::GONE;
    }

    public function trip(string $kind, Throwable $why): RedisException
    {
        $known = $this->state();
        if ($known !== $kind) {
            $this->unwritten = @file_put_contents($this->file('away'), $kind . ' ' . time(), LOCK_EX) === false;
            $this->state = $kind;
            $this->lookedAt = self::clock();
            if ($known === null) {
                @touch($this->file('said'));
                Log::error('Redis is away: the cache, the limits, the locks and the queue go through the database', [
                    'state' => $kind, 'error' => $why->getMessage(),
                ]);
            }
        }

        return $kind === self::GONE ? new RedisAway('Redis is away: ' . $why->getMessage(), 0, $why)
            : ($why instanceof RedisException ? $why : new RedisException($why->getMessage(), 0, $why));
    }

    /** Whether it is time to ask Redis again; the caller that gets true is the one that asks */
    public function claimProbe(bool $now = false): bool
    {
        if ($this->state() === null) {
            return false;
        }
        $file = $this->file('away');
        clearstatcache(true, $file);
        if (!$now && time() - (int) @filemtime($file) < max(1, (int) config('database.redis_away.retry_seconds', 5))) {
            return false;
        }
        @touch($file);

        return true;
    }

    /** Redis serves again and owes nothing */
    public function over(): void
    {
        $since = (int) substr((string) @file_get_contents($this->file('away')), 5);
        @touch($this->file('back'));
        @unlink($this->file('away'));
        $this->unwritten = false;
        $this->lookedAt = -1.0;
        Log::warning('Redis is back', ['away_seconds' => $since > 0 ? max(0, time() - $since) : null, 'requests_without_a_limit' => $this->takeLetThrough()]);
    }

    /** A request that passed without its limit: counted, and said in the log once a minute at most */
    public function letThrough(): void
    {
        @file_put_contents($this->file('open'), '.', FILE_APPEND);
        $said = $this->file('said');
        clearstatcache(true, $said);
        if (time() - (int) @filemtime($said) >= 60) {
            @touch($said);
            Log::warning('Redis is still away: requests pass without their limit', ['requests' => $this->takeLetThrough()]);
        }
    }

    private function takeLetThrough(): int
    {
        $file = $this->file('open');
        clearstatcache(true, $file);
        $count = (int) @filesize($file);
        @unlink($file);

        return $count;
    }

    private function look(): void
    {
        if ($this->unwritten || self::clock() - $this->lookedAt < 0.1) {
            return;
        }
        $this->lookedAt = self::clock();
        [$away, $back] = [$this->file('away'), $this->file('back')];
        clearstatcache(true, $away);
        $said = is_file($away) ? (string) @file_get_contents($away) : '';
        $this->state = $said === '' ? null : (str_starts_with($said, self::FULL) ? self::FULL : self::GONE);
        clearstatcache(true, $back);
        $this->recent = is_file($back) && time() - (int) @filemtime($back) < self::RECENT_SECONDS;
    }

    private function file(string $kind): string
    {
        return storage_path('framework/redis-' . substr(sha1($this->server), 0, 12) . '.' . $kind);
    }

    private static function clock(): float
    {
        return hrtime(true) / 1e9;
    }
}
