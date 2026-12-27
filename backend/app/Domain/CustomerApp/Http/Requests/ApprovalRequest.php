<?php

namespace App\Domain\CustomerApp\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The body of POST /auth/phone/approval and POST /auth/phone/approval/decline (PHASE9 plan 6.1, routes 2 and 3).
 */
class ApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** The `approval_token` of the 202 `approval_required` answer of POST /auth/phone/verify. */
            'approval_token' => 'required|string|max:200',
        ];
    }
}
