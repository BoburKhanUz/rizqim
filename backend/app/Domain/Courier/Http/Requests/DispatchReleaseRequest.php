<?php

namespace App\Domain\Courier\Http\Requests;

/**
 * POST /dispatch/deliveries/{uuid}/release (7.3): take the order off its courier before the pickup.
 */
class DispatchReleaseRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** The version of the delivery the page showed. Left out: not checked; another one now: 409 `version_conflict`. */
            'version' => self::VERSION,
        ];
    }
}
