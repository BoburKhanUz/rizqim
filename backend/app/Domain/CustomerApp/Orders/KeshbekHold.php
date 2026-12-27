<?php

namespace App\Domain\CustomerApp\Orders;

use App\Domain\CustomerApp\Identity\KnownDevices;
use App\Models\Device;
use App\Models\User;

/**
 * Phase 9, C0-S2 (plan 3.1, H5): in the customer app keshbek pays for an order only from an install the account has
 * known for 24 hours without a break, so whoever got in with an intercepted or resold number has a day less than the
 * holder, who was told of the sign-in. The Mini App (Telegram's own sign-in, no device) is not held.
 */
final class KeshbekHold
{
    public const HOURS = 24;

    public function __construct(
        private readonly KnownDevices $devices,
    ) {}

    public function applies(User $user, Device $device): bool
    {
        // Not known at all (its sign-in was ended, or did not go through the app's): held, not let through
        $since = $this->devices->knownSince($user, $device);

        return $since === null || $since->copy()->addHours(self::HOURS)->isFuture();
    }
}
