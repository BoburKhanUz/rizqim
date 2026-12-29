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
             * The cash that was counted, a decimal string in whole so'm; with tiyin only a sum that is due to the tiyin (an old price).
             *
             * @var string
             */
            'counted_amount' => ['required', ...explode('|', self::AMOUNT), new WholeSom(...$this->dueNow())],
            'note' => 'nullable|string|max:255',
        ];
    }
}
