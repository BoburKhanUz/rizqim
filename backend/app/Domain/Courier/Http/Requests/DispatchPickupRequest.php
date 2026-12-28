<?php

namespace App\Domain\Courier\Http\Requests;

/**
 * POST /dispatch/deliveries/{uuid}/pickup (7.3): staff mark the order picked up for the courier.
 */
class DispatchPickupRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** K2: hand the order over although the courier is above the cash limit (needs courier_cash.manage). Ignored while the server keeps no courier's cash. */
            'override_limit' => 'nullable|boolean',
            /** The version of the delivery the page showed. Left out: not checked; another one now: 409 `version_conflict`. */
            'version' => self::VERSION,
        ];
    }
}
