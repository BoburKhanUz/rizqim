<?php

namespace App\Domain\Courier\Http\Requests;

/**
 * POST /courier/shift/start (7.2).
 */
class CourierShiftStartRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** The installation's id (the device registered with POST /devices/register, app `courier`). */
            'device_uuid' => 'required|uuid',
            /** true: move a shift that is open on another device to this one (after a 409 shift_on_other_device). */
            'takeover' => 'nullable|boolean',
            /**
             * Whether the offers' notification channel is on in the phone. Left out = unknown, never refused; an
             * explicit false in a store that offers deliveries (offer_mode = offer) is 422 `notifications_required`.
             */
            'notifications_enabled' => 'nullable|boolean',
            /**
             * K3: whether the app can track: the exact location permission, and location switched on. Left out = unknown,
             * never refused; an explicit false in a tracked store that requires it is 422 `tracking_required`.
             */
            'location_enabled' => 'nullable|boolean',
            /** Where the shift starts; never stored. */
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
        ];
    }
}
