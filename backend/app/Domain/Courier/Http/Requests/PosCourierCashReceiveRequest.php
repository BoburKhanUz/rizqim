<?php

namespace App\Domain\Courier\Http\Requests;

/**
 * POST /pos/courier-cash/{courier_id}/receive (K2): cash the courier handed over at the till.
 */
class PosCourierCashReceiveRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * The cash that was counted, a decimal string.
             *
             * @var string
             */
            'counted_amount' => 'required|' . self::AMOUNT,
            /** The open shift whose drawer the cash goes into. */
            'shift_uuid' => 'required|uuid',
            'note' => 'nullable|string|max:255',
            /** A manager's approval for pos.cash_in_out (POST /pos/approvals), when the caller does not hold it. */
            'approval_token' => 'nullable|string|max:100',
        ];
    }
}
