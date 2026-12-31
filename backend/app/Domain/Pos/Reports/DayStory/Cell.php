<?php

namespace App\Domain\Pos\Reports\DayStory;

/**
 * One dish variant sold through one channel, on the day (`now`) and on the day it is compared with (`base`).
 */
final readonly class Cell
{
    /**
     * @param  string  $dish  the dish's key: all variants of a product sold in one unit
     * @param  string  $variant  the key of the variant as sold (and its unit)
     * @param  bool  $comparable  false: a part of the dish's sales has no recorded cost on one of the days (it got or lost its recipe): nothing of it is told as a reason
     * @param  array{0: string, 1: string}|null  $menuPrice  the menu price on the base day and on the day, when it was changed between them
     * @param  list<IngredientUse>  $ingredients  empty: what the dish was made of is not proven
     */
    public function __construct(
        public StoryChannel $channel,
        public string $dish,
        public string $dishName,
        public string $variant,
        public string $variantName,
        public ?string $unit,
        public Side $now,
        public Side $base,
        public bool $comparable = true,
        public ?array $menuPrice = null,
        public array $ingredients = [],
    ) {}

    /**
     * @param  array{0: string, 1: string}|null  $menuPrice
     * @param  list<IngredientUse>|null  $ingredients
     */
    public function with(?array $menuPrice = null, ?array $ingredients = null): self
    {
        return new self($this->channel, $this->dish, $this->dishName, $this->variant, $this->variantName, $this->unit, $this->now, $this->base, $this->comparable, $menuPrice ?? $this->menuPrice, $ingredients ?? $this->ingredients);
    }
}
