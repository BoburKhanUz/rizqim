<?php

namespace App\Support\RedisAway;

use Closure;
use Illuminate\Queue\RedisQueue;
use RedisException;

/**
 * The Redis queue of the application: a job that cannot be handed to Redis is written into the database (ParkedJobs)
 * instead of failing the request whose work is already saved, and the workers take it from there while Redis is away.
 * Nothing is lost; a job may run twice when Redis took it and did not live to say so, as with any queue.
 */
final class ParkingQueue extends RedisQueue
{
    private ?ParkedJobs $parked = null;

    public function pushRaw($payload, $queue = null, array $options = [])
    {
        return $this->hand(fn () => parent::pushRaw($payload, $queue, $options), $payload, $queue);
    }

    protected function laterRaw($delay, $payload, $queue = null)
    {
        return $this->hand(fn () => parent::laterRaw($delay, $payload, $queue), $payload, $queue, $delay);
    }

    public function bulk($jobs, $data = '', $queue = null)
    {
        if ($this->outage()->state() === null) {
            try {
                parent::bulk($jobs, $data, $queue);

                return;
            } catch (RedisException $e) {
                $this->rethrowUnlessAway($e);
            }
        }
        foreach ((array) $jobs as $job) {
            isset($job->delay) ? $this->later($job->delay, $job, $data, $queue) : $this->push($job, $data, $queue);
        }
    }

    public function pop($queue = null, $index = 0)
    {
        if ($this->outage()->state() !== null) {
            Recovery::attempt();
        }
        $away = $this->outage()->state();
        if ($away !== Outage::GONE) {
            try {
                $job = parent::pop($queue, $index);
                if ($job !== null || $away === null) {
                    return $job;
                }
            } catch (RedisException $e) {
                $this->rethrowUnlessAway($e);
            }
        }

        return $this->parked()->pop($queue);
    }

    /** Puts a parked job where it belongs; an exception leaves it parked */
    public function takeBack(string $payload, string $queue, int $availableAt): void
    {
        $wait = $availableAt - $this->currentTime();
        $wait > 0 ? parent::laterRaw($wait, $payload, $queue) : parent::pushRaw($payload, $queue);
    }

    private function hand(Closure $push, string $payload, ?string $queue, mixed $delay = 0): mixed
    {
        if ($this->outage()->state() === null) {
            try {
                return $push();
            } catch (RedisException $e) {
                $this->rethrowUnlessAway($e);
            }
        }
        $this->parked()->park($payload, $queue, $delay);

        return json_decode($payload, true)['id'] ?? null;
    }

    private function rethrowUnlessAway(RedisException $e): void
    {
        if (!$e instanceof RedisAway && Outage::kindOf($e) === null) {
            throw $e;
        }
    }

    private function outage(): Outage
    {
        return Outage::of($this->connection);
    }

    private function parked(): ParkedJobs
    {
        if ($this->parked === null) {
            $this->parked = new ParkedJobs($this->connection, $this->default, (int) ($this->retryAfter ?? 180));
            $this->parked->setContainer($this->container);
            $this->parked->setConnectionName($this->connectionName);
        }

        return $this->parked;
    }
}
