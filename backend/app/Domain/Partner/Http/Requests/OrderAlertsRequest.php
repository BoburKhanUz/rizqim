<?php

namespace App\Domain\Partner\Http\Requests;

/**
 * The query of GET /staff/alerts.
 */
class OrderAlertsRequest extends PartnerRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** One branch of the caller's; left out: all of them. */
            'branch_id' => 'nullable|integer|min:1',
        ];
    }
}
