<?php

namespace App\Domain\Courier\Shifts;

use App\Domain\Courier\Notify\RevokedPhones;
use App\Enums\DeviceType;
use App\Features\Features;
use App\Models\Device;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7 (K1): what the courier app adds wherever a person's sessions end (TokenService, UserBlocking, DeviceService): no
 * shift stays open on a phone that was signed out (CourierShifts::signOut). Somebody who works in no store costs no query;
 * the staff of a store without the app cost one read of its flag and one of their open shift.
 *
 * The shift ends after the commit: that locks orders, and an order's move reads the user's row.
 */
class CourierSignOut
{
    public function __construct(private readonly RevokedPhones $phones) {}

    /**
     * Every session of the person ends. Call it before the push tokens of their devices are cleared. $storeId: the store
     * they have just been taken out of (User::retireFromStore), when the row no longer says it.
     */
    public function account(User $user, ?int $storeId = null): void
    {
        $storeId ??= $user->store_id !== null ? (int) $user->store_id : null;
        if ($storeId === null) {
            return;
        }
        $userId = (int) $user->id;
        if (Features::enabledInRequest(Features::COURIER_APP, $storeId)) {
            $this->phones->keep($userId);
        }
        DB::afterCommit(fn () => rescue(fn () => app(CourierShifts::class)->signOutCourier($userId)));
    }

    /** The device is revoked: the shift that is open on it. Call it before its push token is cleared. */
    public function device(Device $device): void
    {
        if ($device->type !== DeviceType::COURIER) {
            return;
        }
        if ($device->user_id !== null && $device->store_id !== null && Features::enabledInRequest(Features::COURIER_APP, (int) $device->store_id)) {
            $this->phones->keep((int) $device->user_id, (int) $device->id);
        }
        $deviceId = (int) $device->id;
        DB::afterCommit(fn () => rescue(fn () => app(CourierShifts::class)->signOutDevice($deviceId)));
    }

    /**
     * The courier signed out on the phone by themselves. The app ends the shift before that (5.1), so with the flag on
     * nothing is done here; a shift left over from the app in a store that has switched it off ends.
     */
    public function plain(Device $device): void
    {
        if ($device->type === DeviceType::COURIER && $device->store_id !== null && !Features::enabledInRequest(Features::COURIER_APP, (int) $device->store_id)) {
            $deviceId = (int) $device->id;
            DB::afterCommit(fn () => rescue(fn () => app(CourierShifts::class)->signOutDevice($deviceId)));
        }
    }
}
