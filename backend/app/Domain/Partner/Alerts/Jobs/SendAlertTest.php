<?php

namespace App\Domain\Partner\Alerts\Jobs;

use App\Domain\Partner\Alerts\AlertAudience;
use App\Domain\Partner\Alerts\Push\AlertPusher;
use App\Domain\Partner\Alerts\Push\AlertTexts;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.5): a test alarm to one phone of the person who asked for it (or of the field test,
 * alerts:field-test). No row is written and no stop follows.
 */
class SendAlertTest extends AlertJob
{
    public function __construct(public int $deviceId, public int $userId)
    {
        $this->toAlarmQueue();
    }

    public function handle(AlertPusher $pusher): void
    {
        $phone = AlertAudience::phones()->whereKey($this->deviceId)->where('user_id', $this->userId)->first();
        if ($phone !== null) {
            $pusher->send($phone, AlertTexts::test(now()));
        }
    }
}
