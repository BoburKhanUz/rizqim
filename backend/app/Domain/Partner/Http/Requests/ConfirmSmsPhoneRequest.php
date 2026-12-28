<?php

namespace App\Domain\Partner\Http\Requests;

/**
 * POST /partner/alert-settings/sms-phones/confirm: the code the number's owner received.
 */
class ConfirmSmsPhoneRequest extends PartnerRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => 'required|integer|min:1',
            /** The number the code was sent to, whole: nothing of it was kept but the code. */
            'phone' => ['required', 'string', 'regex:' . SmsPhoneRequest::PHONE_PATTERN],
            /** Six digits. */
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ];
    }
}
