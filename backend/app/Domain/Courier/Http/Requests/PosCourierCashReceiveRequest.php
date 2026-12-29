<?php

namespace App\Domain\Courier\Http\Requests;

use App\Rules\WholeSom;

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
             * The cash that was counted, a decimal string in whole so'm; with tiyin only a sum that is due to the tiyin (an old price).
             *
             * @var string
             */
            'counted_amount' => ['required', ...explode('|', self::AMOUNT), new WholeSom(...$this->dueNow())],
            /** The open shift whose drawer the cash goes into. */
            'shift_uuid' => 'required|uuid',
            'note' => 'nullable|string|max:255',
            /** A manager's approval for pos.cash_in_out (POST /pos/approvals), when the caller does not hold it. */
            'approval_token' => 'nullable|string|max:100',
        ];
    }
}
