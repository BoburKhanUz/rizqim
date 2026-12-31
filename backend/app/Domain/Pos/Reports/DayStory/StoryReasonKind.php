<?php

namespace App\Domain\Pos\Reports\DayStory;

/**
 * Why a day's profit (or takings) differs from the day it is compared with: the `kind` of a reason of
 * GET /owner/reports/day-story. Which facts each one carries: DayStory::REASON.
 */
enum StoryReasonKind: string
{
    /** The dish ran out: off sale from `at` until the end of the day, and fewer were sold */
    case SOLD_OUT = 'sold_out';
    /** The dish was off sale the whole day, and fewer (none) were sold */
    case NOT_ON_SALE = 'not_on_sale';
    /** More or fewer of one dish were sold, in all channels */
    case DISH_QUANTITY = 'dish_quantity';
    /** More or fewer orders came through one channel (`channel`), over all dishes */
    case CHANNEL_ORDERS = 'channel_orders';
    /** More or less was given away as discounts */
    case DISCOUNT = 'discount';
    /** The dish's menu price was changed between the two days */
    case MENU_PRICE = 'menu_price';
    /** An ingredient cost more or less per kg, litre or piece (mode `profit` only) */
    case INGREDIENT_PRICE = 'ingredient_price';
    /** The dishes cost more or less to make, and it cannot be told by which ingredient (mode `profit` only) */
    case DISH_COST = 'dish_cost';
}
