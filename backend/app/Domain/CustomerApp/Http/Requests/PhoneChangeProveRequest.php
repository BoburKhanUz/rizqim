<?php

namespace App\Domain\CustomerApp\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The body of POST /me/phone-change/prove (PHASE9 plan 6.1, route 8).
 */
class PhoneChangeProveRequest extends FormRequest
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
            /** The SMS code of the old phone (method `old_phone`); left out while the bot's answer is awaited (method `telegram`). */
            'code' => 'sometimes|nullable|string|digits:6',
        ];
    }
}
