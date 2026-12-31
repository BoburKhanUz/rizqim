<?php

namespace App\Domain\Pos\Reports\DayStory;

use Brick\Math\BigNumber;
use Brick\Math\BigRational;

/**
 * What the dishes of one Cell used of one ingredient on both days, and what that amount cost then (the stock ledger's
 * `sale` rows). A cell carries it only when these amounts add up to the cost its lines were recorded with.
 */
final readonly class IngredientUse
{
    public BigRational $used;

    public BigRational $spent;

    public BigRational $baseUsed;

    public BigRational $baseSpent;

    public function __construct(
        public int $ingredientId,
        BigNumber|int|string $used,
        BigNumber|int|string $spent,
        BigNumber|int|string $baseUsed,
        BigNumber|int|string $baseSpent,
    ) {
        $this->used = BigRational::of($used);
        $this->spent = BigRational::of($spent);
        $this->baseUsed = BigRational::of($baseUsed);
        $this->baseSpent = BigRational::of($baseSpent);
    }

    public function onBothDays(): bool
    {
        return $this->used->isPositive() && $this->baseUsed->isPositive();
    }

    /**
     * What the changed price alone did to the profit: the amount used now (or, $onBase, on the base day), at the old price
     * less at the new one
     */
    public function effect(bool $onBase = false): BigRational
    {
        if ($onBase) {
            return $this->baseSpent->minus($this->baseUsed->multipliedBy($this->spent)->dividedBy($this->used))->simplified();
        }

        return $this->used->multipliedBy($this->baseSpent)->dividedBy($this->baseUsed)->minus($this->spent)->simplified();
    }
}
