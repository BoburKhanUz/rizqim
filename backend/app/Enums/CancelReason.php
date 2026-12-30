<?php

namespace App\Enums;

/**
 * Why an order was cancelled or rejected (orders.cancel_reason). Every cancellation made from now on carries one;
 * rows cancelled before the column existed have none. Only `no_show` counts towards the cash pickup ban
 * (Order::cashPickupBanApplies).
 *
 * Phase 7 (docs/PHASE7_PLAN.md 4, 6): the three `delivery_failed_*` reasons are a delivery that failed at the
 * customer's door. They are not in the lists staff choose from (staffCases): OrderStatusService takes them only for a
 * delivery order that is on its way, in a store with the `courier_app` flag, and then restores no stock (restocks()):
 * the food left the kitchen and does not come back.
 */
enum CancelReason: string
{
    case CUSTOMER_REQUEST = 'customer_request';
    case NO_SHOW = 'no_show';
    case OUT_OF_STOCK = 'out_of_stock';
    case STORE_CLOSED = 'store_closed';
    case COURIER_UNAVAILABLE = 'courier_unavailable';
    case PAYMENT_TIMEOUT = 'payment_timeout';
    case OTHER = 'other';
    case DELIVERY_FAILED_ABSENT = 'delivery_failed_absent';
    case DELIVERY_FAILED_REFUSED = 'delivery_failed_refused';
    case DELIVERY_FAILED_ADDRESS = 'delivery_failed_address';

    /**
     * Staff-facing label (Telegram buttons and cards, admin panel).
     */
    public function label(): string
    {
        return match ($this) {
            self::CUSTOMER_REQUEST => "Mijoz so'rovi",
            self::NO_SHOW => 'Mijoz kelmadi',
            self::OUT_OF_STOCK => 'Mahsulot qolmagan',
            self::STORE_CLOSED => "Restoran yopiq",
            self::COURIER_UNAVAILABLE => "Kuryer yo'q",
            self::PAYMENT_TIMEOUT => "To'lov muddati o'tdi",
            self::OTHER => 'Boshqa sabab',
            self::DELIVERY_FAILED_ABSENT => 'Yetkazib bo\'lmadi: mijoz topilmadi',
            self::DELIVERY_FAILED_REFUSED => 'Yetkazib bo\'lmadi: mijoz olmadi',
            self::DELIVERY_FAILED_ADDRESS => "Yetkazib bo'lmadi: manzil noto'g'ri",
        };
    }

    /**
     * The reason as the customer reads it in their cancellation message.
     */
    public function customerLabel(): string
    {
        return match ($this) {
            self::CUSTOMER_REQUEST => "Sizning so'rovingizga ko'ra",
            self::NO_SHOW => 'Buyurtma olib ketilmadi',
            self::OUT_OF_STOCK => 'Mahsulot qolmagan',
            self::STORE_CLOSED => "Restoran hozir ishlamayapti",
            self::COURIER_UNAVAILABLE => "Bo'sh kuryer topilmadi",
            self::PAYMENT_TIMEOUT => "To'lov belgilangan vaqtda amalga oshirilmadi",
            self::OTHER => 'Boshqa sabab',
            self::DELIVERY_FAILED_ABSENT => "Kuryer sizni topa olmadi",
            self::DELIVERY_FAILED_REFUSED => 'Buyurtma qabul qilinmadi',
            self::DELIVERY_FAILED_ADDRESS => "Manzil topilmadi",
        };
    }

    /**
     * Reasons staff (owner, manager, super admin) choose from on the order screens and the Telegram buttons;
     * payment_timeout is the system's own, the delivery failures are given through the courier flow only.
     *
     * @return list<self>
     */
    public static function staffCases(): array
    {
        return array_values(array_filter(self::cases(), fn (self $reason) => $reason !== self::PAYMENT_TIMEOUT && !$reason->isDeliveryFailure()));
    }

    /**
     * Phase 7: the delivery failed at the door (nobody there, the customer refused, a wrong address).
     */
    public function isDeliveryFailure(): bool
    {
        return in_array($this, self::deliveryFailures(), true);
    }

    /**
     * @return list<self>
     */
    public static function deliveryFailures(): array
    {
        return [self::DELIVERY_FAILED_ABSENT, self::DELIVERY_FAILED_REFUSED, self::DELIVERY_FAILED_ADDRESS];
    }

    /**
     * Whether a cancellation for this reason gives the order's lines back to the stock. Not a failed delivery
     * (`no_restock`): the food was cooked and carried out, it is waste (the cancellation records it).
     */
    public function restocks(): bool
    {
        return !$this->isDeliveryFailure();
    }

    /**
     * Whether the reason may be given for cancelling an order of this type that is in $from. "No show" only for a pickup
     * order the store already accepted (accepted, preparing, ready): the cash pickup ban counts it, so staff must not be
     * able to give it for an order the customer could not have collected yet. A failed delivery only for a delivery
     * order that left with a courier (on_the_way, or the older delivery).
     */
    public function appliesTo(OrderType|string|null $orderType, OrderStatus $from): bool
    {
        $type = $orderType instanceof OrderType ? $orderType : OrderType::tryFrom((string) $orderType);

        if ($this->isDeliveryFailure()) {
            return $type === OrderType::DELIVERY && in_array($from, [OrderStatus::ON_THE_WAY, OrderStatus::DELIVERY], true);
        }
        if ($this !== self::NO_SHOW) {
            return true;
        }

        return $type === OrderType::PICKUP
            && in_array($from, [OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY], true);
    }

    /**
     * @return array<string, string> value => staff label of the reasons staff may give for cancelling this order now
     */
    public static function staffOptionsFor(OrderType|string|null $orderType, OrderStatus $from): array
    {
        return array_filter(self::staffOptions(), fn (string $value) => self::from($value)->appliesTo($orderType, $from), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @return list<string>
     */
    public static function staffValues(): array
    {
        return array_map(fn (self $reason) => $reason->value, self::staffCases());
    }

    /**
     * @return array<string, string> value => staff label, for select inputs
     */
    public static function staffOptions(): array
    {
        $options = [];
        foreach (self::staffCases() as $reason) {
            $options[$reason->value] = $reason->label();
        }

        return $options;
    }
}
