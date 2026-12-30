<?php

namespace App\Domain\Fleet\Chain;

use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\FleetLine;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Notifications\OrderAlertService;

/** The end of every chain: the store brings the order as any of its own (App\Domain\Delivery\SelfDelivery), and the fee is its own. */
final class StoreItself implements DeliveryProvider
{
    public function __construct(private readonly OrderAlertService $alerts) {}

    public function name(): string
    {
        return self::STORE;
    }

    public function refuses(Order $order): ?ChainReason
    {
        return null;
    }

    public function seconds(): ?int
    {
        return null;
    }

    /** Told once: this is called with the turn, which comes once. */
    public function request(Order $order): void
    {
        $news = FleetLine::isForStore($order);
        // By the owner's own choice, or with RIZQIM's couriers switched off, it is no news that it is theirs. That it is ready is: nobody
        // was told while RIZQIM had it (OrderAlertService::statusChanged)
        if (!$news && ($order->status !== OrderStatus::READY || $order->courier_id !== null || FleetAssignments::isUnpaid($order))) {
            return;
        }
        if ($news && $order->status === OrderStatus::READY) {
            // "Tayyor buyurtma kutib qoldi" (ReadyWaitingJob) would say the same again within minutes
            Order::withoutTimestamps(fn () => Order::query()->whereKey($order->id)->whereNull('ready_alert_at')->update(['ready_alert_at' => now()]));
        }
        $news ? $this->alerts->bringItYourself($order) : $this->alerts->statusChanged($order, OrderStatus::READY->value);
    }

    public function cancel(Order $order): bool
    {
        return false;
    }
}
