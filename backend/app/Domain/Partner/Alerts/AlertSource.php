<?php

namespace App\Domain\Partner\Alerts;

use App\Domain\Partner\Enums\OrderAlertAckVia;
use App\Enums\DeviceType;
use App\Http\Middleware\RejectStaffSession;
use App\Models\Device;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\TransientToken;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.3, F11): `ack_via`: from where a person answered, read from the request itself, while
 * it still runs (the closing listener is synchronous for this). For measuring only; nothing is decided by it.
 */
final class AlertSource
{
    public static function of(?Request $request): OrderAlertAckVia
    {
        $uri = $request?->route()?->uri();
        // A queue worker or the console: no request answered anything
        if ($request === null || $uri === null) {
            return OrderAlertAckVia::UNKNOWN;
        }
        if (str_contains($uri, 'telegram/webhook')) {
            return OrderAlertAckVia::TELEGRAM;
        }
        $user = $request->user();
        if ($user instanceof Device || str_starts_with($uri, 'api/v1/pos/')) {
            return OrderAlertAckVia::POS;
        }
        /** @var mixed $token a TransientToken for a session sign-in (the panel) */
        $token = $user instanceof User ? $user->currentAccessToken() : null;
        if ($token instanceof TransientToken) {
            return OrderAlertAckVia::WEB; // a cookie session: the panel
        }
        if (!$token instanceof PersonalAccessToken) {
            return OrderAlertAckVia::UNKNOWN;
        }
        if (RejectStaffSession::isStaffSession($token)) {
            return OrderAlertAckVia::POS;
        }
        $deviceId = $token->getAttribute('device_id');
        if ($deviceId === null) {
            return OrderAlertAckVia::MINIAPP; // staff sign in without a device in the Mini App only
        }

        return match (Device::whereKey((int) $deviceId)->first(['id', 'type'])?->type) {
            DeviceType::PARTNER_MOBILE => OrderAlertAckVia::PARTNER_APP,
            DeviceType::WEB => OrderAlertAckVia::WEB,
            DeviceType::POS, DeviceType::KDS, DeviceType::DISPLAY => OrderAlertAckVia::POS,
            default => OrderAlertAckVia::UNKNOWN,
        };
    }
}
