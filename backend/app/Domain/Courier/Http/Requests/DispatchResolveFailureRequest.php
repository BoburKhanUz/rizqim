<?php

namespace App\Domain\Courier\Http\Requests;

use App\Domain\Courier\Enums\FailureDecision;
use App\Enums\CancelReason;
use Illuminate\Validation\Rule;

/**
 * POST /dispatch/deliveries/{uuid}/resolve-failure (7.3).
 */
class DispatchResolveFailureRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** retry: send the courier again (409 `already_returned` once the food is back at the store); cancel: cancel the order (needs orders.cancel). */
            'decision' => ['required', Rule::enum(FailureDecision::class)],
            /** With cancel only: one of the delivery_failed_* reasons. Left out: the one that matches the delivery's fail reason. */
            'cancel_reason' => ['nullable', Rule::enum(CancelReason::class)->only(CancelReason::deliveryFailures())],
            /** The version of the delivery the page showed. Left out: not checked; another one now: 409 `version_conflict`. */
            'version' => self::VERSION,
        ];
    }
}
