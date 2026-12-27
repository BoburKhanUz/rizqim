<?php

namespace App\Domain\Partner\Http\Requests;

/**
 * The query of GET /staff/orders/{uuid}/cancel-preview.
 */
class CancelPreviewRequest extends PartnerRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** The status that would be asked for: `rejected` for a new order the store does not take, else `canceled`. */
            'status' => 'required|string|in:canceled,rejected',
        ];
    }
}
