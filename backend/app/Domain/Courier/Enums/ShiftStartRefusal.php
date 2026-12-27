<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (7.2): why POST /courier/shift/start does not start a shift (`data.reason`), with the HTTP status of each.
 * A blocked account is not one of them: its token is refused by the guard (401) on every route.
 * One fixture per case: packages/api-spec/fixtures/courier/courier.shift_start.{status}.{reason}.json.
 */
enum ShiftStartRefusal: string
{
    /** A shift is open on another device (`data.takeover: true`): sent again with `takeover: true` it moves here. */
    case SHIFT_ON_OTHER_DEVICE = 'shift_on_other_device';

    /**
     * The store offers deliveries (offer_mode = offer) and the app said `notifications_enabled: false`. A request
     * without the field is "unknown" and is not refused.
     */
    case NOTIFICATIONS_REQUIRED = 'notifications_required';

    /** The store requires tracking and the app cannot track. Frozen in K1-S0, answered from K3 on. */
    case TRACKING_REQUIRED = 'tracking_required';

    /** The app is below the minimum version: no NEW shift (a delivery under way is never stopped by it). */
    case APP_OUTDATED = 'app_outdated';

    public function status(): int
    {
        return match ($this) {
            self::SHIFT_ON_OTHER_DEVICE => 409,
            self::NOTIFICATIONS_REQUIRED, self::TRACKING_REQUIRED => 422,
            self::APP_OUTDATED => 426,
        };
    }
}
