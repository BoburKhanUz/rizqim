<?php

namespace App\Domain\Partner\Http\Requests;

use App\Domain\Partner\Enums\OrderAlertClock;
use App\Domain\Partner\Enums\OrderAlertPriority;
use Illuminate\Validation\Rule;

/**
 * POST /staff/alerts/receipts (docs/PHASE8_PLAN.md 4.7): what a phone got since it last reported. No Idempotency-Key:
 * a receipt is of one ring of one phone, and the same one again changes nothing.
 */
class AlertReceiptsRequest extends PartnerRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** The caller's own phone. */
            'device_uuid' => 'required|uuid',
            /** false: the alarm cannot ring (notifications or the alarm's channel off, lowered or without a sound). */
            'channel_enabled' => 'required|boolean',
            /** At most 50; empty: only `channel_enabled` is reported and the server's time asked for. */
            'items' => 'present|array|max:' . (int) config('partner.alerts.receipts.max_items'),
            'items.*.alert_id' => 'required|integer|min:1',
            'items.*.seq' => 'required|integer|min:1|max:999999999999999',
            /** ISO 8601 with a zone. */
            'items.*.received_at' => ['required', 'string', 'regex:' . self::TIME_PATTERN, 'date'],
            /** corrected: the server's time, worked out by the phone; phone: its own wall clock, never used for a delay. */
            'items.*.clock' => ['required', Rule::enum(OrderAlertClock::class)],
            /** The notification was posted. */
            'items.*.shown' => 'required|boolean',
            /** The priority the push had when it arrived. */
            'items.*.priority' => ['required', Rule::enum(OrderAlertPriority::class)],
            /** "Do not disturb" was on: shown without a sound. */
            'items.*.dnd' => 'required|boolean',
        ];
    }
}
