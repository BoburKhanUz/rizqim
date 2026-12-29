<?php

namespace App\Domain\Partner\Alerts;

use App\Domain\Partner\Alerts\Jobs\AlertJob;
use App\Support\RedisAway\ParkingConnector;
use App\Support\RedisAway\RedisAwayServiceProvider;
use Illuminate\Redis\RedisManager;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.3): the alarm's way to the queue. The alarm is spoken to in the request that places or
 * accepts an order, so its jobs are pushed over a connection of their own: the same server, the same lists and the same
 * workers, but a second to connect, two for an answer and no second try. A job Redis does not take waits in the database
 * like any other (App\Support\RedisAway\ParkingQueue). Any other queue driver is left as it is.
 */
final class AlertQueue
{
    public const CONNECTION = 'order-alerts';

    private const LIMITS = ['timeout' => 1.0, 'read_timeout' => 2.0, 'read_write_timeout' => 2.0, 'max_retries' => 0];

    public static function bound(AlertJob $job): AlertJob
    {
        $queue = config('queue.connections.' . config('queue.default'));
        if (!is_array($queue) || ($queue['driver'] ?? null) !== 'redis') {
            return $job;
        }
        $name = (string) ($queue['connection'] ?? 'default');
        $server = config("database.redis.{$name}");
        if (!is_array($server)) {
            return $job; // a cluster: its own settings
        }
        if (config('queue.connections.' . self::CONNECTION) === null) {
            $redis = ['options' => (array) config('database.redis.options', []), $name => self::LIMITS + $server];
            app('queue')->addConnector(self::CONNECTION, fn () => new ParkingConnector(RedisAwayServiceProvider::guard(new RedisManager(app(), (string) config('database.redis.client', 'phpredis'), $redis))));
            config(['queue.connections.' . self::CONNECTION => ['driver' => self::CONNECTION, 'connection' => $name] + $queue]);
        }

        return $job->onConnection(self::CONNECTION);
    }
}
