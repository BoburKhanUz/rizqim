<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7, K2 (docs/PHASE7_K2_PLAN.md 2.1): where the cash of a delivered order stands (`deliveries.cash_booking`). Null:
 * nothing is to be booked. Written by the CourierCashBook only.
 */
enum CashBooking: string
{
    /** To be booked: the booking failed inside the move, RetryCourierCashBookings tries again */
    case DUE = 'due';
    /** In the courier's account; `cash_booked_at` says when */
    case BOOKED = 'booked';
    /** Nobody saw the hand-over (the app was off): never booked by itself, a person decides (`cash_unsettled`) */
    case REVIEW = 'review';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
