<?php

namespace App\Domain\Courier\Http\Requests;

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
             * The part of the debt, a decimal string.
             *
             * @var string
             */
            'amount' => 'required|' . self::AMOUNT,
            /** Kept as the note of the line and in the audit log. */
            'reason' => 'required|string|max:255',
        ];
    }
}
