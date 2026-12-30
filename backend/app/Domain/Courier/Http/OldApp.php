<?php

namespace App\Domain\Courier\Http;

use App\Domain\Pos\Releases\AppVersion;
use App\Domain\Pos\Releases\PosAppReleases;
use App\Enums\DeviceApp;
use App\Models\Device;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 426 of a courier app below the registry's minimum. The version the request carries wins over the stored one, which the
 * guard refreshes at most once a minute.
 */
final class OldApp
{
    public static function refusal(Request $request, ?Device $device, User $user): ?JsonResponse
    {
        $refusal = app(PosAppReleases::class)->pairingRefusal(DeviceApp::COURIER->value, $device?->platform, $request->header(AppVersion::HEADER) ?? $device?->app_version);
        if ($refusal === null) {
            return null;
        }

        // Whose token it is: this app cannot read `me` any more, and sends the actions that wait in it only for their owner
        return response()->json([
            'success' => false,
            'message' => "Ilova eskirgan. Yangi versiyani o'rnating.",
            'data' => $refusal + ['courier' => ['id' => (int) $user->id, 'store_id' => $user->store_id !== null ? (int) $user->store_id : null]],
        ], 426);
    }
}
