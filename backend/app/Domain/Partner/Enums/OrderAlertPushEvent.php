<?php

namespace App\Domain\Partner\Enums;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 6.3; partner/mobile/ALERT_NOTES.md "Server contract"): `data.event` of a push to the
 * partner app's alarm (`data.type` is always TYPE). All three are data-only, Android priority HIGH, without a collapse
 * key (two alerts must not replace each other in FCM's queue). FCM data values are strings.
 *
 * The phone's limits: `seq` 1 to 15 digits, `title` 120 and `body` 240 characters, every time ISO 8601 with a zone.
 * No time in a push is for the phone to compare with its own clock: `sent_at` is for measuring only. The texts name
 * the order's code, the store or branch and the staff member who answered; never the customer, and never a sum: the
 * text passes through Google and lies on a lock screen.
 */
enum OrderAlertPushEvent: string
{
    public const TYPE = 'order_alert';

    public const PRIORITY = 'HIGH';

    public const TITLE_MAX = 120;

    public const BODY_MAX = 240;

    /** `seq`: order_alerts.rings_sent, from 1, strictly growing for the alert's whole life, the same for every phone */
    case RING = 'ring';
    /** To every phone that got a ring of the alert, the one that answered too */
    case STOP = 'stop';
    /**
     * The alarm check a person asked for. `seq` is the epoch time in milliseconds (two tests never hide each other),
     * no `alert_id`, no `stop` follows and no receipt comes back.
     */
    case TEST = 'test';

    /** Seconds FCM keeps the push for a phone that is offline (config/partner.php). */
    public function ttl(): int
    {
        return (int) match ($this) {
            self::RING, self::TEST => config('partner.alerts.ring_ttl_s'),
            self::STOP => config('partner.alerts.stop_ttl_s'),
        };
    }

    /**
     * The keys of `data` besides `type` and `event`, in the order of the fixtures. All present, always (`branch_id` is
     * an empty string for an order without a branch).
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return match ($this) {
            self::RING => ['alert_id', 'seq', 'order_uuid', 'short_code', 'store_id', 'branch_id', 'kind', 'title', 'body', 'sent_at'],
            self::STOP => ['alert_id', 'reason', 'title', 'body'],
            self::TEST => ['seq', 'title', 'body', 'sent_at'],
        };
    }
}
