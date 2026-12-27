<?php

namespace App\Domain\Partner\Enums;

/**
 * Phase 8 (4.3): order_alerts.state. `ringing` goes to one of the other three once and never comes back.
 */
enum OrderAlertState: string
{
    case RINGING = 'ringing';
    /** A person answered */
    case ACKED = 'acked';
    /** Nothing to answer any more: the customer cancelled, the payment ran out, the centre stepped in */
    case VOID = 'void';
    /** Nobody answered in time. A late answer is still written (acked_at), the state stays */
    case EXPIRED = 'expired';

    public function isOpen(): bool
    {
        return $this === self::RINGING;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
