<?php

namespace App\Domain\Courier\Http\Requests;

/**
 * POST /courier/locations (7.2, 7.5): where the phone was. Only a body that no version of the app sends is a 422 (the app
 * drops that batch); a point that is merely of no use (too old, too rough, too fast, mock) is left out of `accepted`
 * and nothing else happens. The body is at most 16 KB (413), plain or gzip.
 */
class CourierLocationsRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** Oldest first, at most 50. Empty: the phone is there and has nothing to say (the signal alone). */
            'points' => 'present|array|max:' . (int) config('courier.gps.max_batch'),
            /**
             * When the phone was there, by the same clock as `sent_at`.
             *
             * @format date-time
             */
            'points.*.t' => CourierSyncRequest::TIME,
            'points.*.lat' => 'required|numeric|between:-90,90',
            'points.*.lng' => 'required|numeric|between:-180,180',
            /** Accuracy, metres (the radius of 68%). */
            'points.*.acc' => 'required|numeric|min:0|max:100000',
            /** Speed, metres a second. */
            'points.*.spd' => 'nullable|numeric|min:0|max:1000',
            /** Heading, degrees from the north. */
            'points.*.hdg' => 'nullable|numeric|between:0,360',
            /** Battery, per cent. */
            'points.*.bat' => 'nullable|integer|between:0,100',
            /** true: the phone says the point comes from a mock provider (Location.isMock). */
            'points.*.mock' => 'nullable|boolean',
            /**
             * true: the phone has not moved since the last point it sent: the server takes that point as true now. Left
             * out = false.
             */
            'still' => 'nullable|boolean',
            /**
             * The phone's clock when the batch left, written anew at every try: the server shifts every `t` by the
             * difference.
             *
             * @format date-time
             */
            'sent_at' => CourierSyncRequest::TIME,
        ];
    }
}
