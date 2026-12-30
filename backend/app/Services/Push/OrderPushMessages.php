<?php

namespace App\Services\Push;

use App\Domain\Delivery\SelfDelivery;
use App\Domain\Pos\Takeaway\ScheduledPickup;
use App\Models\Order;
use App\Services\Notifications\CustomerRefundWords;
use App\Services\Payment\StoreOwnRefund;

/**
 * The words of the order pushes (Uzbek) and the data their apps open the order with. Short on purpose: the full text
 * is in the app, a push only gets the person there.
 */
class OrderPushMessages
{
    /**
     * What the customer is told when the order reaches its current status.
     */
    public function forCustomer(Order $order): PushContent
    {
        $status = $this->status($order);
        $code = "#{$order->short_code}";
        $delivery = $order->type === 'delivery';
        $later = ScheduledPickup::say($order);

        [$title, $body] = match ($status) {
            'new' => ['Buyurtma qabul qilindi', "Buyurtmangiz {$code} yuborildi, do'kon tasdiqlashini kuting."],
            'accepted' => ['Buyurtma tasdiqlandi', "{$code} buyurtmangiz qabul qilindi, " . ($later ?? 'tez orada') . ' tayyorlanadi.'],
            'preparing' => ['Buyurtma tayyorlanmoqda', "{$code} buyurtmangiz hozir tayyorlanmoqda."],
            'ready' => ['Buyurtma tayyor', $delivery ? "{$code} buyurtmangiz tayyor, kuryer olib chiqadi." : "{$code} buyurtmangiz tayyor" . (SelfDelivery::pickupOnly($order) ? '. ' . $this->pickupPlace($order) . SelfDelivery::PICKUP_TEXT : ', olib ketishingiz mumkin.')],
            'courier_assigned' => ['Kuryer tayinlandi', "{$code} buyurtmangizni kuryer olib chiqadi."],
            'delivery', 'on_the_way' => ["Buyurtma yo'lga chiqdi", "{$code} buyurtmangiz yo'lda."],
            'delivered' => $delivery
                ? ['Buyurtma yetkazildi', "{$code} buyurtmangiz yetkazildi. Yoqimli ishtaha!"]
                : ['Buyurtma topshirildi', "{$code} buyurtmangiz topshirildi. Yoqimli ishtaha!"],
            'canceled', 'rejected' => ['Buyurtma bekor qilindi', rtrim("{$code} buyurtmangiz bekor qilindi. " . CustomerRefundWords::closed($order))],
            // Owner decision 4: money paid into the restaurant's own account goes back from there, never "returned"
            // before it is seen back
            'refunded' => match (true) {
                CustomerRefundWords::storeGivesBack($order) => ['Pulni ovqatxona qaytaradi', "{$code} buyurtmangiz bo'yicha pulni ovqatxona " . (CustomerRefundWords::storeRefundBy($order) === StoreOwnRefund::REFUND_BY_CASH ? 'naqd' : "o'z hisobidan") . ' qaytaradi.'],
                CustomerRefundWords::fromStoresPaylov($order) => ['Pul qaytariladi', "{$code} buyurtmangiz bo'yicha pul ovqatxonaning Paylov hisobidan qaytariladi."],
                CustomerRefundWords::isBack($order) => ['Pul qaytarildi', "{$code} buyurtmangiz bo'yicha pul qaytarildi."],
                default => ['Pul qaytariladi', "{$code} buyurtmangiz bo'yicha pul qaytariladi."],
            },
            default => ["Buyurtma holati o'zgardi", "{$code} buyurtmangiz holati yangilandi."],
        };

        return new PushContent($title, $body, $this->data($order, 'order_updates'), $this->collapseKey($order));
    }

    /** Where from, and whom to call: what the customer passes on to a taxi driver. */
    private function pickupPlace(Order $order): string
    {
        $address = $order->branch?->address ?: $order->store?->address;

        return implode('', array_map(fn (string $part) => "{$part}. ", array_values(array_filter([(string) $address, (string) SelfDelivery::phone($order)]))));
    }

