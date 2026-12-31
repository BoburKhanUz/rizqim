<?php

namespace App\Domain\Pos\Reports\DayStory;

/** Which figure of the day is explained: its profit, or (for who may not see costs, or with too few recipes) its takings. */
enum StoryMode: string
{
    case PROFIT = 'profit';
    case REVENUE = 'revenue';
}
