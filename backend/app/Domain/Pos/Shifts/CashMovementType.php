<?php

namespace App\Domain\Pos\Shifts;

/**
 * cash_movements.type: what moved money into or out of the drawer (POS_SPEC 2.3, research R21, L7, L10). The cashier
 * records `cash_in`, `cash_out`, `wage` (to an employee) and `purchase` (bazaar shopping) by hand; the others are
 * written by the shift, sale and refund flows themselves. Booking deposits and nasiya repayments taken in cash (P3-17),
 * and cash deposit refunds, are read from their own tables by the shift report (ShiftReport), not copied here.
 */
enum CashMovementType: string
{
    case OPENING = 'opening';
    case SALE = 'sale';
    case REFUND = 'refund';
    case CASH_IN = 'cash_in';
    case CASH_OUT = 'cash_out';
    case WAGE = 'wage';
    case PURCHASE = 'purchase';

    /** Types the cashier records by hand (POST /pos/shifts/{uuid}/cash-movements). */
    public const MANUAL = ['cash_in', 'cash_out', 'wage', 'purchase'];

    /** The wage category only a pay statement's payment writes (review P6 wave 2: refused by hand). */
    public const PAYROLL_CATEGORY = 'payroll';

    /** The wage category of tips paid out from the till (P6-22; tips.manage or a manager's approval). */
    public const TIPS_CATEGORY = 'tips';

    /**
     * The category of a courier's cash (Phase 7, K2-S3T), `cash_in` or `cash_out`: one movement per hand-over at the till
     * (ShiftService::recordCourier). Not one of categories(): by hand it is refused (422 movement_category_invalid), or the
     * drawer would hold money no courier's account knows of.
     */
    public const COURIER_CATEGORY = 'courier';

    /** Cash out that is no expense (wave L): the day's money handed to the owner, or collected (inkassatsiya). */
    public const OWNER_CATEGORY = 'owner';

    public const COLLECTION_CATEGORY = 'collection';

    /**
     * L wave: the cash of a marketplace order given back to the customer, `cash_out`, once per decision
     * (App\Services\Payment\StoreCashRefunds, ShiftService::recordOrderRefund). Not one of categories(): by hand it is refused
     * (422 movement_category_invalid), or the order would still read as owing the money.
     */
    public const ORDER_REFUND_CATEGORY = 'order_refund';

    /**
     * Categories per manual type; `other` needs a note.
     *
     * @return list<string>
     */
    public function categories(): array
    {
        return match ($this) {
            self::CASH_IN => ['change_fund', 'owner', 'other'],
            self::CASH_OUT => ['collection', 'owner', 'supplies', 'utilities', 'other'],
            // P6-23: payroll — a pay statement's line paid from the till (App\Domain\Pos\StaffPay\StaffPayStatements;
            // only there: refused by hand). P6-22: tips — tips (choy puli) paid out to the staff member (the X/Z shows
            // them as cash.tip_payouts; ShiftService::addMovement caps them)
            self::WAGE => ['daily_wage', 'advance', 'bonus', 'payroll', 'tips'],
            self::PURCHASE => ['bazaar', 'meat', 'bread', 'supplies', 'other'],
            default => [],
        };
    }

    /**
     * +1 into the drawer, -1 out of it.
     */
    public function sign(): int
    {
        return match ($this) {
            self::OPENING, self::SALE, self::CASH_IN => 1,
            self::REFUND, self::CASH_OUT, self::WAGE, self::PURCHASE => -1,
        };
    }
}
