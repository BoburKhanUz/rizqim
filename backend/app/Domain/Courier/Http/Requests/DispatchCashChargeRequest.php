<?php

namespace App\Domain\Courier\Http\Requests;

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
        return [
            /**
             * What the courier owes more, a decimal string.
             *
             * @var string
             */
            'amount' => 'required|' . self::AMOUNT,
            /** Kept as the note of the line. The audit log has the sums and the order, not these words. */
            'reason' => 'required|string|max:255',
            /** The order it is about, one the courier carried: charged once. Left out: no order. */
            'order_uuid' => 'nullable|uuid',
        ];
    }
}
