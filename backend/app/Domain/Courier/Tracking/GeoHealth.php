<?php

namespace App\Domain\Courier\Tracking;

/**
 * Phase 7, K3-S5: what whoever runs the server looks at (Monitoring, `courier:geo-status`; docs/OPERATIONS.md 49.6). Sums
 * alone: no courier, no store, no place.
 */
class GeoHealth
{
    public function __construct(private readonly GeoStore $geo) {}

    /**
     * `off`: no courier is tracked on this server. `fail`: `redis-geo` does not answer: nobody sees a courier, everything
     * else works.
     *
     * @return array{status: 'ok'|'fail'|'off', batches_per_minute: float|null, upload_seconds: int|null, pressure: bool|null, memory: array{used_bytes: int, max_bytes: int|null, percent: float|null}|null, evicted_keys: int|null}
     */
    public function snapshot(): array
    {
        $nothing = ['batches_per_minute' => null, 'upload_seconds' => null, 'pressure' => null, 'memory' => null, 'evicted_keys' => null];
        if (!Gps::serverEnabled()) {
            return ['status' => 'off'] + $nothing;
        }
        try {
            $vitals = $this->geo->vitals((int) now()->getTimestamp());
            $state = $this->geo->read([]);
        } catch (GeoDown) {
            return ['status' => 'fail'] + $nothing;
        }
        [$used, $max] = [$vitals['memory_used_bytes'], $vitals['memory_max_bytes']];

        return [
            'status' => 'ok',
            'batches_per_minute' => $vitals['batches_per_minute'],
            'upload_seconds' => $state->uploadSeconds(),
            'pressure' => $state->pressure !== null,
            'memory' => $used !== null ? ['used_bytes' => $used, 'max_bytes' => $max, 'percent' => $max !== null ? round(100 * $used / $max, 1) : null] : null,
            'evicted_keys' => $vitals['evicted_keys'],
        ];
    }
}
