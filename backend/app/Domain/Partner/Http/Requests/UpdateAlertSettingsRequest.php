<?php

namespace App\Domain\Partner\Http\Requests;

/**
 * PUT /partner/alert-settings.
 */
class UpdateAlertSettingsRequest extends AlertSettingsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => 'required|integer|min:1',
            /** `false`: no SMS of this branch's alarm to anybody, the owner and the managers included. */
            'sms_enabled' => 'required|boolean',
        ];
    }
}
