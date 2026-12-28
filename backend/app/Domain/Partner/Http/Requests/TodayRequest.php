<?php

namespace App\Domain\Partner\Http\Requests;

/**
 * The query of GET /partner/today.
 */
class TodayRequest extends PartnerRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** One branch of the caller's; left out: the whole store (a branch-bound caller: their branch). */
            'branch_id' => 'nullable|integer|min:1',
        ];
    }
}
