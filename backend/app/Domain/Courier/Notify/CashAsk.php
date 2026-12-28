<?php

namespace App\Domain\Courier\Notify;

use App\Domain\Courier\Enums\TelegramOrderMessageKind;
use App\Support\Money;

/**
 * Phase 7, K2-S5: what a notice about a courier's cash asks of the staff: take a sum (CASH_DUE) or give one back (CASH_OWED).
 * Kept as TelegramAction.action ("cash_due:41:75000.00:button"): the sum a button stands for is read from the server's own
 * row, never from what a Telegram client sent.
 */
final class CashAsk
{
    /**
     * @param  Money  $sum  above zero
     * @param  bool  $button  whether the money may be confirmed in Telegram (no till is open: CashAsks)
     */
    public function __construct(
        public readonly TelegramOrderMessageKind $kind,
        public readonly int $courierId,
        public readonly Money $sum,
        public readonly bool $button,
    ) {}

    public function action(): string
    {
        return "{$this->kind->value}:{$this->courierId}:{$this->sum->toString()}:" . ($this->button ? 'button' : 'plain');
    }

    /** null: the action is another one's. */
    public static function of(string $action): ?self
    {
        if (preg_match('/^(cash_due|cash_owed):(\d+):(\d+\.\d{2}):(button|plain)$/', $action, $part) !== 1) {
            return null;
        }

        return new self(TelegramOrderMessageKind::from($part[1]), (int) $part[2], Money::of($part[3]), $part[4] === 'button');
    }
}
