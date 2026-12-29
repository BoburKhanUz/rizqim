<?php

namespace App\Support\RedisAway;

use Illuminate\Redis\Connectors\PhpRedisConnector;
use Illuminate\Support\Arr;
use Throwable;

/**
 * The phpredis connector of the application. A connection with `guard` in config/database.php waits for Redis no longer
 * than `database.redis_away` says and, while Redis is away, not at all (Outage). Any other connection is as before.
 */
final class GuardedConnector extends PhpRedisConnector
{
    /**
     * Commands and workers: cache:clear on a big database takes its time, and a worker that waits for a job (block_for)
     * must wait longer than Redis does.
     *
     * @param  array<string, mixed>  $limits
     */
    private static function patience(array $limits): float
    {
        $blocks = array_map(fn (mixed $queue) => (int) ($queue['block_for'] ?? 0), array_filter((array) config('queue.connections'), fn (mixed $queue) => ($queue['driver'] ?? null) === 'redis'));

        return (float) ($limits['command_read_timeout'] ?? 5.0) + max(0, ...array_values($blocks));
    }

    public function connect(array $config, array $options)
    {
        if (!Arr::pull($config, 'guard', false)) {
            return parent::connect($config, $options);
        }

        $outage = Outage::at($config);
        $limits = (array) config('database.redis_away');
        $config += ['timeout' => (float) ($limits['connect_timeout'] ?? 0.5)];
        $config += ['read_timeout' => app()->runningInConsole() && !($limits['read_timeout_in_console'] ?? false)
            ? self::patience($limits)
            : (float) ($limits['read_timeout'] ?? 1.0)];
        $formatted = Arr::pull($config, 'options', []);
        if (isset($config['prefix'])) {
            $formatted['prefix'] = $config['prefix'];
        }

        $connector = function () use ($config, $options, $formatted, $outage) {
            $outage->ensureReachable();
            try {
                return $this->createClient(array_merge($config, $options, $formatted));
            } catch (Throwable $e) { // a host name that does not resolve is a PHP warning (ErrorException), not a RedisException
                throw $outage->trip(Outage::GONE, $e);
            }
        };

        return new GuardedConnection($connector(), $connector, $config, $outage);
    }
}
