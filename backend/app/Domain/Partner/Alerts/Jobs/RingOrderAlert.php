<?php

namespace App\Domain\Partner\Alerts\Jobs;

use App\Domain\Partner\Alerts\AlertEngine;
use App\Domain\Partner\Alerts\OrderAlerts;
use Illuminate\Queue\Jobs\SyncJob;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.4): one step of a ringing alert; the step queues the next one. Run early, twice or
 * after the alert closed, it does nothing; only a little early, it comes back at its time.
 */
class RingOrderAlert extends AlertJob
{
    public function __construct(public int $alertId)
    {
        $this->toAlarmQueue();
    }

    public function handle(AlertEngine $engine, OrderAlerts $alerts): void
    {
        $again = $engine->step($this->alertId);
        // The sync queue knows no time: it would run the next one at once, and that one its next
        if ($again !== null && !$this->job instanceof SyncJob) {
            $alerts->dispatch((new self($this->alertId))->delay($again));
        }
    }
}
