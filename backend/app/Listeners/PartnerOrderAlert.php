<?php

namespace App\Listeners;

use App\Domain\Partner\Alerts\AlertSource;
use App\Domain\Partner\Alerts\OrderAlerts;
use App\Domain\Partner\Enums\OrderAlertAckVia;
use App\Events\OrderCancelled;
use App\Events\OrderCreated;
use App\Events\OrderStatusUpdated;
use Throwable;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 4.3): the alarm hears of an order only here. Not queued: from where the store answered is
 * read off the request while it runs, and the first ring must not wait for a busy queue. All three events come after the
 * order's own transaction committed; OrderAlerts waits briefly at most and swallows its errors, and only a store with
 * the flag `partner_app` gets past its first line: where the answer came from is read (a query) after it.
 */
class PartnerOrderAlert
{
    public function __construct(private readonly OrderAlerts $alerts) {}

    /** Called by SendStaffNewOrderPush, whose push depends on it: the listeners themselves run in no certain order. */
    public function created(OrderCreated $event): void
    {
        $this->alerts->orderCreated($event->order);
    }

    public function handleMoved(OrderStatusUpdated $event): void
    {
        $this->alerts->orderMoved($event->order, $this->source(...), $event->historyId);
    }

    public function handleCancelled(OrderCancelled $event): void
    {
        $this->alerts->orderMoved($event->order, $this->source(...));
    }

    private function source(): OrderAlertAckVia
    {
        try {
            return AlertSource::of(app()->runningInConsole() && !app()->runningUnitTests() ? null : request());
        } catch (Throwable) {
            return OrderAlertAckVia::UNKNOWN; // for measuring only
        }
    }
}
