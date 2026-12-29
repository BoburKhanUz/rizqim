<?php

namespace App\Domain\Courier\Cash;

use App\Support\Money;

/**
 * Phase 7, K2-S3 (docs/PHASE7_PLAN.md 5.4): the figures of one courier in one store, and what follows from them.
 */
final class CashPosition
{
    /**
     * @param  Money  $balance  B: what the courier owes the store; below zero the store owes them
     * @param  Money  $held  H: the cash worth of the food in their hands, and of the deliveries whose booking is still due
     * @param  Money  $limit  L: the courier's own limit, else the store's
     */
    public function __construct(
        public readonly Money $balance,
        public readonly Money $held,
        public readonly Money $limit,
    ) {}

    /** What is to be paid in before food worth $goods is taken too; below or at zero: nothing. */
    public function missingFor(Money $goods): Money
    {
        return $goods->isPositive() ? Money::max($this->balance->plus($this->held)->plus($goods)->minus($this->limit), 0) : Money::zero();
    }

    /**
     * The most the store can receive now: the debt, the food in hand and the food about to be ($awaited, A). More would be
     * money nobody can explain.
     */
    public function maxReceivable(Money $awaited): Money
    {
        return Money::max($this->balance->plus($this->held)->plus($awaited), 0);
    }

    /** The most the store can give back: what it owes, and never so much that the food in hand is above the limit. */
    public function maxPayout(): Money
    {
        return Money::max(Money::min($this->balance->negated(), $this->limit->minus($this->balance)->minus($this->held)), 0);
    }

    /** The most of the debt the store can write off. */
    public function maxShortage(): Money
    {
        return Money::max($this->balance, 0);
    }
}
