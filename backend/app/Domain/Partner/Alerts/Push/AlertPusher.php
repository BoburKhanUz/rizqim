<?php

namespace App\Domain\Partner\Alerts\Push;

use App\Models\Device;
use App\Services\Push\PushContent;
use App\Services\Push\PushOutcome;
use App\Services\Push\PushSender;
use App\Services\Push\PushStatus;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.5): one push of the alarm to one phone. A token FCM calls dead is cleared, as by every
 * push (PushSender), and the phone is not ready any more: the app was uninstalled there.
 */
class AlertPusher
{
    private readonly PushSender $sender;

    public function __construct(AlertFcmClient $fcm)
    {
        $this->sender = new PushSender($fcm);
    }

    public function send(Device $device, PushContent $content): PushOutcome
    {
        $outcome = $this->sender->send($device, $content);
        if ($outcome->status === PushStatus::INVALID_TOKEN) {
            // Not when the app registered a fresh token meanwhile
            Device::whereKey($device->id)->whereNull('push_token')->whereNotNull('alert_ready_at')->update(['alert_ready_at' => null]);
        }

        return $outcome;
    }
}
