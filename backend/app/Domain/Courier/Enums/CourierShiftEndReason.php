<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7 (5.1): why a courier's shift ended (courier_shifts.end_reason).
 */
enum CourierShiftEndReason: string
{
    /** The courier ended it */
    case MANUAL = 'manual';
    /** Staff ended it (POST /dispatch/couriers/{id}/shift/end) */
    case FORCED = 'forced';
    /** No signal for 30 minutes (stores with tracking only; K3) */
    case STALE = 'stale';
    /** 16 hours */
    case MAX = 'max';
    /** Blocked, device revoked or the flag switched off */
    case SIGNED_OUT = 'signed_out';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
