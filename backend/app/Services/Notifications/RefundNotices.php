<?php

namespace App\Services\Notifications;

use App\Enums\NotificationType;
use App\Models\Order;
use App\Models\OrderRefundRequest;
use App\Models\Payment;
use App\Services\Admin\Orders\RefundRequestService;
use App\Services\Payment\StoreOwnRefund;
use App\Services\Push\PushContent;
use App\Services\Telegram\TelegramMessenger;
use App\Support\Money;
use Closure;
use Throwable;

/**
 * L wave: who hears that money goes back to a customer. A refund request approved by RIZQIM: the store and the customer,
 * each with the sum and who gives it (the store in cash or from its own account, RIZQIM, or the keshbek balance). Money
 * recorded as given back by hand: the customer. A refund Paylov could not make: whoever gives it now, and the customer. Called after the change is saved; nothing here ever fails it.
 */
class RefundNotices
{
    /** NotificationLog types of the store's feed, worded by NotificationFeedService */
    public const STORE_CASH = 'refund_store_cash';

    public const STORE_ACCOUNT = 'refund_store_account';

    public const STORE_INFO = 'refund_store_info';

    /** L review: it is on the customer's keshbek balance already */
    public const STORE_BALANCE = 'refund_store_balance';

    /** L review: Paylov gives it back from the store's own account by itself; it could not, the store does it by hand */
    public const STORE_PAYLOV = 'refund_store_paylov';

    public const STORE_PAYLOV_FAILED = 'refund_store_paylov_failed';

    /** ... and of the customer's */
    public const PROMISED = 'refund_promised';

    public const RETURNED = 'refund_returned';

    /** L review: given back to the keshbek balance, at once */
    public const TO_BALANCE = 'refund_to_balance';

    public function __construct(
        private readonly StoreNotices $store,
        private readonly NotificationRouter $router,
        private readonly TelegramMessenger $telegram,
    ) {}

    public function approved(OrderRefundRequest $request): void
    {
        $this->quietly(function () use ($request) {
            $order = $request->order;
            $execution = $request->execution ?? [];
            if ($order === null) {
                return;
            }
            $manual = Money::of((string) ($execution['manual_amount'] ?? '0'));
            $automatic = Money::of((string) ($execution['automatic_amount'] ?? '0'));
            $by = $manual->isPositive() ? ($execution['refund_by'] ?? null) : null;
            $byProvider = ($execution['provider_refund'] ?? null) === 'paylov';

            // What it is for, when it is not the food: the store knows its sale stands
            $for = $request->kind === OrderRefundRequest::KIND_DELIVERY_FEE && ($execution['mode'] ?? null) !== 'order_refunded' ? 'Yetkazish haqi uchun: ' : '';

            $this->tellStore($order, $manual, $automatic, $by, $byProvider, $for);
            // The whole order refunded: its status has its own message to the customer, with the same words
            if (($execution['mode'] ?? null) !== 'order_refunded') {
                $this->tellCustomer($order, $manual, $automatic, $by, $byProvider, $for);
            }
        });
    }

    /**
     * L review, D3: Paylov refused for good to give a payment back (PaylovPayments::refund), so it goes back by hand: the
     * store hears it when the money is on its own account (RIZQIM's staff read their own on "Bugun"), and the customer who
     * gives it now. Called once a payment, by the change that flagged it.
     */
    public function paylovFailed(Payment $payment): void
    {
        $this->quietly(function () use ($payment) {
            $order = $payment->order;
            if ($order === null) {
                return;
            }
            $amount = Money::of($payment->amount);
            $by = StoreOwnRefund::refundBy($order, $payment);
            if ($by === StoreOwnRefund::REFUND_BY) {
                $this->store($order, self::STORE_PAYLOV_FAILED, 'Mijozga pul qaytaring', 'Paylov pulni avtomatik qaytara olmadi. Mijozga ' . RefundRequestService::uzs($amount)
                    . "ni o'z Paylov kabinetingizdan qaytaring: bu pul RIZQIM'da emas. Qaytargach, RIZQIM'ga xabar bering.");
            }
            $text = 'Paylov pulni avtomatik qaytara olmadi. ' . $this->byHand($order, $amount, $by);
            $this->customer($order, self::PROMISED, 'Pul qaytariladi', "💸 Pul qaytariladi\nBuyurtma #{$order->short_code}\n\n{$text}", $text);
        });
    }

    /** @param  string|null  $by  StoreOwnRefund's code; null: RIZQIM gave it back */
    public function returned(Order $order, Money $amount, ?string $by): void
    {
        $who = match ($by) {
            StoreOwnRefund::REFUND_BY_CASH => 'Ovqatxona pulingizni naqd qaytardi',
            StoreOwnRefund::REFUND_BY => 'Ovqatxona pulingizni qaytardi',
            default => 'RIZQIM pulingizni qaytardi',
        };
        $sum = RefundRequestService::uzs($amount);
        $this->customer($order, self::RETURNED, 'Pul qaytarildi', "✅ {$who}\nBuyurtma #{$order->short_code}\nSumma: {$sum}\n\n"
            . "Pulni olmagan bo'lsangiz, shikoyat yuboring: Profil → Shikoyatlar.", "{$who}: {$sum}. Olmagan bo'lsangiz, shikoyat yuboring.");
    }

