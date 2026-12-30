<?php

namespace App\Domain\Fleet\Chain;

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
        if (!FleetLine::isForStore($order)) {
            return;
        }
        if ($order->status === OrderStatus::READY) {
            // "Tayyor buyurtma kutib qoldi" (ReadyWaitingJob) would say the same again within minutes
            Order::withoutTimestamps(fn () => Order::query()->whereKey($order->id)->whereNull('ready_alert_at')->update(['ready_alert_at' => now()]));
        }
        $this->alerts->bringItYourself($order);
    }

    public function cancel(Order $order): bool
    {
        return false;
    }
}
