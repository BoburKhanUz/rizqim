<?php

namespace App\Domain\CustomerApp\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The body of POST /me/phone-change (PHASE9 plan 6.1, route 7).
 */
class PhoneChangeRequest extends FormRequest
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
            /** The new phone, +998 and nine digits. */
            'new_phone' => ['required', 'string', 'regex:/\\A\\+998\\d{9}\\z/'],
        ];
    }
}
