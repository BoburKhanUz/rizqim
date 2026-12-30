<?php

namespace App\Services\Notifications;

use App\Enums\NotificationType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\Broadcast\OrderCreatedBroadcast;
use App\Listeners\SendStaffNewOrderPush;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\User;
use App\Services\Admin\Orders\OrderSla;
use App\Services\Order\PaymentWindow;
use App\Services\Payment\RefundPlan;
use App\Services\Payment\StoreOwnRefund;
use App\Services\Push\OrderPushMessages;
use App\Services\Push\PushContent;
use App\Services\Telegram\TelegramMessenger;
use App\Services\Telegram\TelegramText;
use App\Support\StoreTimezone;

/**
 * What the store hears of an online order that is paid after the checkout (Click, Payme, Paylov). Until its payment such
 * an order is not the store's work (OrderSla::awaitsPayment): the checkout tells the store nothing of it, whoever listens
 * (the Telegram card, the managers' message, the push, the alarm, the feed, the live hint) asks that first. Paid, the
 * store hears here of one new order; paid when the store has it already (accepted by an app or a person before the
 * payment was asked for), only that the money has come.
 *
 * A failure here is reported and never reaches the payment.
 */
class StoreOrderNews
{
    public function __construct(
        private readonly TelegramNotificationService $cards,
        private readonly OrderAlertService $alerts,
        private readonly SendStaffNewOrderPush $push,
        private readonly NotificationRouter $router,
        private readonly OrderPushMessages $pushMessages,
        private readonly TelegramMessenger $telegram,
    ) {}

    /**
     * The order is the store's now: accepted by its payment, or still new and paid (the store decides).
     */
    public function arrived(Order $order): void
    {
        rescue(fn () => self::remember($order));
        rescue(fn () => $this->cards->sendOrderCreated($order));
        if ($order->status === OrderStatus::NEW) {
            // "Ilovaga kirib qabul qiling" and the live hint: nothing else said anything of an order that has not moved
            rescue(fn () => $this->alerts->newOrder($order));
            rescue(fn () => event(new OrderCreatedBroadcast($order)));
        }
        rescue(fn () => $this->push->tell($order)); // the alarm first, then the push
    }

    /**
     * The store has opened, and an order that was paid after its closing still waits for its answer: the card once more,
     * the alarm and the push, as of a new order.
     */
    public function stillWaits(Order $order): void
    {
        rescue(fn () => $this->cards->sendOrderWaits($order));
        rescue(fn () => $this->push->tell($order));
    }

    /**
     * The money for an order the store took on while it was unpaid: to those its card goes to, so that nobody asks the
     * customer for it again.
     */
    public function paidLater(Order $order): void
    {
        $sum = number_format((float) $order->total_price, 0, '.', ' ');
        $method = ucfirst((string) $order->payment_method);
        $this->toTheStore(
            $order,
            TelegramText::markdown("💳 *#{code} to'landi*\n\n{sum} so'm {method} orqali keldi. Mijozdan pul olmang.", ['code' => $order->short_code, 'sum' => $sum, 'method' => $method]),
            $this->pushMessages->forPaidLater($order, $sum, $method),
        );
    }

    /**
     * The provider gave the money back while the order waited for the store's answer, and the order is over: to those its
     * card went to. The customer hears of the cancellation itself.
     */
    public function moneyWentBack(Order $order): void
    {
        $method = ucfirst((string) $order->payment_method);
        $this->toTheStore(
            $order,
            TelegramText::markdown("❌ *Buyurtma bekor bo'ldi #{code}*\n\n↩️ {method} pulni mijozga qaytardi ({sum} so'm). Tayyorlamang.", [
                'code' => $order->short_code, 'method' => $method, 'sum' => number_format((float) $order->total_price, 0, '.', ' '),
            ]),
            $this->pushMessages->forStore($order, "Buyurtma bekor bo'ldi", "#{$order->short_code}: {$method} pulni mijozga qaytardi. Tayyorlamang."),
        );
    }

