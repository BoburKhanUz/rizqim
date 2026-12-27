<?php

namespace App\Domain\Courier\Shifts;

use App\Domain\Courier\Http\CourierRefusal;
use App\Models\Device;
use App\Models\User;

/**
 * Phase 7 (docs/PHASE7_PLAN.md 7.2 "Qurilma"): the phone a courier's request comes from is the device of its token. A
 * shift and a sync name it in the body as well: a body that names another one is a token moved to another phone.
 */
final class CourierDevice
{
    /** The id of the token's device; null for a token that has none (the Mini App, a browser). */
    public static function idOf(User $user): ?int
    {
        $id = data_get($user->currentAccessToken(), 'device_id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * @throws CourierRefusal 403 `device_invalid`
     */
    public static function of(User $user, string $uuid): Device
    {
        $id = self::idOf($user);
        $device = $id !== null ? Device::query()->whereKey($id)->where('user_id', $user->id)->first() : null;
        if ($device === null || $device->isRevoked() || strcasecmp((string) $device->uuid, $uuid) !== 0) {
            throw CourierRefusal::deviceInvalid();
        }

        return $device;
    }
}