    private function tellStore(Order $order, Money $manual, Money $automatic, ?string $by, bool $byProvider, string $for): void
    {
        $sum = RefundRequestService::uzs($manual->isPositive() ? $manual : $automatic);
        [$type, $title, $text] = match (true) {
            $by === StoreOwnRefund::REFUND_BY_CASH => [self::STORE_CASH, 'Mijozga naqd pul qaytaring',
                "Mijozga {$sum} naqd qaytaring. Kassada: Smena → «Mijozga qaytariladigan pul». Kassangiz bo'lmasa, pulni bergach hamkor panelida shu buyurtmani ochib «Pul qaytarildi» deb belgilang."],
            $by === StoreOwnRefund::REFUND_BY => [self::STORE_ACCOUNT, 'Mijozga pul qaytaring',
                "Mijozga {$sum}ni o'z to'lov hisobingizdan qaytaring: bu pul RIZQIM'da emas. Qaytargach, RIZQIM'ga xabar bering."],
            $byProvider && StoreOwnRefund::isStoreOwned($order) => [self::STORE_PAYLOV, 'Mijozga pul qaytariladi',
                "Mijozga {$sum} o'z Paylov hisobingizdan avtomatik qaytariladi, sizdan hech narsa kerak emas."],
            !$byProvider && !$manual->isPositive() => [self::STORE_BALANCE, 'Mijozga pul qaytarildi', "{$sum} mijozning keshbek balansiga qaytarildi, sizdan hech narsa kerak emas."],
            default => [self::STORE_INFO, 'Mijozga pul qaytariladi', "Mijozga {$sum} qaytariladi. Pulni RIZQIM qaytaradi, sizdan hech narsa kerak emas."],
        };
        $this->store($order, $type, $title, $for . $text);
    }

    private function store(Order $order, string $type, string $title, string $text): void
    {
        $this->store->send($order, "💸 {$title}\nBuyurtma #{$order->short_code}\n\n{$text}", new PushContent($title, "#{$order->short_code}: {$text}", $this->data($order), "refund-{$order->uuid}"), $type);
    }

    private function tellCustomer(Order $order, Money $manual, Money $automatic, ?string $by, bool $byProvider, string $for): void
    {
        $lines = [];
        if ($automatic->isPositive()) {
            $lines[] = RefundRequestService::uzs($automatic) . match (true) {
                $byProvider && StoreOwnRefund::isStoreOwned($order) => " ovqatxonaning Paylov hisobidan to'lagan kartangizga qaytariladi.",
                $byProvider => " to'lagan kartangizga qaytariladi.",
                default => ' keshbek balansingizga qaytarildi.',
            };
        }
        if ($manual->isPositive()) {
            $lines[] = $this->byHand($order, $manual, $by);
        }
        $text = $for . implode("\n", $lines);
        $this->customer($order, $manual->isPositive() || $byProvider ? self::PROMISED : self::TO_BALANCE, 'Pul qaytarish tasdiqlandi', "💸 Pul qaytarish tasdiqlandi\nBuyurtma #{$order->short_code}\n\n{$text}", $text);
    }

    /** Who gives the customer this sum by hand, and what they do for it. */
    private function byHand(Order $order, Money $amount, ?string $by): string
    {
        $sum = RefundRequestService::uzs($amount);

        return match ($by) {
            StoreOwnRefund::REFUND_BY_CASH => "{$sum}ni ovqatxona naqd qaytaradi: " . CustomerRefundWords::askForCash($order),
            StoreOwnRefund::REFUND_BY => "{$sum}ni ovqatxona o'z to'lov hisobidan qaytaradi.",
            default => "{$sum}ni RIZQIM to'lagan usulingizga qaytaradi.",
        };
    }

    /** The feed's row of a wholly refunded order, whose status has its own message to the customer. */
    public static function keepWhole(Order $order): void
    {
        if ($order->user !== null) {
            StoreNotices::keep((int) $order->user_id, (int) $order->id, match (true) {
                !CustomerRefundWords::isBack($order) => self::PROMISED,
                $order->payment_method === 'keshbek' => self::TO_BALANCE,
                default => self::RETURNED,
            });
        }
    }

    private function customer(Order $order, string $type, string $title, string $telegram, string $push): void
    {
        $this->quietly(function () use ($order, $type, $title, $telegram, $push) {
            $user = $order->user;
            if ($user === null) {
                return;
            }
            $button = $this->telegram->webAppButton("Buyurtmani ko'rish", '/orders');
            $this->router->send($user, new NotificationMessage(
                NotificationType::ORDER_UPDATES,
                telegram: new TelegramContent($telegram, ['reply_markup' => $button !== null ? ['inline_keyboard' => [[$button]]] : []]),
                push: new PushContent($title, "#{$order->short_code}: {$push}", $this->data($order), "refund-{$order->uuid}"),
            ));
            StoreNotices::keep((int) $user->id, (int) $order->id, $type);
        });
    }

    /** @return array<string, string> the push opens the order */
    private function data(Order $order): array
    {
        return ['type' => 'order_updates', 'order_uuid' => (string) $order->uuid];
    }

    private function quietly(Closure $tell): void
    {
        try {
            $tell();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
