<?php

namespace App\Domain\CustomerApp\Identity;

use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Auth\TokenService;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Phase 9, C0-S1: "an app session" is an access token bound to a device of type customer_mobile
 * (personal_access_tokens.device_id). The Mini App's token has no device.
 */
class AppSessions
{
    /**
     * The customer app install the request's token belongs to, or null (the Mini App, a web session, a test actor).
     */
    public static function device(Request $request): ?Device
    {
        $token = $request->user()?->currentAccessToken();
        $deviceId = $token instanceof PersonalAccessToken ? $token->getAttribute('device_id') : null;
        if ($deviceId === null) {
            return null;
        }

        $device = Device::find($deviceId);

        return $device && $device->type === DeviceType::CUSTOMER_MOBILE && !$device->isRevoked() ? $device : null;
    }

    /**
     * Ends the account's app sessions on every install but $keep: refresh tokens, their access tokens, push tokens.
     */
    public static function closeOthers(User $user, Device $keep): void
    {
        TokenService::revokeRefreshTokens(RefreshToken::where('user_id', $user->id)->where('device_id', '!=', $keep->id));
        $user->tokens()->where('name', TokenService::ACCESS_TOKEN_NAME)
            ->where(fn ($query) => $query->whereNull('device_id')->orWhere('device_id', '!=', $keep->id))->delete();
        // Phase 7 (K1): the courier app was one of them ($keep is a customer app: no shift is open on it)
        app(\App\Domain\Courier\Shifts\CourierSignOut::class)->account($user, ownDoing: true);
        Device::where('user_id', $user->id)->whereKeyNot($keep->id)->whereNotNull('push_token')->update(['push_token' => null]);
    }
}
