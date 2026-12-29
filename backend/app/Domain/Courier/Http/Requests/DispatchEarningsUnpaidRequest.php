<?php

namespace App\Domain\Courier\Http\Requests;

/**
 * POST /dispatch/earnings/{courier_id}/unpaid: a "paid" mark was a mistake.
 */
class DispatchEarningsUnpaidRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** Which mark: the `paid_at` of one of the courier's `payments` (GET /dispatch/earnings), as it was read */
            'paid_at' => 'required|date',
            /**
             * The sum of that mark as the page showed it, a decimal string.
             *
             * @var string
             */
            'amount' => 'required|' . self::AMOUNT,
            /** Why; kept in the audit log */
            'reason' => 'required|string|max:255',
        ];
    }
}
