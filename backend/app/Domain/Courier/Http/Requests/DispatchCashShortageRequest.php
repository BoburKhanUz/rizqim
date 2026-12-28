<?php

namespace App\Domain\Courier\Http\Requests;

use App\Rules\WholeSom;

/**
 * POST /dispatch/cash/{courier_id}/shortage (K2): the store writes a part of the courier's debt off.
 */
class DispatchCashShortageRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * The part of the debt, a decimal string in whole so'm; with tiyin only the exact debt (the rest of an old price).
             *
             * @var string
             */
            'amount' => ['required', ...explode('|', self::AMOUNT), new WholeSom($this->cashAccount()?->balance)],
            /** Kept as the note of the line. The audit log has the sums, not these words. */
            'reason' => 'required|string|max:255',
        ];
    }
}
