<?php

namespace App\Domain\Partner\Enums;

/**
 * Phase 8 (4.4, 5.3): order_alert_subscriptions.mode. No mode (null): the default of the role: a manager `ring`; an
 * owner `escalation` when a manager of the same scope has the partner app, else `ring`.
 */
enum OrderAlertMode: string
{
    /** From the first ring */
    case RING = 'ring';
    /** From the second step (90 s without an answer) */
    case ESCALATION = 'escalation';
    case OFF = 'off';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
