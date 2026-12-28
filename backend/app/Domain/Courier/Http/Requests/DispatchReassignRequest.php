<?php

namespace App\Domain\Courier\Http\Requests;

/**
 * POST /dispatch/deliveries/{uuid}/reassign (7.3).
 */
class DispatchReassignRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** The new courier: a member of the store's staff who may deliver. */
            'courier_id' => 'required|integer|min:1',
            /** The version of the delivery the page showed. Left out: not checked; another one now: 409 `version_conflict`. */
            'version' => self::VERSION,
        ];
    }
}
