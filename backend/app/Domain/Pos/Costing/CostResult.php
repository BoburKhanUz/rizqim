<?php

namespace App\Domain\Pos\Costing;

use App\Enums\CostStatus;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * A1: the cost of ONE unit of a target (a portion, a kg, one take of a modifier, a base unit of a prepared
 * ingredient), as far as it could be computed.
 *
 * Kept exact (a fraction) inside; it leaves as a decimal string: the unit cost with 4 decimals, an amount of money
 * (unit cost x quantity) rounded ONCE to 2 decimals, half-up. Never a float.
 *
 * - status OK: complete.
 * - status PRICE_MISSING: the figures are only the part that could be priced (`missing` names the ingredients without
 *   a price, or the prepared ingredients without a recipe). Not the dish's cost: show it as incomplete.
 * - status NO_RECIPE: nothing written; every figure is null.
 *
 * A modifier's cost may be negative ("piyozsiz"); what a sold line costs is never below 0 (CostCalculator::soldLine).
 */
final class CostResult
{
    public const UNIT_SCALE = 4;

    public const MONEY_SCALE = 2;

    /**
     * @param  list<int>  $missing  ingredient ids
     */
    public function __construct(
        public readonly CostStatus $status,
        private readonly ?BigRational $exact,
        public readonly array $missing = [],
        public readonly ?int $recipeId = null,
        public readonly ?int $versionNo = null,
        // A variant costed by its dish's recipe x batch_consumption (it has no recipe of its own)
        public readonly bool $inherited = false,
    ) {}

    public static function noRecipe(): self
    {
        return new self(CostStatus::NO_RECIPE, null);
    }

    public function isComplete(): bool
    {
        return $this->status === CostStatus::OK;
    }

    public function hasRecipe(): bool
    {
        return $this->status !== CostStatus::NO_RECIPE;
    }

    /** The exact unit cost; null without a recipe. */
    public function exact(): ?BigRational
    {
        return $this->exact;
    }

    /** "12345.6789": 4 decimals, half-up; null without a recipe. */
    public function unitCost(): ?string
    {
        return $this->exact?->toScale(self::UNIT_SCALE, RoundingMode::HalfUp)->__toString();
    }

    /**
     * Unit cost x quantity as money: "1234.50" (2 decimals, rounded once, half-up); null without a recipe. Not
     * clamped: a modifier that takes something away gives a negative amount.
     */
    public function total(BigNumber|int|string $quantity = 1): ?string
    {
        return $this->exact?->multipliedBy(self::number($quantity))->toScale(self::MONEY_SCALE, RoundingMode::HalfUp)->__toString();
    }

    public function scaled(BigNumber|int|string $factor, bool $inherited = false): self
    {
        return new self($this->status, $this->exact?->multipliedBy(self::number($factor)), $this->missing, $this->recipeId, $this->versionNo, $inherited || $this->inherited);
    }

    /**
     * @return array{status: string, unit_cost: string|null, complete: bool, missing: list<int>, recipe_id: int|null, version_no: int|null, inherited: bool}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'unit_cost' => $this->unitCost(),
            'complete' => $this->isComplete(),
            'missing' => $this->missing,
            'recipe_id' => $this->recipeId,
            'version_no' => $this->versionNo,
            'inherited' => $this->inherited,
        ];
    }

    public static function number(BigNumber|int|string $value): BigNumber
    {
        return $value instanceof BigNumber ? $value : BigDecimal::of(is_string($value) ? trim($value) : $value);
    }
}
