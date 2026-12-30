<?php

namespace App\Services\Notifications;

use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Notify\CourierCards;
use App\Domain\Delivery\Geometry;
use App\Domain\Delivery\SelfDelivery;
use App\Domain\Fleet\FleetLine;
use App\Enums\NotificationType;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Order;
use App\Models\User;
use App\Services\Admin\Orders\OrderSla;
use App\Services\Push\OrderPushMessages;
use App\Services\Push\PushContent;
use App\Services\Telegram\TelegramMessenger;
use App\Services\Telegram\TelegramText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Telegram alerts to staff about orders: new order and ready (sent by the Mini App's endpoints) and the courier's
 * assignment (sent by the SendCourierAssignedAlert listener, whichever way the courier was assigned). Each one is
 * queued with its NotificationLog type, so the recipient's in-app notification feed shows it as well. The customer
 * hears about every transition from the OrderStatusUpdated/OrderCancelled listeners instead.
 */
class OrderAlertService
{
    public function __construct(
        protected TelegramMessenger $telegram,
        protected NotificationRouter $router,
        protected OrderPushMessages $pushMessages,
    ) {}

    /**
     * The managers of the order's branch (store-wide managers for an order without a branch).
     */
    public function newOrder(Order $order): void
    {
        try {
            if (OrderSla::awaitsPayment($order)) {
                return; // the store hears of it when it is paid (StoreOrderNews)
            }
            if (!$this->telegram->isConfigured()) {
                return;
            }

            $managers = $this->router->withoutBlocked(User::where('store_id', $order->store_id)
                ->where('role', UserRole::MANAGER->value)
                ->where('branch_id', $order->branch_id))
                ->get();

            foreach ($managers as $manager) {
                if ($manager->telegram_id) {
                    $typeText = $order->type === 'delivery' ? 'ETKAZIB BERISH' : 'OLIB KETISH';
                    $text = TelegramText::markdown("🔔 *Yangi buyurtma keldi!*\n\n"
                        . "🔢 *Buyurtma raqami:* #{code}\n"
                        . "📍 *Buyurtma turi:* {type}\n"
                        . "💰 *Jami Summa:* {total} so'm\n\n"
                        . "Ilovaga kirib qabul qiling.", ['code' => $order->short_code, 'type' => $typeText, 'total' => $this->sum($order)]);
                    // One manager who cannot be told does not keep it from the next
                    rescue(fn () => $this->send($manager, NotificationType::STAFF_NEW_ORDER, $text, $order->id, 'telegram_manager_new_order'));
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Whoever has to act next after the order reached $status. Delivery stage 1, in a store with `self_delivery`: a ready
     * order without a courier goes to the couriers who may take one now (on shift, with the courier app), else to the
     * managers and the owner, who may carry it themselves. $except: whoever pressed it and has its card in front of them.
     */
    public function statusChanged(Order $order, string $status, ?int $except = null): void
    {
        try {
            if ($status === 'ready' && FleetLine::isWithRizqim($order)) {
                return; // RIZQIM brings it: should nobody come, bringItYourself()
            }
            // READY -> notify branch manager OR courier. P2-33: only a delivery order needs a courier (a pickup or hall
            // order is handed over at the counter: the customer hears from SendCustomerStatusAlert)
            if ($status === 'ready' && $order->order_type === OrderType::DELIVERY) {
                [$displayAddress, $keyboard] = $this->addressAndKeyboard($order);

                // If a courier is assigned, notify that specific courier
                if ($order->courier_id && $order->courier && $this->router->reachable($order->courier)) {
                    $text = TelegramText::markdown("📦 *Buyurtma tayyor!*\n\n"
                        . "🔢 *Buyurtma raqami:* #{code}\n"
                        . "📍 *Manzil:* {address}\n"
                        . "Yetkazib berishni boshlashingiz mumkin.", ['code' => $order->short_code, 'address' => $displayAddress]);
                    $this->send($order->courier, NotificationType::COURIER_TASKS, $text, $order->id, 'telegram_courier_ready', $keyboard, $this->pushMessages->forCourier($order, assigned: false), CourierCards::remembered($order, $order->courier));
                } else {
                    // Otherwise notify all couriers in this branch
                    $self = SelfDelivery::on((int) $order->store_id);
                    $couriers = $this->router->onlyReachable(User::where('store_id', $order->store_id)
                        ->where('role', UserRole::COURIER->value)
                        ->where('branch_id', $order->branch_id)
                        ->when($self && Features::enabledInRequest(Features::COURIER_APP, (int) $order->store_id), fn (Builder $query) => $query
                            ->whereIn('id', CourierShift::query()->select('courier_id')->where('store_id', $order->store_id)->takesOrders())))
                        ->get();
                    if ($couriers->isNotEmpty()) {
                        // Wave X round 2 (R4): none of them is the order's courier yet, and the API shows a courier only
                        // their own deliveries: the area, never the address, the map point or the customer. The one who
                        // gets the order reads the full address in the assignment message and in the app
                        $area = $this->roughArea($order);
                        foreach ($couriers as $courier) {
                            $text = TelegramText::markdown("🔔 *Tayyor buyurtma bor, kuryeri yo'q*\n\n🔢 *Buyurtma raqami:* #{code}\n", ['code' => $order->short_code]);
                            if ($area !== null) {
                                $text->say("📍 *Hudud:* {area}\n", ['area' => $area]);
                            }
                            $text->say("Olib ketmoqchi bo'lsangiz, menejerga ayting: u sizga biriktiradi.");
                            $this->send($courier, NotificationType::COURIER_TASKS, $text, $order->id, 'telegram_branch_couriers_ready', [], $this->pushMessages->forCourier($order, assigned: false));
                        }
                    } elseif ($self) {
                        $text = TelegramText::markdown("📦 *Buyurtma tayyor!*\n\n"
                            . "🔢 *Buyurtma raqami:* #{code}\n"
                            . "📍 *Manzil:* {address}\n"
                            . "Bo'sh kuryer yo'q: kim olib ketsa, \"Yo'lga chiqdi\"ni bossin.", ['code' => $order->short_code, 'address' => $displayAddress]);
                        $this->toWhoMayCarry($order, $text, $this->pushMessages->forCourier($order, assigned: false), $except);
                    } else {
                        // Fallback: if no couriers are registered, notify managers/owners as they act as couriers
                        $managers = $this->router->onlyReachable(User::where('store_id', $order->store_id)
                            ->where('role', UserRole::MANAGER->value))
                            ->get();

                        $fallback = $managers->isNotEmpty() ? $managers : $this->router->onlyReachable(User::where('store_id', $order->store_id)
                            ->where('role', UserRole::OWNER->value))
                            ->get();

                        foreach ($fallback as $staff) {
                            $text = TelegramText::markdown("📦 *Buyurtma tayyor! (Kuryer yo'qligi sababli sizga yuborildi)*\n\n"
                                . "🔢 *Buyurtma raqami:* #{code}\n"
                                . "📍 *Manzil:* {address}\n"
                                . "Yetkazib berishni boshlashingiz mumkin.", ['code' => $order->short_code, 'address' => $displayAddress]);
                            $this->send($staff, NotificationType::COURIER_TASKS, $text, $order->id, 'telegram_courier_ready', $keyboard, $this->pushMessages->forCourier($order, assigned: false));
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            Log::error("Failed to send telegram notification flow: " . $e->getMessage());
        }
    }

    /**
     * Delivery stage 1 (docs/PHASE8_COURIERS_PLAN.md 4.3): a ready order that nobody took for $minutes: to the managers and
     * the owner, once (ReadyWaitingJob).
     */
    public function readyWaits(Order $order, int $minutes): void
    {
        [$displayAddress] = $this->addressAndKeyboard($order);
        $text = TelegramText::markdown("⏰ *Tayyor buyurtma kutib qoldi!*\n\n"
            . "🔢 *Buyurtma raqami:* #{code}\n"
            . "📍 *Manzil:* {address}\n"
            . "{minutes} daqiqadan beri uni hech kim olib ketmadi.", ['code' => $order->short_code, 'address' => $displayAddress, 'minutes' => (string) $minutes]);
        $this->toWhoMayCarry($order, $text, $this->pushMessages->forReadyWaiting($order, $minutes));
    }

    /** Stage 2: RIZQIM has nobody for the order, or whoever had accepted it did not come (App\Domain\Fleet\Chain\StoreItself). Once. */
    public function bringItYourself(Order $order): void
    {
        [$displayAddress] = $this->addressAndKeyboard($order);
        $text = TelegramText::markdown("🚚 *{news}!*\n\n"
            . "🔢 *Buyurtma raqami:* #{code}\n"
            . "📍 *Manzil:* {address}\n", ['news' => FleetLine::YOURS_TEXT, 'code' => $order->short_code, 'address' => $displayAddress]);
        if (filled($order->user?->phone)) {
            $text->say("📞 *Telefon:* {phone}\n", ['phone' => (string) $order->user->phone]);
        }
        $text->say("Yetkazish puli sizga qoladi.");
        $this->toWhoMayCarry($order, $text, $this->pushMessages->forBringItYourself($order), withButton: $order->status === OrderStatus::READY);
    }

    /** They were told to bring it themselves, and a RIZQIM courier had taken the food before that (FleetAssignments::takeAgain). Once. */
    public function rizqimTookIt(Order $order): void
    {
        $courier = User::query()->find($order->courier_id);
        $text = TelegramText::markdown("🛵 *RIZQIM kuryeri ovqatni oldi, o'zingiz yetkazmang.*\n\n"
            . "🔢 *Buyurtma raqami:* #{code}\n"
            . "👤 *Kuryer:* {courier}", ['code' => $order->short_code, 'courier' => implode(', ', array_filter([$courier?->name, $courier?->phone]))]);
        $this->toWhoMayCarry($order, $text, $this->pushMessages->forRizqimTookIt($order), withButton: false);
    }

    /** The managers who may act on the order and the owners, each with "Yo'lga chiqdi" under the message. */
    private function toWhoMayCarry(Order $order, TelegramText $text, PushContent $push, ?int $except = null, bool $withButton = true): void
    {
        /** @var Collection<int, User> $staff */
        $staff = $this->router->onlyReachable(User::query()->where('store_id', $order->store_id)
            ->when($except !== null, fn (Builder $query) => $query->whereKeyNot($except))
            ->where(fn (Builder $query) => $query->where('role', UserRole::OWNER->value)
                ->orWhere(fn (Builder $managers) => $managers->where('role', UserRole::MANAGER->value)
                    ->where(fn (Builder $branch) => $branch->whereNull('branch_id')->when($order->branch_id, fn (Builder $own) => $own->orWhere('branch_id', $order->branch_id))))))
            ->get();
        if ($staff->isEmpty()) {
            return;
        }
        [, $keyboard] = $this->addressAndKeyboard($order);
        $keyboard = ['inline_keyboard' => [...($withButton ? [[SelfDelivery::button($order)]] : []), ...($keyboard['inline_keyboard'] ?? [])]];
        foreach ($staff as $person) {
            // One who cannot be told does not keep it from the next
            rescue(fn () => $this->send($person, NotificationType::COURIER_TASKS, $text, $order->id, 'telegram_courier_ready', $keyboard, $push));
        }
    }

    /**
     * The courier (or stand-in) the order was just handed to; nothing without one or without their Telegram account.
     * Only SendCourierAssignedAlert calls it, so each assignment is announced once.
     */
    public function courierAssigned(Order $order, ?User $courier): void
    {
        try {
            // A RIZQIM courier has just accepted it in their app: this card, with the address and the sum, is a store's own
            if ($courier !== null && $courier->role !== UserRole::FLEET_COURIER && $this->router->reachable($courier)) {
                [$displayAddress, $keyboard] = $this->addressAndKeyboard($order);

                // Phase 7 (K1): in a store with the courier app the push is the CourierNotifier's (offer or assigned)
                $card = CourierCards::remembered($order, $courier);
                $offered = $card !== null && Delivery::query()->where('order_id', $order->id)->where('courier_id', $courier->id)->where('state', DeliveryState::OFFERED->value)->exists();

                $text = TelegramText::markdown("🚚 *{title}*\n\n"
                    . "🔢 *Buyurtma raqami:* #{code}\n"
                    . "📍 *Manzil:* {address}\n"
                    . "💰 *Jami summa:* {total} so'm\n\n"
                    . "Ilovadan buyurtmani qabul qiling va yo'lga chiqing! 🚀", [
                        'title' => $offered ? 'Yangi buyurtma taklif qilindi!' : 'Yangi buyurtma biriktirildi!',
                        'code' => $order->short_code,
                        'address' => $displayAddress,
                        'total' => $this->sum($order),
                    ]);

                $this->send($courier, NotificationType::COURIER_TASKS, $text, $order->id, 'telegram_courier_assigned', $keyboard, $card === null ? $this->pushMessages->forCourier($order, assigned: true) : null, $card);
            }
        } catch (\Exception $e) {
            Log::error("Failed to send telegram notification to courier {$order->courier_id}: " . $e->getMessage());
        }
    }

    /**
     * Telegram (as always) and, when given, the app push, each over the channels the recipient keeps on for $type.
     *
     * @param array{store_id: int, order_id: int, user_id: int}|null $card CourierCards::remembered()
     */
    protected function send(User $recipient, NotificationType $type, TelegramText $text, int $orderId, string $logType, array $replyMarkup = [], ?PushContent $push = null, ?array $card = null): void
    {
        $this->router->send($recipient, new NotificationMessage(
            $type,
            telegram: new TelegramContent((string) $text, $text->options(['reply_markup' => $replyMarkup]), [
                'user_id' => $recipient->id,
                'order_id' => $orderId,
                'type' => $logType,
            ], $card),
            push: $push,
        ));
    }

    /**
     * Where an order goes, roughly: its delivery zone and how far from the branch the point is (to the half kilometre,
     * no direction), for couriers who are not the order's courier. Null when neither is known: the address text is
     * never parsed for a district.
     */
    protected function roughArea(Order $order): ?string
    {
        $parts = [];

        $zone = trim((string) $order->delivery_zone_name);
        if ($zone !== '') {
            $parts[] = $zone;
        }

        $lat = $order->shipping_address['latitude'] ?? null;
        $lng = $order->shipping_address['longitude'] ?? null;
        $branch = $order->branch;
        if (is_numeric($lat) && is_numeric($lng) && $branch !== null && is_numeric($branch->latitude) && is_numeric($branch->longitude)) {
            $km = Geometry::haversineKm((float) $branch->latitude, (float) $branch->longitude, (float) $lat, (float) $lng);
            $rounded = max(0.5, round($km * 2) / 2);
            $parts[] = 'filialdan taxminan ' . str_replace('.', ',', (string) $rounded) . ' km';
        }

        return $parts === [] ? null : implode(', ', $parts);
    }

    /**
     * The address line of a message and its "Yandex Navigator" button.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    protected function addressAndKeyboard(Order $order): array
    {
        $place = DeliveryPlace::of($order->delivery_address, $order->shipping_address);
        $row = $place->buttonRow();

        return [$place->text ?? "Ko'rsatilmagan", $row === [] ? [] : ['inline_keyboard' => $row]];
    }

    private function sum(Order $order): string
    {
        return number_format((float) $order->total_price, 0, '.', ' ');
    }
}
