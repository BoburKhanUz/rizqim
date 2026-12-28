<?php

namespace App\Domain\Courier\Http\Requests;

/**
 * POST /dispatch/cash/{courier_id}/payout (K2): cash given back to the courier, without a till.
 */
class DispatchCashPayoutRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * What the courier is given, a decimal string.
             *
             * @var string
             */
            'amount' => 'required|' . self::AMOUNT,
            'note' => 'nullable|string|max:255',
        ];
    }
}
