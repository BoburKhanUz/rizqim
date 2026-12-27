<?php

namespace App\Domain\CustomerApp\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The body of POST /auth/phone/claim (PHASE9 plan 6.1, route 4).
 */
class ClaimRequest extends FormRequest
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
            /** The `claim_token` of the 202 `existing_account` answer or of an approved approval. */
            'claim_token' => 'required|string|max:200',
            /** `mine`: sign in to the existing account. `not_mine`: a new, empty account for this phone. */
            'answer' => 'required|string|in:mine,not_mine',
        ];
    }
}
