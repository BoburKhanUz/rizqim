<?php

namespace App\Domain\Courier\Http\Requests;

use App\Rules\WholeSom;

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
             * The cash that was counted, a decimal string in whole so'm.
             *
             * @var string
             */
            'counted_amount' => ['required', ...explode('|', self::AMOUNT), new WholeSom()],
            'note' => 'nullable|string|max:255',
        ];
    }
}
