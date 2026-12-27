<?php

namespace App\Domain\CustomerApp\Orders;

use App\Domain\CustomerApp\Identity\KnownDevices;
use App\Models\Device;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Phase 9, C0-S2 (plan 3.1, H5): in the customer app keshbek pays for an order only from an install the account has
 * known for 24 hours without a break, so whoever got in with an intercepted or resold number has a day less than the
 * holder, who was told of the sign-in. The Mini App (Telegram's own sign-in, no device) is not held, nor is an install
 * the account was opened on or whose sign-in the holder approved in Telegram: an SMS code alone gets nobody there.
 */
final class KeshbekHold
{
    public const HOURS = 24;

    public function __construct(
        private readonly KnownDevices $devices,
    ) {}

    /**
     * Until when keshbek does not pay from this install; null: it does.
     */
    public function until(User $user, Device $device): ?Carbon
    {
        $until = $this->devices->onProbationSince($user, $device)?->copy()->addHours(self::HOURS);

        return $until?->isFuture() ? $until : null;
    }
}
