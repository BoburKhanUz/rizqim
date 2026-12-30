<?php

namespace App\Domain\Fiscal;

use App\Enums\UserRole;
use App\Models\User;

/**
 * The ways out of a sale whose receipt was refused or never answered (config('fiscal.refused_ways_out')): content put
 * right and sent again, a receipt made on another device marked by hand, a refund of a sale that never had one.
 *
 * Off (the default): every answer is what it was before. What is known of a receipt is written down all the same
 * (failure_kind, may_be_registered), so the flag can be turned on for receipts of the days before.
 *
 * The owner's answers (30.12.2026: managers may mark too, the photo is optional, no receipts after a full refund of a
 * sale that never had one; the accountant is still to confirm the last) stand HERE and nowhere else: a caller asks
 * these methods, never the config.
 */
final class RefusedWaysOut
{
    /** data.reason of the 403 when mayMark() says no */
    public const OWNER_ONLY = 'owner_only';

    public static function on(): bool
    {
        return (bool) config('fiscal.refused_ways_out', false);
    }

    /**
     * May $decider say that a sale's receipt was made on another device: the owner always, anyone else only while
     * managers may. $decider is who takes the decision (at the till: the one whose PIN allowed it, when the cashier
     * needed one). The permission (pos.refund) and the branch are checked beside this, not by it.
     */
    public static function mayMark(User $decider): bool
    {
        return $decider->role === UserRole::OWNER || (bool) config('fiscal.manual_mark.manager_may_mark', true);
    }

    /** Must a hand-made mark carry a photo of the paper receipt */
    public static function photoRequired(): bool
    {
        return (bool) config('fiscal.manual_mark.photo_required', false);
    }

    /**
     * A sale the provider certainly does not hold, given back whole: no sale receipt and no refund receipt is sent
     * (FiscalService::withdraw). Off: both are sent, as for any other refund.
     */
    public static function fullRefundWithoutReceipts(): bool
    {
        return (bool) config('fiscal.full_refund_without_receipts', true);
    }

    /**
     * The receipt states a reader may ask for: `withdrawn` exists only with the flag on.
     *
     * @return list<string>
     */
    public static function receiptStatuses(): array
    {
        return array_values(array_filter(FiscalReceiptStatus::values(), fn (string $status) => self::on() || $status !== FiscalReceiptStatus::WITHDRAWN->value));
    }
}
