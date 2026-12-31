<?php

namespace App\Domain\Pos\Reports\DayStory;

use App\Support\Money;

/** What Difference::explain() found: the sum of the reasons and `other` is the difference, to the tiyin. */
final readonly class Explained
{
    /**
     * @param  list<Reason>  $reasons
     */
    public function __construct(
        public Money $difference,
        public StoryDirection $direction,
        public array $reasons,
        public Money $other,
    ) {}
}
