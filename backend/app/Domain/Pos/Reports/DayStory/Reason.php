<?php

namespace App\Domain\Pos\Reports\DayStory;

use App\Support\Money;

/**
 * One reason: how much of the difference it makes (signed: above zero it added to the day) and the facts of its sentence.
 */
final readonly class Reason
{
    /**
     * @param  string|null  $name  the dish as sold (an ingredient has its id)
     * @param  int|null  $at  unix time the dish went off sale
     * @param  list<int>  $cells  the cells whose quantity (or price) effect this is: none is in two reasons of one kind of effect
     */
    public function __construct(
        public StoryReasonKind $kind,
        public Money $amount,
        public ?string $name = null,
        public ?StoryChannel $channel = null,
        public ?int $ingredientId = null,
        public ?int $at = null,
        public ?string $quantity = null,
        public ?string $baseQuantity = null,
        public ?string $unit = null,
        public ?int $count = null,
        public ?int $baseCount = null,
        public ?string $price = null,
        public ?string $basePrice = null,
        public array $cells = [],
    ) {}
}
