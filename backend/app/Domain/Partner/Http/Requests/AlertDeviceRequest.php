<?php

namespace App\Domain\Partner\Http\Requests;

/**
 * The body of POST /staff/alerts/{id}/mute and POST /staff/alerts/test/confirm: the phone it is about.
 */
class AlertDeviceRequest extends PartnerRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** The caller's own phone (the device the app was given when the person signed in). */
            'device_uuid' => 'required|uuid',
        ];
    }
}
