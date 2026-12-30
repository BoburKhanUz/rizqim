<?php

namespace App\Domain\Courier\Shifts;

use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Notify\RevokedPhones;
use App\Domain\Fleet\Fleet;
use App\Domain\Fleet\FleetShifts;
use App\Enums\DeviceType;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Device;
use App\Models\User;
use App\Services\Auth\EndedSessionPush;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7 (K1): what the courier app adds wherever a person's sessions end (TokenService, UserBlocking, DeviceService): no
 * shift stays open on a phone that was signed out (CourierShifts::signOut). Somebody who works in no store costs no query;
 * the staff of a store, with the app or without, one indexed read: whether they have an open shift (a shift started in the
 * same moment is found by ShiftSweep: its phone has no session).
 *
 * The shift ends after the commit: that locks orders, and an order's move reads the user's row.
 */
class CourierSignOut
{
    public function __construct(private readonly RevokedPhones $phones) {}

    /**
     * Every session of the person ends. Call it before the push tokens of their devices are cleared. $storeId: the store
     * they have just been taken out of (User::retireFromStore), when the row no longer says it. $ownDoing: not an act of the
     * staff against the courier (signed out everywhere by the person themself, or another login phone): what they have accepted
     * stays theirs (CourierShifts::signOut).
     */
    public function account(User $user, ?int $storeId = null, bool $ownDoing = false): void
    {
        $storeId ??= $user->store_id !== null ? (int) $user->store_id : null;
        $userId = (int) $user->id;
        if ($user->role === UserRole::FLEET_COURIER) {
            // Of no store: their shift and orders are FleetShifts'
            DB::afterCommit(fn () => rescue(fn () => app(FleetShifts::class)->signOut($userId)));

            return;
        }
        if ($storeId === null || !CourierShift::query()->where('courier_id', $userId)->open()->exists()) {
            return;
        }
        if (Features::enabledInRequest(Features::COURIER_APP, $storeId)) {
            $this->phones->keep($userId);
        }
        DB::afterCommit(fn () => rescue(fn () => app(CourierShifts::class)->signOutCourier($userId, $ownDoing)));
    }

    /** The device is revoked: the shift that is open on it. Call it before its push token is cleared. $ownDoing: account() */
    public function device(Device $device, bool $ownDoing = false): void
    {
        if ($device->type !== DeviceType::COURIER) {
            return;
        }
        if ($device->user_id !== null && $device->store_id !== null && Features::enabledInRequest(Features::COURIER_APP, (int) $device->store_id)) {
            $this->phones->keep((int) $device->user_id, (int) $device->id);
        }
        $deviceId = (int) $device->id;
        DB::afterCommit(fn () => rescue(fn () => app(CourierShifts::class)->signOutDevice($deviceId, $ownDoing)));
        $this->fleet($device);
    }

    /**
     * A session on the device ended: a sign-out on the phone, a refresh family revoked (a copy of its token was used), a
     * session that ran out. The app does not end the shift before it signs out, so it ends here, unless another session
     * lives on the phone, or waits with the orders the courier has accepted. Call it inside the transaction that ends the session.
     *
     * A phone that signed itself out has no push token any more and is told nothing; one that did not is told (as of every
     * session ended for it), and its token goes (EndedSessionPush: the caller finds nothing left to clear).
     */
    public function session(Device $device): void
    {
        if ($device->type !== DeviceType::COURIER) {
            return;
        }
        $this->fleet($device);
        DB::afterCommit(fn () => rescue(function () use ($device) {
            $deviceId = (int) $device->id;
            $shift = CourierShift::query()->where('device_id', $deviceId)->open()->signedOut()->first();
            if ($shift === null) {
                return;
            }
            if (Features::enabledInRequest(Features::COURIER_APP, $shift->store_id)) {
                $this->phones->keep($shift->courier_id, $deviceId);
            }
            EndedSessionPush::clear($device);
            app(CourierShifts::class)->signOutDevice($deviceId, keepAccepted: true);
        }));
    }

    /** The phone may be a RIZQIM courier's: the shift that is open on it. While they are switched off, only of a phone that is no store's. */
    private function fleet(Device $device): void
    {
        if ($device->user_id !== null && (Fleet::enabled() || ($device->store_id === null && $device->user?->role === UserRole::FLEET_COURIER))) {
            $userId = (int) $device->user_id;
            $deviceId = (int) $device->id;
            DB::afterCommit(fn () => rescue(fn () => app(FleetShifts::class)->signOut($userId, $deviceId)));
        }
    }
}
