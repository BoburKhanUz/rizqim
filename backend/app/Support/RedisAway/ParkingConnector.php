<?php

namespace App\Support\RedisAway;

use Illuminate\Queue\Connectors\RedisConnector;

final class ParkingConnector extends RedisConnector
{
    public function connect(array $config)
    {
        return new ParkingQueue(
            $this->redis, $config['queue'],
            $config['connection'] ?? 'default',
            $config['retry_after'] ?? 60,
            $config['block_for'] ?? null,
            $config['after_commit'] ?? null,
            $config['migration_batch_size'] ?? -1
        );
    }
}
