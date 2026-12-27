<?php

namespace App\Domain\Partner\Enums;

/**
 * Phase 8 (4.3): order_alerts.ack_reason, what the answer was.
 */
enum OrderAlertAckReason: string
{
    /** kind `accept` only */
    case ACCEPTED = 'accepted';
    case REJECTED = 'rejected';
    /** kind `seen` only: "Ko'rdim", or a person moved the order on */
    case SEEN = 'seen';

    /**
     * Whether an alert of $kind can be answered so (the table's CHECK holds the same).
     */
    public function fits(OrderAlertKind $kind): bool
    {
        return match ($this) {
            self::ACCEPTED => $kind === OrderAlertKind::ACCEPT,
            self::REJECTED => true,
            self::SEEN => $kind === OrderAlertKind::SEEN,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
