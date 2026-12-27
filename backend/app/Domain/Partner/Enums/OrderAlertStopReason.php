<?php

namespace App\Domain\Partner\Enums;

/**
 * Phase 8 (6.3): `reason` of the `stop` push: why the phones go quiet.
 */
enum OrderAlertStopReason: string
{
    case ACCEPTED = 'accepted';
    case REJECTED = 'rejected';
    case SEEN = 'seen';
    /** The alert went to `void` */
    case CANCELED = 'canceled';
    /** Nobody answered in time */
    case EXPIRED = 'expired';

    /**
     * The reason for an alert that left `ringing`; null while it rings.
     */
    public static function of(OrderAlertState $state, ?OrderAlertAckReason $ack): ?self
    {
        return match ($state) {
            OrderAlertState::RINGING => null,
            OrderAlertState::ACKED => $ack !== null ? self::from($ack->value) : null,
            OrderAlertState::VOID => self::CANCELED,
            OrderAlertState::EXPIRED => self::EXPIRED,
        };
    }
}
