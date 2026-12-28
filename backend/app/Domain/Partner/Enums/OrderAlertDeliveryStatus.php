<?php

namespace App\Domain\Partner\Enums;

use App\Services\Push\PushStatus;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 6.1): order_alert_deliveries.provider_status: what became of a ring, a reminder or an SMS.
 * The values of PushStatus as they are, and DROPPED.
 */
enum OrderAlertDeliveryStatus: string
{
    case SENT = 'sent';
    case DISABLED = 'disabled';
    case INVALID_TOKEN = 'invalid_token';
    case RETRY = 'retry';
    case FAILED = 'failed';
    /** Never handed to the provider: the alert was answered or the ring too late by then, or a cap of the SMS was reached */
    case DROPPED = 'dropped';

    public static function of(PushStatus $status): self
    {
        return self::from($status->value);
    }
}
