<?php

namespace App\Domain\Partner\Alerts\Jobs;

use App\Domain\Partner\Alerts\AlertAudience;
use App\Domain\Partner\Alerts\Push\AlertPusher;
use App\Domain\Partner\Alerts\Push\AlertTexts;
use App\Domain\Partner\Models\OrderAlert;
use App\Models\Order;
use App\Services\Push\PushStatus;
use Illuminate\Queue\Jobs\SyncJob;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.3): "go quiet" to one phone that rang. Twice does no harm (the phone replaces the same
 * notification), so it is tried again, for as long as a ring can still last.
 */
class SendAlertStop extends AlertJob
{
    public int $tries = 4;

    public function __construct(public int $alertId, public int $deviceId)
    {
        $this->toAlarmQueue();
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [2, 5, 15];
    }

    public function handle(AlertPusher $pusher): void
    {
        $alert = OrderAlert::query()->with('ackedBy')->find($this->alertId);
        $phone = AlertAudience::phones()->find($this->deviceId);
        $order = $alert !== null ? Order::query()->find($alert->order_id) : null;
        $content = $alert !== null && $order !== null ? AlertTexts::stop($alert, $order) : null;
        if ($phone === null || $content === null) {
            return;
        }

        $outcome = $pusher->send($phone, $content);
        if ($outcome->status === PushStatus::RETRY && $this->job !== null && !$this->job instanceof SyncJob && $this->attempts() < $this->tries) {
            $this->release($this->backoff()[$this->attempts() - 1] ?? 15);
        }
    }
}
