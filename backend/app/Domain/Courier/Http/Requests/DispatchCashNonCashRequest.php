<?php

namespace App\Domain\Courier\Http\Requests;

/**
 * POST /dispatch/cash/{courier_id}/non-cash (K2): the customer paid this cash order by a transfer after all.
 */
class DispatchCashNonCashRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** A delivered cash order of this courier. Its whole cash is taken off their account. */
            'order_uuid' => 'required|uuid',
            /** How it was paid. */
            'note' => 'required|string|max:255',
        ];
    }
}