    /**
     * The customer cancelled an order the store was told of. One that was paid and waited for the store's answer: the
     * card says who gives the money back, and the phones hear of it too.
     */
    public function customerCancelled(Order $order): void
    {
        $paid = $order->store_decides_from !== null && in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::REFUNDED], true);
        rescue(fn () => $this->cards->sendCustomerCancelled($order, $paid ? self::whoGivesBack($order) : null));
        if ($paid) {
            rescue(fn () => $this->pushToStaff($order, $this->pushMessages->forStore($order, 'Mijoz bekor qildi', "#{$order->short_code}: tayyorlamang. " . self::whoGivesBack($order))));
        }
    }

    private static function whoGivesBack(Order $order): string
    {
        $method = ucfirst((string) $order->payment_method);

        return match (true) {
            CustomerRefundWords::isBack($order) => "{$method} orqali to'langan pul mijozga qaytarildi.",
            RefundPlan::read($order)->provider->isNotEmpty() => "{$method} orqali to'langan pul mijozga o'zi qaytadi.",
            StoreOwnRefund::isStoreOwned($order) => "{$method} orqali hisobingizga tushgan pulni mijozga o'zingiz qaytaring.",
            default => "{$method} orqali to'langan pulni platforma qaytaradi.",
        };
    }

    private function toTheStore(Order $order, TelegramText $text, PushContent $push): void
    {
        rescue(function () use ($order, $text) {
            foreach ($this->telegram->isConfigured() ? $this->cards->orderCardChatIds($order) : [] as $chatId) {
                rescue(fn () => $this->telegram->sendMessage($chatId, (string) $text, $text->options()));
            }
        });
        rescue(fn () => $this->pushToStaff($order, $push));
    }

    private function pushToStaff(Order $order, PushContent $push): void
    {
        foreach (SendStaffNewOrderPush::staffOf($order) as $person) {
            $this->router->send($person, new NotificationMessage(NotificationType::STAFF_NEW_ORDER, push: $push));
        }
    }

    /**
     * To the customer whose payment came too late to accept the order (PaymentWindow): the money has come, the store has
     * not said yes. Nothing else is sent, for the order's status has not changed.
     */
    public function customerWaits(Order $order): void
    {
        rescue(function () use ($order) {
            if ($order->user === null) {
                return;
            }
            $wait = self::whyItWaits($order) . ' Bekor qilsa, pulingiz qaytariladi.';
            $button = $this->telegram->webAppButton('📱 Buyurtmani ko\'rish (Ilova)');
            $text = TelegramText::markdown("💳 *To'lovingiz keldi*\n🔢 Raqami: #{code}\n🏪 {wait}", ['code' => $order->short_code, 'wait' => $wait]);

            $this->router->send($order->user, new NotificationMessage(
                NotificationType::ORDER_UPDATES,
                telegram: $order->user->telegram_id && $this->telegram->isConfigured()
                    ? new TelegramContent((string) $text, $text->options($button ? ['reply_markup' => ['inline_keyboard' => [[$button]]]] : []))
                    : null,
                push: $this->pushMessages->forCustomerWaiting($order, $wait),
            ));
        });
    }

    private static function whyItWaits(Order $order): string
    {
        $opens = PaymentWindow::opensAt($order);

        return match (true) {
            $opens !== null => "Restoran hozir yopiq, {$opens} da ochiladi. O'shanda buyurtmani tasdiqlaydi yoki bekor qiladi.",
            PaymentWindow::pickupMissed($order) && !PaymentWindow::isClosed($order) => "Olib ketish vaqti ({$order->pickup_at?->copy()->setTimezone(StoreTimezone::of($order->store))->format('H:i')}) o'tib ketdi. Restoran buyurtmani tez orada tasdiqlaydi yoki bekor qiladi.",
            default => "Restoran hozir yopiq. Buyurtmani tez orada tasdiqlaydi yoki bekor qiladi.",
        };
    }

    /**
     * The feed rows of a new order for the store's owners and managers.
     */
    public static function remember(Order $order): void
    {
        if (OrderSla::awaitsPayment($order)) {
            return;
        }
        foreach (User::where('store_id', $order->store_id)->whereIn('role', ['owner', 'manager'])->get(['id']) as $person) {
            NotificationLog::create([
                'user_id' => $person->id,
                'order_id' => $order->id,
                'type' => 'new_order',
                'status' => 'sent',
                'sent_at' => now(),
            ]);
        }
    }
}
