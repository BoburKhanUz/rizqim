<?php

namespace App\Domain\Pos\Reports\DayStory;

use App\Support\Money;
use Brick\Math\BigRational;

/**
 * One reason: how much of the difference it makes (signed: above zero it added to the day) and the facts of its sentence.
 */
final readonly class Reason
{
    /**
     * @param  string|null  $name  the dish as sold, or the branch (an ingredient has its id)
     * @param  int|null  $branch  the branch the dish went off sale in, or is sold below its cost in
     * @param  int|null  $at  unix time the dish went off sale
     * @param  string|null  $price  money that was $basePrice on the other day: a menu price, an ingredient's, an average order, all discounts, all additions; alone: what one sold below its cost loses
     * @param  array<int, BigRational>  $parts  by cell: the money of its changed quantity that is in this reason (no so'm of it is in another)
     */
    public function __construct(
        public StoryReasonKind $kind,
        public Money $amount,
        public ?string $name = null,
        public ?int $branch = null,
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
        public array $parts = [],
    ) {}
}
