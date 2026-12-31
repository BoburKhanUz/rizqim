<?php

namespace App\Domain\Pos\Reports\DayStory;

/**
 * Why a day's profit (or takings) differs from the day it is compared with: the `kind` of a reason of
 * GET /owner/reports/day-story. Which facts each one carries: DayStory::REASON.
 */
enum StoryReasonKind: string
{
    /** The branch `name` sold nothing on the day, and did on the day compared with: all its money */
    case BRANCH_CLOSED = 'branch_closed';
    /** The branch `name` sold on the day, and nothing on the day compared with: all its money */
    case BRANCH_OPENED = 'branch_opened';
    /** More or fewer of a dish were sold whose cost is above its price: each one is a loss of `price` (mode `profit` only); `channel` and `branch` when it loses there alone */
    case SOLD_AT_LOSS = 'sold_at_loss';
    /** The dish ran out at `at` and was off sale until the last sale: what was sold after that hour on the other day */
    case SOLD_OUT = 'sold_out';
    /** The dish was taken off sale at `at` for another reason than running out; else as `sold_out` */
    case TAKEN_OFF = 'taken_off';
    /** The dish was off sale the whole day: what was sold of it on the other day */
    case NOT_ON_SALE = 'not_on_sale';
    /** More or fewer of one dish were sold, in all channels */
    case DISH_QUANTITY = 'dish_quantity';
    /** More or fewer orders came through one channel (`channel`): each at the average of the day compared with */
    case CHANNEL_ORDERS = 'channel_orders';
    /** The orders of one channel (`count`) were larger or smaller on average */
    case AVERAGE_BILL = 'average_bill';
    /** The additions to the dishes brought more or less, their own cost taken off (mode `profit`) */
    case ADDITIONS = 'additions';
    /** More or less was given away as discounts */
    case DISCOUNT = 'discount';
    /** The dish's menu price was changed between the two days: the step on what was sold since */
    case MENU_PRICE = 'menu_price';
    /** An ingredient cost more or less per kg, litre or piece (mode `profit` only) */
    case INGREDIENT_PRICE = 'ingredient_price';
    /** The dishes cost more or less to make, and it cannot be told by which ingredient (mode `profit` only) */
    case DISH_COST = 'dish_cost';
}
