<?php

namespace App\Domain\Courier\Cash;

use App\Models\User;
use App\Support\Money;

/**
 * Phase 7, K2-S3: cash that is about to change hands (CashDesk::receive, ::payout), from whichever screen.
 */
final class CashHandover
{
    /**
     * @param  int  $storeId  the store whose account it is: the staff member's, never one a client named
     * @param  Money  $amount  the cash that was counted, above zero
     * @param  User  $staff  who takes or gives the cash; the caller checked their permission
     * @param  string  $key  the action's key as it came (RequestKey shortens it): the Idempotency-Key, the id of the Telegram button
     * @param  CashDrawer|null  $drawer  the till's drawer (source `till`); null: without a till (source `staff`)
     */
    public function __construct(
        public readonly int $storeId,
        public readonly int $courierId,
        public readonly Money $amount,
        public readonly User $staff,
        public readonly string $key,
        public readonly ?string $note = null,
        public readonly ?CashDrawer $drawer = null,
    ) {}
}
