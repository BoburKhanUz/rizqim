<?php

namespace App\Services\Auth;

use App\Models\Device;
use App\Models\RefreshToken;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9, C0-S2: the pushes of a device whose session ended without anybody signing out of it: a refresh that was
 * refused for good, a sign-out with a refresh token that was spent already. Called after TokenService has committed the
 * end of the session (TokenController); what TokenService revokes itself clears the push token there.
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
            $alive = RefreshToken::where('device_id', $device->id)->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now())->exists();
            if ($row !== null && !$alive) {
                $row->forceFill(['push_token' => null])->save();
            }
        });
    }
}
