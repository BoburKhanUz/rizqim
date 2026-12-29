<?php

namespace App\Domain\Courier\Http\Requests;

use App\Rules\WholeSom;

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
             * What the courier is given, a decimal string in whole so'm.
             *
             * @var string
             */
            'amount' => ['required', ...explode('|', self::AMOUNT), new WholeSom()],
            'note' => 'nullable|string|max:255',
        ];
    }
}
