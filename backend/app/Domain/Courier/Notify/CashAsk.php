<?php

namespace App\Domain\Courier\Notify;

use App\Domain\Courier\Enums\TelegramOrderMessageKind;
use App\Support\Money;

/**
 * Phase 7, K2-S5: what a notice about a courier's cash asks of the staff: take a sum (CASH_DUE) or give one back (CASH_OWED).
 * Kept as TelegramAction.action ("cash_due:41:75000.00:button:due:0.00:17"): the sum a button stands for is read from the
 * server's own row, never from what a Telegram client sent.
 */
final class CashAsk
{
    /** The courier may not take this order before they pay */
    public const DUE = 'due';

    /** This order alone could go out for what they paid, all that wait for them could not */
    public const SOME = 'some';

    /** DUE once more after it was not, and the staff only had their message edited, which makes no sound */
    public const AGAIN = 'again';

    /**
     * @param  Money  $sum  above zero while it is open
     * @param  bool  $button  whether the money may be confirmed in Telegram (no till is open: CashAsks)
     * @param  self::DUE|self::SOME|self::AGAIN  $state
     * @param  Money  $limit  the courier's limit when the sum was asked: a payment is measured by it, not by one raised since
     * @param  int  $since  the courier's last hand-over before the first ask: what came after it was paid because of it
     * @param  CashAskEnd|null  $end  null: open
     */
    public function __construct(
        public readonly TelegramOrderMessageKind $kind,
        public readonly int $courierId,
        public readonly Money $sum,
        public readonly bool $button,
        public readonly string $state,
        public readonly Money $limit,
        public readonly int $since,
        public readonly ?CashAskEnd $end = null,
    ) {}

    public function action(): string
    {
        return implode(':', [$this->kind->value, $this->courierId, $this->sum->toString(), $this->button ? 'button' : 'plain', $this->state, $this->limit->toString(), $this->since])
            . ($this->end !== null ? ":{$this->end->value}" : '');
    }

    /** null: the action is another one's. */
    public static function of(string $action): ?self
    {
        if (preg_match('/^(cash_due|cash_owed):(\d+):(\d+\.\d{2}):(button|plain):(due|some|again):(\d+\.\d{2}):(\d+)(?::(paid|free|sent|taken|over))?$/', $action, $part) !== 1) {
            return null;
        }

        return new self(TelegramOrderMessageKind::from($part[1]), (int) $part[2], Money::of($part[3]), $part[4] === 'button', $part[5], Money::of($part[6]), (int) $part[7],
            isset($part[8]) ? CashAskEnd::from($part[8]) : null);
    }

    /** Whether both say the same to who reads them. */
    public function saysAs(self $other): bool
    {
        return $this->kind === $other->kind && $this->courierId === $other->courierId && $this->sum->equals($other->sum) && $this->button === $other->button
            && ($this->state === self::SOME) === ($other->state === self::SOME) && $this->end === $other->end;
    }

    public function in(string $state): self
    {
        return new self($this->kind, $this->courierId, $this->sum, $this->button, $state, $this->limit, $this->since, $this->end);
    }

    public function ended(CashAskEnd $end): self
    {
        return new self($this->kind, $this->courierId, $this->sum, $this->button, $this->state, $this->limit, $this->since, $end);
    }
}
