<?php

namespace App\Domain\Courier\Dispatch;

use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use Illuminate\Database\Eloquent\Builder;

/**
 * Phase 7, K1-S2: whether anybody in the store ever says "ready". `pickup_requires_ready` keeps food in the kitchen
 * until it is; in a store where nobody sets it (no kitchen display, no staff pressing "ready") the setting would hold
 * every order for good, so there it does not count (CourierDeliveryTracker::refuseUnready).
 */
class ReadyStep
{
    /** A staff member who said "ready" this recently still does */
    private const DAYS = 14;

    /** A kitchen display works for the order's branch, or somebody of the branch set "ready" by hand lately. */
    public function inUse(Order $order): bool
    {
        return Device::query()->active()->where('store_id', $order->store_id)->where('type', DeviceType::KDS->value)
            ->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhere('branch_id', $order->branch_id))->exists()
            || OrderStatusHistory::query()->where('status', OrderStatus::READY->value)->whereNotNull('user_id')->where('created_at', '>=', now()->subDays(self::DAYS))
                ->whereIn('order_id', Order::query()->select('id')->where('store_id', $order->store_id)->where('branch_id', $order->branch_id)
                    ->where('created_at', '>=', now()->subDays(self::DAYS + 1)))->exists();
    }
}
