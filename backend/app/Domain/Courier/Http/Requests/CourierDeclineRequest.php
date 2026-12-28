<?php

namespace App\Domain\Courier\Http\Requests;

use App\Domain\Courier\Enums\DeclineReason;
use Illuminate\Validation\Rule;

/**
 * POST /courier/deliveries/{uuid}/decline (7.2).
 */
class CourierDeclineRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** One of `settings.decline_reasons` of GET /courier/me. */
            'reason' => ['required', Rule::enum(DeclineReason::class)->only(DeclineReason::choices())],
            /** Required with other. */
            'note' => 'nullable|required_if:reason,other|string|max:255',
        ];
    }
}
