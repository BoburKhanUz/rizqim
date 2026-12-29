<?php

namespace App\Domain\Courier\Http\Requests;

use App\Domain\Courier\Enums\ReturnResult;
use Illuminate\Validation\Rule;

/**
 * POST /dispatch/deliveries/{uuid}/returned (7.3).
 */
class DispatchReturnedRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** received: the food is back; lost: it is not (K2: needs courier_cash.manage; 422 decision_not_allowed while the server keeps no courier's cash). */
            'result' => ['required', Rule::enum(ReturnResult::class)],
            /** Required with lost. */
            'note' => 'nullable|required_if:result,lost|string|max:255',
            /** The version of the delivery the page showed. Left out: not checked; another one now: 409 `version_conflict`. */
            'version' => self::VERSION,
        ];
    }
}
