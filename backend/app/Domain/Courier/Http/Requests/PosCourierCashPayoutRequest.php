<?php

namespace App\Domain\Courier\Http\Requests;

use App\Rules\WholeSom;

/**
 * POST /pos/courier-cash/{courier_id}/payout (K2): cash given back to the courier from the till.
 */
class PosCourierCashPayoutRequest extends CourierRequest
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
            /** The open shift whose drawer the cash comes from. */
            'shift_uuid' => 'required|uuid',
            'note' => 'nullable|string|max:255',
            /** A manager's approval for pos.cash_in_out (POST /pos/approvals), when the caller does not hold it. */
            'approval_token' => 'nullable|string|max:100',
        ];
    }
}
