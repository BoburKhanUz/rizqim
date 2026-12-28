<?php

namespace App\Domain\Courier\Notify;

/**
 * Phase 7, K2-FN: how an ask about a courier's money stands when nothing is asked any more. The first two are said while the
 * order still waits for the courier, and are taken back when they stop being true; the others are the last word.
 */
enum CashAskEnd: string
{
    /** Paid: the courier's money covers every order that waits for them, by the limit the money was asked with */
    case PAID = 'paid';
    /** Nothing is due now, and it was not (all) paid: the limit was raised, other food came back */
    case FREE = 'free';
    /** The food left, and it was paid for */
    case SENT = 'sent';
    /** The food left without the money (above the limit, by somebody's word) */
    case TAKEN = 'taken';
    /** The order is not this courier's to take any more, or the money that was owed is given back */
    case OVER = 'over';

    public function isFinal(): bool
    {
        return $this !== self::PAID && $this !== self::FREE;
    }
}
