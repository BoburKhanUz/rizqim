<?php

namespace App\Domain\Partner\Enums;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.3): order_alerts.kind, what the alert asks for.
 */
enum OrderAlertKind: string
{
    /** The order waits for "accept" or "reject" (cash, keshbek): only that decision answers it, never POST .../ack */
    case ACCEPT = 'accept';
    /** Paid online and accepted by the system: somebody must see it ("Ko'rdim") */
    case SEEN = 'seen';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
