<?php

namespace App\Domain\Courier\Shifts;

use App\Domain\Courier\Models\CourierShift;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * Phase 7 (docs/PHASE7_PLAN.md 5.1): the permission key of an open shift, `courier:shift:{id}` in the shared Redis:
 * `{courier_id, device_id, store_id}` for 24 hours. Written by the shift's start, a takeover and GET /courier/me; dropped by
 * every end of the shift, a block, a revoked device and the flag switched off. K3's location route takes points only while
 * it is there and names the token's device: whoever lost it sends nothing more.
 *
 * K3-S5: in the queue's database (the cache store `courier_keys`), not in the cache's, which `cache:clear` and
 * `optimize:clear` empty: every tracked phone would be told 401 and stop. A key the version before wrote is where it left
 * it, in the default store: read there as well, dropped there as well, and written anew by the next GET /courier/me or the
 * next look at the silent phones (SilentCouriers). Remove the second place one release later. Without Redis (tests) both are the default store.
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
        return $this->kept($shiftId) ?? ($this->movedFrom() !== null ? self::read($this->movedFrom()->get(self::name($shiftId))) : null);
    }

    /**
     * get() without the place of the version before: what is asked before a key is written again.
     *
     * @return array{courier_id: int, device_id: int, store_id: int}|null
     */
    public function kept(int $shiftId): ?array
    {
        return self::read($this->store()->get(self::name($shiftId)));
    }

    /**
     * Of these shifts, those that have a key, in either place.
     *
     * @param  list<int>  $shiftIds
     * @return list<int>
     */
    public function left(array $shiftIds): array
    {
        $names = array_map(self::name(...), $shiftIds);
        $found = array_filter($this->store()->many($names), fn (mixed $value) => $value !== null)
            + array_filter($this->movedFrom()?->many($names) ?? [], fn (mixed $value) => $value !== null);

        return array_values(array_filter($shiftIds, fn (int $id) => isset($found[self::name($id)])));
    }

    public function forget(int $shiftId): void
    {
        rescue(fn () => $this->store()->forget(self::name($shiftId)));
        rescue(fn () => $this->movedFrom()?->forget(self::name($shiftId)));
    }

    /**
     * @return array{courier_id: int, device_id: int, store_id: int}|null
     */
    private static function read(mixed $value): ?array
    {
        return is_array($value) && isset($value['courier_id'], $value['device_id'], $value['store_id'])
            ? ['courier_id' => (int) $value['courier_id'], 'device_id' => (int) $value['device_id'], 'store_id' => (int) $value['store_id']]
            : null;
    }

    private function store(): Repository
    {
        return self::onRedis() ? Cache::store('courier_keys') : Cache::store();
    }

    private function movedFrom(): ?Repository
    {
        return self::onRedis() ? Cache::store() : null;
    }

    private static function onRedis(): bool
    {
        return config('cache.stores.' . config('cache.default') . '.driver') === 'redis';
    }
}
