<?php

namespace App\Support\RedisAway;

use Closure;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Support\Str;
use RedisException;

/** A connection that says RedisAway at once while Redis is away, and leaves the mark when it finds Redis so (Outage) */
final class GuardedConnection extends PhpRedisConnection
{
    /** The socket is from before an outage, or in the middle of something that failed */
    private bool $stale = false;

    /**
     * @param  \Redis  $client
     * @param  array<string, mixed>  $config
     */
    public function __construct($client, callable $connector, array $config, private readonly Outage $outage)
    {
        parent::__construct($client, $connector, $config);
    }

    public function client()
    {
        $this->ready();

        return parent::client();
    }

    public function command($method, array $parameters = [])
    {
        $this->ready();
        try {
            return parent::command($method, $parameters);
        } catch (RedisAway $e) {
            $this->stale = true;
            throw $e;
        } catch (RedisException $e) {
            $kind = Outage::kindOf($e);
            $this->stale = $this->client->getMode() !== \Redis::ATOMIC; // refused inside MULTI: never left there
            if ($kind === null || (Str::contains($e->getMessage(), ['went away', 'socket', 'Error while reading', 'read error on connection', 'Connection lost']) && $this->answers())) {
                throw $e;
            }
            $this->stale = $this->stale || $kind === Outage::GONE;
            throw $this->outage->trip($kind, $e);
        }
    }

    public function pipeline(?callable $callback = null)
    {
        return $this->several(fn () => parent::pipeline($callback));
    }

    public function transaction(?callable $callback = null)
    {
        return $this->several(fn () => parent::transaction($callback));
    }

    /** These do not go through command(): after a failure the answers of the rest may still be on the way */
    private function several(Closure $commands): mixed
    {
        try {
            return $commands();
        } catch (RedisException $e) {
            $this->stale = true;
            throw $e;
        }
    }

    public function disconnect()
    {
        $this->client->close();
    }

    /** After a lost socket the parent has connected anew; a server that hangs accepts that too and still says nothing */
    private function answers(): bool
    {
        try {
            return (bool) $this->client->ping();
        } catch (RedisException) {
            return false;
        }
    }

    private function ready(): void
    {
        try {
            $this->outage->ensureReachable();
        } catch (RedisAway $e) {
            $this->stale = true;
            throw $e;
        }
        if ($this->stale && $this->connector !== null) {
            $this->client = ($this->connector)();
            $this->stale = false;
        }
    }
}
