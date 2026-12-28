<?php

namespace App\Services\Auth;

use App\Models\Device;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9, C0-S2: the pushes of a device whose session ended without anybody signing out of it: a refresh that was
 * refused for good, a sign-out with a refresh token that was spent already. Called after TokenService has committed the
 * end of the session (TokenController); what TokenService revokes itself clears the push token there.
 *
 * Not the same as the courier app's SendSignedOutPush (K1), which clears nothing: that one sends the last push to the
 * addresses RevokedPhones took down before TokenService, UserBlocking or DeviceService cleared them. No path clears an
 * address twice (CourierSignOutOnceTest).
 */
final class EndedSessionPush
{
    /**
     * Clears the device's push token unless a session is still alive on it: a stale token of an earlier session on the
     * same install takes nothing from the one after it. The device row is locked as a sign-in locks it, so a session
     * that is just being opened is seen.
     */
    public static function clear(Device $device): void
    {
        if ($device->push_token === null) {
            return;
        }

        DB::transaction(function () use ($device) {
            $row = Device::whereKey($device->id)->lock('for no key update')->first();
            if ($row !== null && !TokenService::hasLiveSession($device)) {
                $row->forceFill(['push_token' => null])->save();
            }
        });
    }
}
