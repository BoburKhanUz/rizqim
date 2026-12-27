<?php

namespace App\Domain\Courier\Http\Requests;

/**
 * The query of GET /dispatch/issues (7.3).
 */
class DispatchIssuesRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** 0 (default): open issues; 1: resolved ones, newest first. */
            'resolved' => 'nullable|boolean',
            /** next_cursor of the previous page. */
            'cursor' => 'nullable|string|max:255',
        ];
    }
}
