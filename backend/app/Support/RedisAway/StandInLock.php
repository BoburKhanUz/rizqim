<?php

namespace App\Support\RedisAway;

use Closure;
use Illuminate\Cache\Lock;
use Illuminate\Cache\RedisLock;
use Illuminate\Database\Query\Builder;
use RedisException;

/**
 * A Redis lock that is taken in the database (`cache_locks`) while Redis is away. For an hour after Redis came back the
 * database is looked at too, so a lock taken there still holds. A lock taken in Redis just before it went away is not
 * seen by the others: what must happen once is held by the database's own unique keys and row locks, as before.
 */
final class StandInLock extends Lock
{
    private bool $inDatabase = false;

    private bool $inRedis = false;

    private bool $asked = false;

    /** @param Closure(string): RedisLock $redis the same lock in Redis, for an owner */
    public function __construct(
        private readonly Outage $outage,
        private readonly string $connection,
        string $name,
        int $seconds,
        ?string $owner,
        private readonly Closure $redis,
    ) {
        parent::__construct($name, $seconds, $owner);
    }

    public function acquire()
    {
        $taken = $this->ask(fn (RedisLock $lock) => (bool) $lock->get());
        if ($taken === null) {
            if ($this->asked) {
                $this->oweRelease();
            }

            return $this->inDatabase = $this->take();
        }
        if ($taken && $this->outage->recent() && $this->row()->where('owner', '!=', $this->owner)->where('expiration', '>', $this->currentTime())->exists()) {
            if ($this->ask(fn (RedisLock $lock) => $lock->release()) === null) {
                $this->oweRelease();
            }

            return false;
        }

        return $this->inRedis = $taken;
    }

    /** Redis is asked first: a lock it knows costs no query. The process may be one that never saw the outage */
    public function release()
    {
        if ($this->inDatabase) {
            $this->inDatabase = false;

            return $this->row()->where('owner', $this->owner)->delete() > 0;
        }
        $there = $this->ask(fn (RedisLock $lock) => (bool) $lock->release());
        if ($there === true) {
            return true;
        }
        $here = $this->row()->where('owner', $this->owner)->delete() > 0;
        if ($there === null && !$here) {
            $this->oweRelease();
        }

        return $here || ($there ?? $this->inRedis);
    }

    /** The end of a unique job or a scheduled command: one deletion by primary key each time, whatever Redis says */
    public function forceRelease()
    {
        $there = $this->ask(function (RedisLock $lock) {
            $lock->forceRelease();

            return true;
        });
        if ($there === null) {
            StandIn::owe($this->connection, [$this->name]);
        }
        rescue(fn () => $this->row()->delete());
    }

    public function refresh($seconds = null)
    {
        $seconds ??= $this->seconds;

        return (!$this->inDatabase && $this->ask(fn (RedisLock $lock) => (bool) $lock->refresh($seconds)) === true)
            || $this->row()->where('owner', $this->owner)->where('expiration', '>', $this->currentTime())->update(['expiration' => $this->until((int) $seconds)]) > 0;
    }

    public function isOwnedBy($owner)
    {
        return (!$this->inDatabase && $this->ask(fn (RedisLock $lock) => $lock->isOwnedBy($owner)) === true)
            || $this->getCurrentOwner() === $owner;
    }

    /** As the database knows it; Redis is asked by isOwnedBy() */
    protected function getCurrentOwner()
    {
        return $this->row()->where('expiration', '>', $this->currentTime())->value('owner');
    }

    /**
     * What Redis answers about the lock; null: Redis is away.
     *
     * @template T
     *
     * @param  Closure(RedisLock): T  $question
     * @return T|null
     */
    private function ask(Closure $question): mixed
    {
        $this->asked = $this->outage->state() === null;
        if (!$this->asked) {
            return null;
        }
        try {
            return $question(($this->redis)($this->owner));
        } catch (RedisException $e) {
            if (!$e instanceof RedisAway && Outage::kindOf($e) === null) {
                throw $e;
            }

            return null;
        }
    }

    /** The owner's own key is to be deleted in Redis: it may be there although Redis did not live to say so */
    private function oweRelease(): void
    {
        StandIn::owe($this->connection, [$this->name], $this->owner);
    }

    private function take(): bool
    {
        $row = ['owner' => $this->owner, 'expiration' => $this->until($this->seconds)];
        $table = StandIn::connection()->table(StandIn::lockTable());

        // Not an insert that may fail: a refused statement would end the transaction of whoever asks
        return $table->insertOrIgnore(['key' => $this->rowKey()] + $row) > 0
            || $this->row()->where(fn (Builder $query) => $query->where('owner', $this->owner)->orWhere('expiration', '<=', $this->currentTime()))->update($row) > 0;
    }

    private function row(): Builder
    {
        return StandIn::connection()->table(StandIn::lockTable())->where('key', $this->rowKey());
    }

    private function rowKey(): string
    {
        return StandIn::VALUES . $this->name;
    }

    private function until(int $seconds): int
    {
        return $this->currentTime() + ($seconds > 0 ? $seconds : 86400);
    }
}
