<?php

namespace App\Domain\CustomerApp\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The body of POST /me/sign-in-notice/{id}/answer (PHASE9 plan 6.1, route 6).
 */
class SignInNoticeAnswerRequest extends FormRequest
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
            /** `me`: the notice is closed. `not_me`: every app session of the account ends, every device is forgotten. */
            'answer' => 'required|string|in:me,not_me',
        ];
    }
}
