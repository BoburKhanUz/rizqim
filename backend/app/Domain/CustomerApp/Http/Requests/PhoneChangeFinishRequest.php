<?php

namespace App\Domain\CustomerApp\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The body of POST /me/phone-change/finish (PHASE9 plan 6.1, route 9).
 */
class PhoneChangeFinishRequest extends FormRequest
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
            'change_token' => 'required|string|max:200',
            /** The SMS code of the new phone. */
            'code' => 'required|string|digits:6',
        ];
    }
}
