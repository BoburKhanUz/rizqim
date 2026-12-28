<?php

namespace App\Domain\Courier\Http\Requests;

/**
 * POST /dispatch/cash/{courier_id}/receive (K2): cash the courier handed over, without a till.
 */
class DispatchCashReceiveRequest extends CourierRequest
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
            'note' => 'nullable|string|max:255',
        ];
    }
}
