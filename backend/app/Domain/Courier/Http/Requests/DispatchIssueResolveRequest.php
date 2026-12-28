<?php

namespace App\Domain\Courier\Http\Requests;

use App\Domain\Courier\Enums\CourierIssueDecision;
use Illuminate\Validation\Rule;

/**
 * POST /dispatch/issues/{uuid}/resolve (7.3).
 */
class DispatchIssueResolveRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** One of the issue's own `decisions`. */
            'decision' => ['required', Rule::enum(CourierIssueDecision::class)],
            'note' => 'nullable|string|max:255',
        ];
    }
}
