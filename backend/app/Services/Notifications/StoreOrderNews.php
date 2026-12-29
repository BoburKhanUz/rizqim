<?php

namespace App\Services\Notifications;

use App\Enums\NotificationType;
use App\Enums\OrderStatus;
use App\Events\Broadcast\OrderCreatedBroadcast;
use App\Listeners\SendStaffNewOrderPush;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\User;
use App\Services\Admin\Orders\OrderSla;
use App\Services\Order\PaymentWindow;
use App\Services\Push\OrderPushMessages;
use App\Services\Telegram\TelegramMessenger;
use App\Services\Telegram\TelegramText;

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
     * The money for an order the store took on while it was unpaid: to those its card goes to, so that nobody asks the
     * customer for it again.
     */
    public function paidLater(Order $order): void
    {
        $sum = number_format((float) $order->total_price, 0, '.', ' ');
        $method = ucfirst((string) $order->payment_method);

        rescue(function () use ($order, $sum, $method) {
            if (!$this->telegram->isConfigured()) {
                return;
            }
            foreach ($this->cards->orderCardChatIds($order) as $chatId) {
                $text = TelegramText::markdown("💳 *#{code} to'landi*\n\n{sum} UZS {method} orqali keldi. Mijozdan pul olmang.", ['code' => $order->short_code, 'sum' => $sum, 'method' => $method]);
                $this->telegram->sendMessage($chatId, (string) $text, $text->options());
            }
        });
        rescue(function () use ($order, $sum, $method) {
            foreach (SendStaffNewOrderPush::staffOf($order) as $person) {
                $this->router->send($person, new NotificationMessage(
                    NotificationType::STAFF_NEW_ORDER,
                    push: $this->pushMessages->forPaidLater($order, $sum, $method),
                ));
            }
        });
    }

    /**
     * To the customer who paid while the store was closed: the money has come, the store has not said yes. Nothing else is
     * sent, for the order's status has not changed.
     */
    public function customerWaits(Order $order): void
    {
        rescue(function () use ($order) {
            if ($order->user === null) {
                return;
            }
            $opens = PaymentWindow::opensAt($order);
            $wait = $opens !== null
                ? "Do'kon hozir yopiq, {$opens} da ochiladi. O'shanda buyurtmani tasdiqlaydi yoki bekor qiladi. Bekor qilsa, pulingiz qaytariladi."
                : "Do'kon hozir yopiq. Buyurtmani tez orada tasdiqlaydi yoki bekor qiladi. Bekor qilsa, pulingiz qaytariladi.";
            $button = $this->telegram->webAppButton('📱 Buyurtmani ko\'rish (Ilova)');
            $text = TelegramText::markdown("💳 *To'lovingiz keldi*\n🆔 ID: #{code}\n🏪 {wait}", ['code' => $order->short_code, 'wait' => $wait]);

            $this->router->send($order->user, new NotificationMessage(
                NotificationType::ORDER_UPDATES,
                telegram: $order->user->telegram_id && $this->telegram->isConfigured()
                    ? new TelegramContent((string) $text, $text->options($button ? ['reply_markup' => ['inline_keyboard' => [[$button]]]] : []))
                    : null,
                push: $this->pushMessages->forCustomerWaiting($order, $wait),
            ));
        });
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
