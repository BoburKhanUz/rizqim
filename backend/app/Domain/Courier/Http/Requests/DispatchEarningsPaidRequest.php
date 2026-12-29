<?php

namespace App\Domain\Courier\Http\Requests;

/**
 * POST /dispatch/earnings/{courier_id}/paid: the store has paid the courier for the days.
 */
class DispatchEarningsPaidRequest extends CourierEarningsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** The first day that was paid (YYYY-MM-DD, the store's time zone) */
            'from' => 'required|date_format:Y-m-d',
            /** The last one, included; at most 90 days after `from` */
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            /**
             * What was handed over: exactly the days' `unpaid` as the page showed it, a decimal string.
             *
             * @var string
             */
            'amount' => 'required|' . self::AMOUNT,
        ];
    }
}
