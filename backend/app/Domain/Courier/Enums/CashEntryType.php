<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7, K2 (docs/PHASE7_PLAN.md 5.3, docs/PHASE7_K2_PLAN.md 2.1): what an entry of a courier's account is
 * (`courier_cash_entries.type`). The sign is the account's: above zero the courier owes the store more.
 */
enum CashEntryType: string
{
    /** + the cash of a delivered order */
    case COLLECTED = 'collected';
    /** − cash the store received from the courier (a courier_cash_handovers row) */
    case HANDOVER = 'handover';
    /** + cash the store gave the courier back (a courier_cash_handovers row) */
    case PAYOUT = 'payout';
    /** − the delivery fee, where the fee is the courier's pay */
    case FEE_KEPT = 'fee_kept';
    /** + food that did not come back */
    case GOODS_LOST = 'goods_lost';
    /** − a debt the store gives up (audited) */
    case SHORTAGE = 'shortage';
    /** − an order booked as cash whose customer paid by transfer */
    case NON_CASH = 'non_cash';
    /** ± a correction by hand; above zero a charge (POST /dispatch/cash/{courier_id}/charge). Or a line taken back: `reverses_id` names it, once each */
    case ADJUSTMENT = 'adjustment';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** 1, −1, or null for either: the CHECK courier_cash_entries_sign_check holds the same. */
    public function sign(): ?int
    {
        return match ($this) {
            self::COLLECTED, self::GOODS_LOST, self::PAYOUT => 1,
            self::HANDOVER, self::FEE_KEPT, self::SHORTAGE, self::NON_CASH => -1,
            self::ADJUSTMENT => null,
        };
    }
}
