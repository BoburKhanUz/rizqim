<?php

namespace App\Domain\Courier\Shifts;

use App\Domain\Courier\Models\CourierShift;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * Phase 7 (docs/PHASE7_PLAN.md 5.1): the permission key of an open shift, `courier:shift:{id}` in the shared Redis (the
 * default cache store): `{courier_id, device_id, store_id}` for 24 hours. Written by the shift's start, a takeover and
 * GET /courier/me; dropped by every end of the shift, a block, a revoked device and the flag switched off. K3's
 * location route takes points only while it is there and names the token's device: whoever lost it sends nothing more.
 *
 * A Redis that does not answer never fails a shift: the failure is reported, and the next GET /courier/me writes the key.
 */
class ShiftKey
{
    public static function name(int $shiftId): string
    {
        return "courier:shift:{$shiftId}";
    }

    public function put(CourierShift $shift): void
    {
        rescue(fn () => $this->store()->put(self::name((int) $shift->id), [
            'courier_id' => (int) $shift->courier_id,
            'device_id' => (int) $shift->device_id,
            'store_id' => (int) $shift->store_id,
        ], now()->addHours((int) config('courier.shift.key_ttl_hours'))));
    }

    /**
     * @return array{courier_id: int, device_id: int, store_id: int}|null
     */
    public function get(int $shiftId): ?array
    {
        $value = $this->store()->get(self::name($shiftId));

        return is_array($value) && isset($value['courier_id'], $value['device_id'], $value['store_id'])
            ? ['courier_id' => (int) $value['courier_id'], 'device_id' => (int) $value['device_id'], 'store_id' => (int) $value['store_id']]
            : null;
    }

    public function forget(int $shiftId): void
    {
        rescue(fn () => $this->store()->forget(self::name($shiftId)));
    }

    private function store(): Repository
    {
        return Cache::store();
    }
}
