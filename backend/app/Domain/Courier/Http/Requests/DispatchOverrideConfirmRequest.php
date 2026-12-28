<?php

namespace App\Domain\Courier\Http\Requests;

/**
 * POST /dispatch/deliveries/{uuid}/override-confirm (7.3): hand over without the customer's code.
 */
class DispatchOverrideConfirmRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** Why (audited). */
            'reason' => 'required|string|min:3|max:255',
            /** The version of the delivery the page showed. Left out: not checked; another one now: 409 `version_conflict`. */
            'version' => self::VERSION,
        ];
    }
}
