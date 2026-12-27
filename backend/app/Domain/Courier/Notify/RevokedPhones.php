<?php

namespace App\Domain\Courier\Notify;

use App\Domain\Courier\Models\CourierShift;
use App\Enums\DeviceType;
use App\Models\Device;

/**
 * Phase 7, K1-S2: the push tokens of a courier's phones that are being signed out in this request. Whatever ends a
 * session (TokenService, UserBlocking, DeviceService) clears devices.push_token first; the `session_revoked` push that
 * follows would have nowhere to go. Kept in memory only, for the same request (a scoped singleton), and only for a phone
 * with an open courier shift, in a store with the courier app on (CourierSignOut).
 */
class RevokedPhones
{
    /** @var array<int, array<int, string>> user id => device id => token */
    private array $tokens = [];

    /** Call before the token is cleared. $deviceId: that phone alone. */
    public function keep(int $userId, ?int $deviceId = null): void
    {
        $phones = Device::query()->where('user_id', $userId)->where('type', DeviceType::COURIER->value)->whereNotNull('push_token')
            ->when($deviceId !== null, fn ($query) => $query->whereKey($deviceId))
            ->whereIn('id', CourierShift::query()->open()->where('courier_id', $userId)->whereNotNull('device_id')->select('device_id'))
            ->pluck('push_token', 'id');
        foreach ($phones as $id => $token) {
            $this->tokens[$userId][(int) $id] = (string) $token;
        }
    }

    /** @return list<string> */
    public function take(int $userId): array
    {
        $tokens = array_values($this->tokens[$userId] ?? []);
        unset($this->tokens[$userId]);

        return $tokens;
    }
}
