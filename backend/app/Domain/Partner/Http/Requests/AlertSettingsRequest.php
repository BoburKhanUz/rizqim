<?php

namespace App\Domain\Partner\Http\Requests;

/**
 * The query of GET /partner/alert-settings and of DELETE /partner/alert-settings/sms-phones/{n}: whose settings.
 */
class AlertSettingsRequest extends PartnerRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** The settings are a branch's: always named, also where the store has one. */
            'branch_id' => 'required|integer|min:1',
        ];
    }
}
