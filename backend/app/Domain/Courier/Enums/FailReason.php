<?php

namespace App\Domain\Courier\Enums;

use App\Enums\CancelReason;

/**
 * Phase 7 (5.2 move 8): why a delivery failed at the door (`settings.fail_reasons` of GET /courier/me, the `failed`
 * op's payload, deliveries.fail_reason). The app holds the texts (uz/ru/en).
 */
enum FailReason: string
{
    /** Nobody there, or the phone is not answered: after fail_wait_s at the door */
    case ABSENT = 'absent';
    /** The customer refused the order */
    case REFUSED = 'refused';
    /** The address is wrong or cannot be found: also straight from picked_up, without the wait */
    case WRONG_ADDRESS = 'wrong_address';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** `wrong_address` needs neither an `arrived` nor the wait of fail_wait_s. */
    public function needsWait(): bool
    {
        return $this !== self::WRONG_ADDRESS;
    }

    /** The order's cancel reason when the staff cancel it (POST /dispatch/deliveries/{uuid}/resolve-failure, cancel). */
    public function cancelReason(): CancelReason
    {
        return match ($this) {
            self::ABSENT => CancelReason::DELIVERY_FAILED_ABSENT,
            self::REFUSED => CancelReason::DELIVERY_FAILED_REFUSED,
            self::WRONG_ADDRESS => CancelReason::DELIVERY_FAILED_ADDRESS,
        };
    }
}
