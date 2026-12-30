<?php

namespace App\Domain\Courier\Notify;

use App\Domain\Courier\Enums\DeliveryEventType;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Domain\Delivery\SelfDelivery;
use App\Enums\NotificationType;
use App\Models\Order;
use App\Models\User;
use App\Services\Notifications\NotificationMessage;
use App\Services\Notifications\NotificationRouter;
use App\Services\Notifications\TelegramContent;
use App\Services\Push\PushContent;
use Illuminate\Support\Facades\DB;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md section 4 "Xabarlar"): who brings the order, told to the customer of a store with the
 * courier app once it is certain: the courier accepted, was given the order without an offer, or took it over on the way.
 * An offer is no news; nor is a courier the customer has heard of last (the journal says whom). Such a store sends no
 * "status changed" message for `courier_assigned` (OrderStatusUpdated::$customerQuiet): this is said instead. A courier who
 * leaves with the food without having answered is named by "on its way", as ever.
 */
class CustomerCourier
{
    /**
     * The delivery's courier is certain now. Call it inside the order's lock, before the move writes its own line in the
     * journal; the message goes out after the commit, and never breaks the move. $attached: a RIZQIM courier who accepted before
     * the order could have one (the journal has the line already): this is when the customer hears of them.
     */
    public function certain(Delivery $delivery, bool $attached = false): void
    {
        $courierId = $delivery->courier_id;
        $heard = DeliveryEvent::query()->where('delivery_id', $delivery->id)
            ->whereIn('type', [DeliveryEventType::ACCEPTED->value, DeliveryEventType::ASSIGNED->value, DeliveryEventType::PICKED_UP->value])
            ->when($attached, fn ($query) => $query->where('courier_id', '!=', $courierId))
            ->orderByDesc('id')->value('courier_id');
        if ($courierId === null || ($heard !== null && (int) $heard === $courierId)) {
            return;
        }
        $orderId = (int) $delivery->order_id;
        $away = $delivery->state->hasLeftStore();
        DB::afterCommit(fn () => rescue(fn () => $this->tell($orderId, $courierId, $heard !== null, $away)));
    }

    private function tell(int $orderId, int $courierId, bool $changed, bool $away): void
    {
        $order = Order::query()->with('user')->find($orderId);
        // Moved on in the same transaction: "on its way" names the courier, a finished order needs none
        if ($order === null || (int) $order->courier_id !== $courierId || !$order->status->isWithCourier() || $order->status->isOnTheWay() !== $away) {
            return;
        }
        $courier = User::query()->find($courierId);
        // A till's order has no customer to tell
        if ($order->user === null || $courier === null || $order->channel->isPos()) {
            return;
        }
        // Staff who carry it themselves: the store's number, not their own
        $phone = SelfDelivery::carries($order, $courier) ? SelfDelivery::phone($order) : $courier->phone;
        $who = $courier->name . (filled($phone) ? ", {$phone}" : '');
        app(NotificationRouter::class)->send($order->user, new NotificationMessage(
            NotificationType::ORDER_UPDATES,
            telegram: new TelegramContent(($changed ? '🚴 Kuryeringiz almashdi' : '🚴 Kuryer biriktirildi') . "\n🔢 Raqami: #{$order->short_code}\n👤 Kuryer: {$who}", log: ['user_id' => (int) $order->user->id, 'order_id' => (int) $order->id, 'type' => 'telegram_customer_courier_assigned']),
            push: new PushContent($changed ? 'Kuryeringiz almashdi' : 'Kuryer biriktirildi', "#{$order->short_code}: {$who}",
                ['type' => NotificationType::ORDER_UPDATES->value, 'order_uuid' => (string) $order->uuid, 'status' => $order->status->value], "order-{$order->uuid}"),
        ));
    }
}
