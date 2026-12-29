<?php

namespace App\Domain\Courier\Http\Requests;

use App\Rules\WholeSom;
use App\Support\Money;

/**
 * POST /dispatch/cash/{courier_id}/charge (K2): a sum the courier owes that no line of their account says.
 */
class DispatchCashChargeRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $account = $this->cashAccount();

        return [
            /**
             * What the courier owes more, a decimal string in whole so'm; with tiyin only what exactly closes an account the
             * store owes on.
             *
             * @var string
             */
            'amount' => ['required', ...explode('|', self::AMOUNT), new WholeSom($account !== null ? Money::of($account->balance)->negated()->toString() : null)],
            /** Kept as the note of the line. The audit log has the sums and the order, not these words. */
            'reason' => 'required|string|max:255',
            /** The order it is about, one the courier carried: charged once. Left out: no order. */
            'order_uuid' => 'nullable|uuid',
        ];
    }
}
