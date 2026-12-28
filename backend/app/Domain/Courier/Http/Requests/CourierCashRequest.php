<?php

namespace App\Domain\Courier\Http\Requests;

/**
 * The query of GET /courier/cash and GET /dispatch/cash/{courier_id}/entries (K2): a page of the account's lines.
 */
class CourierCashRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** next_cursor of the previous page. */
            'cursor' => 'nullable|string|max:255',
        ];
    }
}
