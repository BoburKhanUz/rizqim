<?php

namespace App\Domain\Pos\Reports\DayStory;

/** Which way the day went against the day it is compared with. */
enum StoryDirection: string
{
    case UP = 'up';
    case DOWN = 'down';
    /** Almost the same (Difference::SAME_PERCENT, SAME_AMOUNT): no reasons are looked for */
    case SAME = 'same';
    /** Nothing to compare: the day is not finished, sold nothing, or no earlier day sold anything */
    case NONE = 'none';
}
