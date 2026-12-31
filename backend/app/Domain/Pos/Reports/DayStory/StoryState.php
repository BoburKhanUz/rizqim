<?php

namespace App\Domain\Pos\Reports\DayStory;

/** Whether a day could be explained, and why not: the `state` of GET /owner/reports/day-story. */
enum StoryState: string
{
    /** The day has not come yet */
    case FUTURE = 'future';
    /** The day is not over: a shift of it is still open, or today's was not opened yet */
    case OPEN = 'open';
    /** Nothing was sold on the day */
    case NO_SALES = 'no_sales';
    /** No ordinary finished day with sales among the same weekdays of the four weeks before */
    case NO_BASE = 'no_base';
    /** The same weekday before (`base_date`) has a shift nobody closed, and there is no other day to compare with */
    case BASE_OPEN = 'base_open';
    /** Compared with `base_date` */
    case COMPARED = 'compared';

    /** The day is over: its answer does not change by itself */
    public function finished(): bool
    {
        return $this !== self::FUTURE && $this !== self::OPEN;
    }
}
