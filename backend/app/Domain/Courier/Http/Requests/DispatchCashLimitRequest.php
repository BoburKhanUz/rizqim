<?php

namespace App\Domain\Courier\Http\Requests;

/**
 * PUT /dispatch/cash/{courier_id}/limit (K2).
 */
class DispatchCashLimitRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * The courier's own limit, a decimal string; null: the store's (`cash_limit` of the settings) again.
             *
             * @var string|null
             */
            'cash_limit' => 'present|nullable|numeric|decimal:0,2|min:0|max:9999999999',
        ];
    }
}
