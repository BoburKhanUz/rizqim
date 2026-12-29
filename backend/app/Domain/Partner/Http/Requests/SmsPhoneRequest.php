<?php

namespace App\Domain\Partner\Http\Requests;

/**
 * POST /partner/alert-settings/sms-phones: send a code to a number to add. The same body again: another code.
 */
class SmsPhoneRequest extends PartnerRequest
{
    public const PHONE_PATTERN = '/^\+998\d{9}$/';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => 'required|integer|min:1',
            /** `+998` and nine digits. */
            'phone' => ['required', 'string', 'regex:' . self::PHONE_PATTERN],
        ];
    }
}