    /**
     * Paid while the store was closed (StoreOrderNews::customerWaits).
     */
    public function forCustomerWaiting(Order $order, string $wait): PushContent
    {
        return new PushContent("To'lovingiz keldi", "#{$order->short_code}: {$wait}", $this->data($order, 'order_updates'), $this->collapseKey($order));
    }

    /**
     * A new order for the store's staff.
     */
    public function forNewOrder(Order $order): PushContent
    {
        $kind = $order->type === 'delivery' ? 'yetkazib berish' : 'olib ketish' . (($later = ScheduledPickup::say($order)) !== null ? " ({$later})" : '');
        $total = number_format((float) $order->total_price, 0, '.', ' ');

        // Paid online: accepted by its payment, or (still new) for the store to decide
        $paid = \App\Services\Admin\Orders\OrderSla::paidOnline($order);
        $decide = $this->status($order) === 'new';

        return new PushContent(
            $paid ? "Yangi buyurtma, to'langan" : 'Yangi buyurtma',
            "#{$order->short_code} - {$kind}, {$total} UZS." . ($decide ? ' Ilovaga kirib qabul qiling.' : ''),
            $this->data($order, 'staff_new_order'),
            $this->collapseKey($order),
        );
    }

    /**
     * The money for an order the store took on before it was paid.
     */
    public function forPaidLater(Order $order, string $sum, string $method): PushContent
    {
        return new PushContent(
            "Buyurtma to'landi",
            "#{$order->short_code}: {$sum} UZS {$method} orqali keldi. Mijozdan pul olmang.",
            $this->data($order, 'staff_new_order'),
            $this->collapseKey($order),
        );
    }

    /** News of an order for the store's staff that is not a new order to act on. */
    public function forStore(Order $order, string $title, string $body): PushContent
    {
        return new PushContent($title, $body, $this->data($order, 'staff_new_order'), $this->collapseKey($order));
    }

    /**
     * An order the courier has to take (or that waits for one).
     */
    public function forCourier(Order $order, bool $assigned): PushContent
    {
        return new PushContent(
            $assigned ? 'Buyurtma sizga biriktirildi' : 'Buyurtma tayyor',
            $assigned
                ? "#{$order->short_code} buyurtmani qabul qiling va yo'lga chiqing."
                : "#{$order->short_code} buyurtma tayyor, kuryer biriktirilmagan.",
            $this->data($order, 'courier_tasks'),
            $this->collapseKey($order),
        );
    }

    /** Delivery stage 1: a ready delivery order nobody took for $minutes. */
    public function forReadyWaiting(Order $order, int $minutes): PushContent
    {
        return new PushContent('Tayyor buyurtma kutib qoldi', "#{$order->short_code}: {$minutes} daqiqadan beri hech kim olib ketmadi.", $this->data($order, 'courier_tasks'), $this->collapseKey($order));
    }

    /** Stage 2: RIZQIM's courier was not found: the store brings the order itself. */
    public function forBringItYourself(Order $order): PushContent
    {
        return new PushContent(\App\Domain\Fleet\FleetLine::YOURS_TEXT, "#{$order->short_code}: yetkazish puli sizga qoladi.", $this->data($order, 'courier_tasks'), $this->collapseKey($order));
    }

    public function forRizqimTookIt(Order $order): PushContent
    {
        return new PushContent('RIZQIM kuryeri ovqatni oldi', "#{$order->short_code}: o'zingiz yetkazmang.", $this->data($order, 'courier_tasks'), $this->collapseKey($order));
    }

    /**
     * @return array<string, string>
     */
    protected function data(Order $order, string $type): array
    {
        return [
            'type' => $type,
            'order_uuid' => (string) $order->uuid,
            'status' => $this->status($order),
        ];
    }

    protected function collapseKey(Order $order): string
    {
        return "order-{$order->uuid}";
    }

    protected function status(Order $order): string
    {
        return (string) ($order->status->value ?? $order->status);
    }
}
