<?php

namespace App\Domain\Pos\Reports\DayStory;

/**
 * One dish variant sold by one branch through one channel, on the day (`now`) and on the day it is compared with (`base`).
 */
final readonly class Cell
{
    /**
     * @param  string  $dish  the dish's key: all variants of a product sold in one unit
     * @param  string  $variant  the key of the variant as sold (and its unit)
     * @param  int  $branch  0: an online order without a branch
     * @param  DishStop|null  $stop  it was off sale for the rest of the day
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
        public int $branch = 0,
        public ?DishStop $stop = null,
        public ?Repricing $repricing = null,
        public array $ingredients = [],
    ) {}

    /**
     * @param  list<IngredientUse>|null  $ingredients
     */
    public function with(?DishStop $stop = null, ?Repricing $repricing = null, ?array $ingredients = null): self
    {
        return new self($this->channel, $this->dish, $this->dishName, $this->variant, $this->variantName, $this->unit, $this->now, $this->base, $this->branch,
            $stop ?? $this->stop, $repricing ?? $this->repricing, $ingredients ?? $this->ingredients);
    }
}
