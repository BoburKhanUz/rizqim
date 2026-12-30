<?php

namespace App\Services\Notifications;

use App\Domain\Pos\Takeaway\ScheduledPickup;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\Admin\Orders\OrderSla;
use App\Services\Order\PaymentWindow;

/**
 * The lines of a store's order card (Telegram) that say what must be known before anybody cooks: whether an online
 * order is paid, and for when a later pickup is. Plain words, no markup of anybody's text; each ends with a line break, none: an empty string.
 */
final class OrderCardLines
{
    public static function of(Order $order): string
    {
        return self::payment($order) . self::laterPickup($order);
    }

    /**
     * A pickup for later: for when, and when to start cooking.
     */
    private static function laterPickup(Order $order): string
    {
        $when = ScheduledPickup::say($order);
        if ($when === null) {
            return '';
        }
        $cook = ScheduledPickup::sayKitchen($order);

        return "🕔 Keyinroq olib ketadi: {$when}\n" . ($cook !== null ? "👨‍🍳 Tayyorlashni {$cook} boshlang\n" : '');
    }

    private static function payment(Order $order): string
    {
        $method = (string) $order->payment_method;
        if (!in_array($method, OrderSla::onlineMethods(), true) || in_array($order->status, [OrderStatus::CANCELED, OrderStatus::REJECTED, OrderStatus::REFUNDED], true)) {
            return '';
        }

        return match (true) {
            OrderSla::paidOnline($order) => "💳 To'langan (" . ucfirst($method) . ")\n"
                . self::whyItIsYours($order),
            OrderSla::awaitsPayment($order) => "⏳ To'lov kutilmoqda (" . ucfirst($method) . ")\n",
            default => "❗️ To'lanmagan (" . ucfirst($method) . ")\n",
        };
    }

    /** Paid, and still not accepted by its payment (PaymentWindow): why the store is asked. */
    private static function whyItIsYours(Order $order): string
    {
        if ($order->status !== OrderStatus::NEW || $order->store_decides_from === null) {
            return '';
        }

        return (PaymentWindow::pickupMissed($order) ? "⏰ Olib ketish vaqti o'tgandan keyin to'landi" : "🌙 Restoran yopilgandan keyin to'landi")
            . ": qabul qilish yoki rad etish sizga bog'liq\n";
    }
}
