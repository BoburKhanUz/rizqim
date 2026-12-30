<?php

namespace App\Services\Notifications;

use App\Domain\Delivery\SelfDelivery;
use App\Domain\Fleet\FleetLine;
use App\Domain\Pos\Takeaway\ScheduledPickup;
use App\Enums\CancelReason;
use App\Services\Admin\Orders\OrderSla;
use App\Enums\NotificationChannel;
use App\Enums\NotificationType;
use App\Models\Order;
use App\Services\Payment\StoreOwnRefund;
use App\Services\Push\OrderPushMessages;
use App\Services\Telegram\TelegramMessenger;
use App\Services\Telegram\TelegramText;
use App\Support\StoreTimezone;

/**
 * Order cards (with one-time action buttons), customer status alerts and employee invites. Messages and their
 * TelegramAction tokens are built here; sending is queued through TelegramMessenger.
 */
class TelegramNotificationService
{
    public function __construct(
        protected TelegramMessenger $telegram,
        protected NotificationRouter $router,
        protected NotificationPreferenceService $preferences,
        protected OrderPushMessages $pushMessages,
    ) {}

    public function sendOrderCreated(Order $order): void
    {
        $this->sendCard($order);
    }

    /** The card of a new order once more, to whoever had it: it still waits for an answer. */
    public function sendOrderWaits(Order $order): void
    {
        $this->sendCard($order, ['⏰ ', 'Javobingizni kutmoqda']);
    }

    /** @param  array{0: string, 1: string}|null  $title */
    private function sendCard(Order $order, ?array $title = null): void
    {
        $store = $order->store;
        
        if (!$store) {
            return;
        }

        if (!$this->telegram->isConfigured()) {
            return;
        }

        [$message, $keyboard] = $this->card($order, title: $title);

        // The store's order chat, and the managers who may act on the order (else its owners), so no button answers
        // "ruxsat yo'q"
        foreach ($this->orderCardChatIds($order) as $chatId) {
            // One chat that fails does not take the card from the next
            rescue(fn () => $this->sendMessage($chatId, $message, $keyboard));
        }
    }

    /**
     * Managers with Telegram whom OrderPolicy lets act on the order: its branch's managers and store-wide managers.
     * Never a blocked one (review W3 S#3: the card carries the customer's name, phone and address).
     */
    protected function managersForOrder(Order $order): \Illuminate\Support\Collection
    {
        return $this->router->withoutBlocked(\App\Models\User::where('store_id', $order->store_id)
            ->where('role', \App\Enums\UserRole::MANAGER->value)
            ->whereNotNull('telegram_id')
            ->where(function ($query) use ($order) {
                $query->whereNull('branch_id')
                    ->when($order->branch_id, fn ($query) => $query->orWhere('branch_id', $order->branch_id));
            }))
            ->get();
    }

    /**
     * The store's owners with Telegram (who stand in when no manager may act), never a blocked one.
     */
    protected function ownersForOrder(Order $order): \Illuminate\Support\Collection
    {
        return $this->router->withoutBlocked(\App\Models\User::where('store_id', $order->store_id)
            ->where('role', \App\Enums\UserRole::OWNER->value)
            ->whereNotNull('telegram_id'))
            ->get();
    }

    public function sendEmployeeInvite(\App\Models\User $employee, \App\Models\User $owner): void
    {
        $chatId = $owner->telegram_id;

        if (!$this->telegram->isConfigured() || !$chatId) {
            return;
        }

        $botUsername = config('services.telegram.bot_username');
        $inviteLink = "https://t.me/{$botUsername}?start=invite_{$employee->telegram_invite_token}";

        $this->sendMessage($chatId, TelegramText::html("👤 <b>Yangi xodim qo'shildi!</b>\n\n"
            . "Ismi: <b>{name}</b>\n"
            . "Lavozimi: <b>{role}</b>\n"
            . "Filial: <b>{branch}</b>\n\n"
            . "🔗 <b>Shu havolani xodimga yuboring:</b>\n"
            . "{link}\n\n"
            . "<i>Xodim havolani bosib botga kirsa, ishga qo'shiladi.</i>", [
                'name' => $employee->name,
                'role' => strtoupper($employee->role->value ?? $employee->role),
                'branch' => $employee->branch->name ?? 'Biriktirilmagan',
                'link' => $inviteLink,
            ]));
    }
    
    /**
     * @param  bool  $tellCustomer  Phase 7 (K0): false for an order on its way handed to another courier: the customer
     *                              heard "on its way" already; the new courier still gets the card of part 2
     */
    public function sendOrderStatusChanged(Order $order, bool $tellCustomer = true): void
    {
        $statusValue = $order->status->value ?? $order->status;
        // P1-22: without the bot the customer can still get the push, so the Telegram parts are guarded one by one
        $telegramReady = $this->telegram->isConfigured();

        // 1. Notify Customer about status change if they have a telegram_id (the only customer alert of a transition)
        if (!$tellCustomer) {
            // Nothing for the customer
        } elseif ($order->user && $order->user->telegram_id && $telegramReady) {
            $customerMsg = $this->customerText($order, $statusValue);

            // A button to open the Mini App to track or view the order (none without a configured Mini App URL)
            $appButton = $this->telegram->webAppButton('📱 Buyurtmani ko\'rish (Ilova)');
            $customerKeyboard = $appButton ? ['inline_keyboard' => [[$appButton]]] : [];

            // These statuses also land in the customer's in-app feed, under the types it has always shown
            $feedType = match ($statusValue) {
                'accepted' => 'telegram_customer_accepted',
                'ready' => 'telegram_customer_ready',
                'courier_assigned' => 'telegram_customer_courier_assigned',
                'delivery', 'on_the_way' => 'telegram_customer_on_the_way',
                'delivered' => 'telegram_customer_delivered',
                'canceled', 'rejected' => 'telegram_customer_canceled',
                default => null,
            };

            // Telegram and the app push, each only if the customer keeps that channel on for order updates
            $this->router->send($order->user, new NotificationMessage(
                NotificationType::ORDER_UPDATES,
                telegram: new TelegramContent(
                    (string) $customerMsg,
                    $customerMsg->options(['reply_markup' => $customerKeyboard]),
                    $feedType ? ['user_id' => $order->user->id, 'order_id' => $order->id, 'type' => $feedType] : null
                ),
                push: $this->pushMessages->forCustomer($order),
            ));
        } elseif ($order->user) {
            // No Telegram to tell (not linked, or the bot is off): the app push alone
            $this->router->send($order->user, new NotificationMessage(
                NotificationType::ORDER_UPDATES,
                push: $this->pushMessages->forCustomer($order),
            ));
        }

        // L review: a whole refund is money: its row stays in the feed whichever way (or none) the message went, as a part's
        if ($tellCustomer && $statusValue === 'refunded') {
            RefundNotices::keepWhole($order);
        }

        // 2. If the order is sent for delivery, notify courier (or fallback to managers/owners if no courier is assigned).
        //    An assignment (courier_assigned) is announced to the courier by the SendCourierAssignedAlert listener.
        //    An app-only courier (P1-36, no Telegram) works the order in the courier app: nobody else is told "no courier"
        if ($telegramReady && ($statusValue === 'delivery' || $statusValue === 'on_the_way')) {
            $recipients = [];
            // A blocked courier gets nothing: the order goes to those who may finish it instead
            $courier = $order->courier && !$order->courier->isBlocked() ? $order->courier : null;

            if ($courier && $courier->hasTelegram()) {
                $recipients[] = $courier;
            } elseif ($courier) {
                // Nothing to send over Telegram: the courier's app shows the order and its "delivered" action
            } else {
                // Find managers with telegram_id who may complete this order
                $managers = $this->managersForOrder($order);
                    
                if ($managers->isNotEmpty()) {
                    foreach ($managers as $manager) {
                        $recipients[] = $manager;
                    }
                } else {
                    // Fallback to owners with telegram_id
                    $owners = $this->ownersForOrder($order);

                    foreach ($owners as $owner) {
                        $recipients[] = $owner;
                    }
                }
            }

            if (!empty($recipients)) {
                $token = \Illuminate\Support\Str::random(32);
                \App\Models\TelegramAction::create([
                    'order_id' => $order->id,
                    'action' => 'complete',
                    'token' => $token,
                    'expires_at' => now()->addHours(24),
                ]);

                foreach ($recipients as $recipient) {
                    $isFallback = !($courier && $courier->id === $recipient->id);
                    $place = DeliveryPlace::of($order->shipping_address['address'] ?? null, $order->shipping_address, 'Xaritadagi joylashuv 📍');
                    $message = $isFallback
                        ? TelegramText::markdown("🚚 *Buyurtma yo'lda!* _(Kuryer yo'qligi sababli sizga yuborildi)_\n\n")
                        : TelegramText::markdown("🚚 *Buyurtma yo'lda!* \n\n");
                    $message->say("🆔 *Buyurtma:* #{code}\n👤 *Mijoz:* {name}\n📞 *Telefon:* {phone}\n💰 *Jami summa:* {total} so'm\n💳 *To'lov usuli:* {method}\n📍 *Manzil:* {address}\n\n", [
                        'code' => $order->short_code,
                        'name' => $order->user->name ?? 'Mijoz',
                        'phone' => $order->user->phone ?? 'Kiritilmagan',
                        'total' => $this->sum($order->total_price),
                        'method' => match(strtolower($order->payment_method ?? 'cash')) {
                            'cash' => 'Naqd pul 💵',
                            'card', 'terminal' => 'Plastik karta 💳',
                            'click' => 'Click 📱',
                            'payme' => 'Payme 📱',
                            'paynet' => 'Paynet 📱',
                            'uzum' => 'Uzum Bank 📱',
                            'paylov' => 'Paylov 📱',
                            default => strtoupper($order->payment_method)
                        },
                        'address' => $place->text ?? "Ko'rsatilmagan",
                    ]);
                    if ($order->notes) {
                        $message->say("📝 *Izoh:* {notes}\n\n", ['notes' => $order->notes]);
                    }

                    $buttons = $place->buttonRow();
                    $buttons[] = [
                        ['text' => '✅ Yetkazildi / Topshirdim', 'callback_data' => $token]
                    ];

                    $keyboard = ['inline_keyboard' => $buttons];

                    // Phase 7 (K1): the courier's own card is remembered and rewritten when the order is over
                    $card = $isFallback ? null : \App\Domain\Courier\Notify\CourierCards::remembered($order, $recipient);
                    if ($card !== null) {
                        $this->telegram->sendCard($card, $recipient->telegram_id, (string) $message, $message->options(['reply_markup' => $keyboard]));
                    } else {
                        $this->sendMessage(
                            $recipient->telegram_id,
                            $message,
                            $keyboard
                        );
                    }
                }
            }
        }
    }

    /**
     * Wave X round 2 (R4): $forCourier is a courier's own chat. Once the order is final (delivered, canceled, rejected,
     * refunded) the message there is rewritten to the order's code, total and outcome: the customer's name, phone,
     * address and comment do not stay in the courier's Telegram history, as they do not in the courier's API
     * (CourierOrderPresenter).
     */
    public function updateOrderTelegramMessage(Order $order, ?string $actorName = null, ?string $messageId = null, ?string $chatId = null, bool $forCourier = false): void
    {
        if (!$this->telegram->isConfigured() || !$chatId || !$messageId) {
            return;
        }

        if ($forCourier && in_array($order->status, \App\Services\Order\OrderQueryService::TERMINAL_STATUSES, true)) {
            $message = $this->finishedCourierMessage($order);
            $this->telegram->editMessageText($chatId, $messageId, (string) $message, $message->options(['reply_markup' => ['inline_keyboard' => []]]));

            return;
        }

        [$message, $keyboard] = $this->card($order, $actorName);

        $this->telegram->editMessageText($chatId, $messageId, (string) $message, $message->options(['reply_markup' => $keyboard]));
    }

    /**
     * What is left of a courier's delivery message once the order is final: no customer, address or comment.
     */
    public function finishedCourierMessage(Order $order): TelegramText
    {
        [$sign, $words] = match ($order->status->value) {
            'delivered' => ['🎉 ', 'Yetkazildi'],
            'canceled' => ['❌ ', 'Bekor qilindi'],
            'rejected' => ['❌ ', 'Rad etildi'],
            'refunded' => ['↩️ ', 'Pul qaytarildi'],
            default => ['', 'Buyurtma'],
        };

        return TelegramText::markdown("{sign}*{words} #{code}*\n\n💰 *{total} so'm*\n⏰ {time}\n\nMijoz ma'lumotlari yetkazish tugagach ko'rsatilmaydi.", [
            'sign' => $sign,
            'words' => $words,
            'code' => $order->short_code,
            'total' => $this->sum($order->total_price),
            'time' => ($order->updated_at ?? now())->copy()->setTimezone(StoreTimezone::of($order->store))->format('d.m.Y H:i'),
        ]);
    }

    /** @return array{0: string, 1: array<string, mixed>} the staff's card of an order: its text and its buttons */
    public function buildMessageAndKeyboard(Order $order, ?string $actorName = null): array
    {
        [$message, $keyboard] = $this->card($order, $actorName);

        return [(string) $message, $keyboard];
    }

    /**
     * @param  array{0: string, 1: string}|null  $title  its sign and words; null: those of the order's status
     * @return array{0: TelegramText, 1: array<string, mixed>}
     */
    protected function card(Order $order, ?string $actorName = null, ?array $title = null): array
    {
        $statusValue = $order->status->value ?? $order->status;

        [$sign, $words] = $title ?? match($statusValue) {
            'new' => ['🆕 ', 'Yangi buyurtma'],
            'accepted' => ['✅ ', 'Buyurtma qabul qilindi'],
            'preparing' => ['🍳 ', 'Tayyorlanmoqda'],
            'ready' => ['📦 ', 'Buyurtma tayyor'],
            'courier_assigned' => ['🚴 ', 'Kuryer biriktirildi'],
            'delivery', 'on_the_way' => ['🚚 ', "Yo'lga chiqdi"],
            'delivered' => ['🎉 ', $order->type === 'delivery' ? 'Yetkazildi' : 'Mijozga topshirildi'],
            'canceled' => ['❌ ', 'Bekor qilindi'],
            'rejected' => ['❌ ', 'Rad etildi'],
            'refunded' => ['↩️ ', 'Pul qaytarildi'],
            default => ['', 'Buyurtma'],
        };

        $message = TelegramText::markdown("{sign}*{words} #{code}*\n\n👤 {name}\n💰 *{total} so'm*\n{type}\n", [
            'sign' => $sign,
            'words' => $words,
            'code' => $order->short_code,
            'name' => $order->user->name ?? 'Mijoz',
            'total' => $this->sum($order->total_price),
            'type' => $order->type === 'delivery' ? '🚚 Yetkazib berish' : '🏪 Olib ketish',
        ]);
        $message->say("{facts}", ['facts' => OrderCardLines::of($order)]);

        // L1-10: the store's one chat gets the cards of all its branches
        if ($order->branch !== null && $order->store->branches()->count() > 1) {
            $message->say("🏢 Filial: {branch}\n", ['branch' => $order->branch->name]);
        }

        $place = $order->type === 'delivery' ? DeliveryPlace::of($order->delivery_address, $order->shipping_address) : null;
        if ($place?->text !== null) {
            $message->say("📍 {address}\n", ['address' => $place->text]);
        }

        if ($order->notes) {
            $message->say("📝 {notes}\n", ['notes' => $order->notes]);
        }

        $message->say("\n");

        foreach ($order->items as $item) {
            // P1-21: "2x Osh (Qazi)", "1.5 kg Somsa": weight and modifiers as sold
            $message->say("🍔 {line}\n", ['line' => $item->displayLine()]);
            // P6-31: a combo's parts under it, without prices
            foreach (\App\Domain\Pos\Menu\Combos::receiptParts($item->combo_parts) as $part) {
                $message->say("   • {part}\n", ['part' => $part['label']]);
            }
        }

        // P1-21: the POS hall's service charge and place fee, as their own lines when charged
        foreach (['service_charge_amount' => '🧾 Xizmat haqi', 'place_fee_amount' => '🪑 Joy puli'] as $column => $label) {
            $amount = \App\Support\Money::of($order->{$column} ?? 0);
            if ($amount->isPositive()) {
                $message->say("{label}: {amount} so'm\n", ['label' => $label, 'amount' => $this->sum($amount->toString())]);
            }
        }

        $message->say("\n⏰ {time}", ['time' => $order->created_at->copy()->setTimezone(StoreTimezone::of($order->store))->format('H:i')]);

        if ($order->status->isCancellation() && $order->cancel_reason) {
            $message->say("\n🚫 *Sabab:* {reason}", ['reason' => $order->cancel_reason->label()]);
            $this->sayNote($message, $order);
        }

        $line = FleetLine::forStaff($order, true);
        if ($line !== null) {
            $message->say("\n🛵 {line}", ['line' => $line['state'] === FleetLine::SEARCHING ? FleetLine::CALLED_TEXT : $line['text']]);
        }

        if ($actorName) {
            $message->say("\n\n👤 *Oxirgi amal:* {actor}", ['actor' => $actorName]);
        }

        // Inline Keyboard builder with one-time tokens
        $buttons = [];

        $createToken = function($action) use ($order) {
            $token = \Illuminate\Support\Str::random(32);
            \App\Models\TelegramAction::create([
                'order_id' => $order->id,
                'action' => $action,
                'token' => $token,
                'expires_at' => now()->addHours(24),
            ]);
            return $token;
        };

        switch($statusValue) {
            case 'new':
                // An unpaid online order is not the store's to accept (an old card redrawn)
                $accept = OrderSla::awaitsPayment($order) ? [] : [['text' => '✅ Qabul qilish', 'callback_data' => $createToken('accept')]];
                $buttons[] = [...$accept, ['text' => '❌ Rad etish', 'callback_data' => $createToken('cancel')]];
                break;
            case 'accepted':
                $buttons[] = [
                    ['text' => '🍳 Tayyorlashni boshlash', 'callback_data' => $createToken('prepare')]
                ];
                // "Bekor qilish" after acceptance (e.g. a pickup the customer never collects): asks for the reason first
                $buttons[] = [
                    ['text' => '❌ Bekor qilish', 'callback_data' => $createToken('abort')]
                ];
                break;
            case 'preparing':
                if (FleetLine::isWithRizqim($order) || SelfDelivery::isForStaff($order)) {
                    // Delivery stage 1: no courier to give it to: ready first, then whoever carries it
                    $buttons[] = [
                        ['text' => '✅ Tayyor', 'callback_data' => $createToken('ready')]
                    ];
                } elseif ($order->type === 'delivery') {
                    $buttons[] = [
                        ['text' => '🚚 Yetkazishga berish', 'callback_data' => $createToken('deliver')]
                    ];
                } else {
                    $buttons[] = [
                        ['text' => '✅ Olib ketishga tayyor', 'callback_data' => $createToken('ready')]
                    ];
                }
                $buttons[] = [
                    ['text' => '❌ Bekor qilish', 'callback_data' => $createToken('abort')]
                ];
                break;
            case 'ready':
                $buttons[] = [
                    match (true) {
                        SelfDelivery::isForStaff($order) => SelfDelivery::button($order),
                        $order->type === 'delivery' => ['text' => '🚚 Yetkazishga berish', 'callback_data' => $createToken('deliver')],
                        default => ['text' => '✅ Mijozga topshirildi', 'callback_data' => $createToken('handover')],
                    }
                ];
                $buttons[] = [
                    ['text' => '❌ Bekor qilish', 'callback_data' => $createToken('abort')]
                ];
                break;
            case 'courier_assigned':
                $buttons[] = [
                    ['text' => '🚚 Yo\'lga chiqdi', 'callback_data' => $createToken('take')]
                ];
                break;
            case 'delivery':
            case 'on_the_way':
                $buttons[] = [
                    ['text' => '✅ Yetkazildi', 'callback_data' => $createToken('complete')]
                ];
                break;
        }

        array_push($buttons, ...($place?->buttonRow() ?? []));

        // Open in the Mini App, at the bottom (left out without a configured Mini App URL)
        $appButton = $this->telegram->webAppButton('📱 Mini ilovada ochish', 'manager');
        if ($appButton) {
            $buttons[] = [$appButton];
        }

        $keyboard = ['inline_keyboard' => $buttons];

        return [$message, $keyboard];
    }

    /**
     * The reasons to pick from after "Rad etish"/"Bekor qilish" was pressed, two per row, and a way back to the card.
     * Each button's callback data is the pressed button's own token plus ":<reason>" (at most 32 + 1 + 19 bytes,
     * within Telegram's 64), so the choice is checked and authorised exactly like the button itself.
     *
     * @param list<CancelReason> $reasons
     */
    public function cancelReasonKeyboard(string $token, array $reasons): array
    {
        $buttons = array_map(fn (CancelReason $reason) => [
            'text' => $reason->label(),
            'callback_data' => "{$token}:{$reason->value}",
        ], $reasons);

        $rows = array_chunk($buttons, 2);
        $rows[] = [['text' => '⬅️ Orqaga', 'callback_data' => "{$token}:back"]];

        return ['inline_keyboard' => $rows];
    }

    /**
     * Staff on whom a new order's card lands: the store's order chat, and the managers who may act on it (else its
     * owners). Telegram chat ids, without repeats. Blocked staff are left out; the store's chat is the store's and
     * gets the card even when the owner is blocked.
     *
     * @return list<string>
     */
    public function orderCardChatIds(Order $order): array
    {
        $store = $order->store;
        if (!$store) {
            return [];
        }

        $chatIds = $store->telegram_admin_chat_id ? [(string) $store->telegram_admin_chat_id] : [];

        $staff = $this->managersForOrder($order);
        if ($staff->isEmpty()) {
            $staff = $this->ownersForOrder($order);
        }

        foreach ($staff as $user) {
            // Staff who switched Telegram off for new orders (P1-22) get the app push only
            if ($this->preferences->allows($user, NotificationType::STAFF_NEW_ORDER, NotificationChannel::TELEGRAM)) {
                $chatIds[] = (string) $user->telegram_id;
            }
        }

        return array_values(array_unique($chatIds));
    }

    /**
     * Tells the staff who got the new order's card that the customer cancelled it themselves; $money is what becomes of
     * the money, when it was paid.
     */
    public function sendCustomerCancelled(Order $order, ?string $money = null): void
    {
        if (!$this->telegram->isConfigured()) {
            return;
        }

        $message = TelegramText::markdown("❌ *Mijoz buyurtmani bekor qildi #{code}*\n\n👤 {name}\n💰 *{total} so'm*\n🚫 *Sabab:* {reason}", [
            'code' => $order->short_code,
            'name' => $order->user->name ?? 'Mijoz',
            'total' => $this->sum($order->total_price),
            'reason' => $order->cancel_reason?->label() ?? CancelReason::CUSTOMER_REQUEST->label(),
        ]);
        if ($money !== null) {
            $message->say("\n💳 {money}", ['money' => $money]);
        }
        $this->sayNote($message, $order);

        foreach ($this->orderCardChatIds($order) as $chatId) {
            $this->sendMessage($chatId, $message);
        }
    }

    /**
     * What the customer is told when their order reaches $status, by its kind (delivery, or taken at the counter).
     */
    protected function customerText(Order $order, string $status): TelegramText
    {
        if (in_array($status, ['canceled', 'rejected'], true)) {
            return $this->cancelledText($order);
        }
        if ($status === 'refunded') {
            return $this->refundText($order);
        }

        $code = ['code' => $order->short_code];
        $delivery = $order->type === 'delivery';
        $message = match (true) {
            $status === 'new' => TelegramText::markdown("🆕 *Buyurtmangiz yuborildi!*\n🔢 Raqami: #{code}", $code),
            $status === 'accepted' && ($later = ScheduledPickup::say($order)) !== null => TelegramText::markdown("✅ *Buyurtmangiz qabul qilindi!*\n🔢 Raqami: #{code}\n👨‍🍳 Buyurtmangizni {later} tayyorlaymiz.", $code + ['later' => $later]),
            $status === 'accepted' => TelegramText::markdown("✅ *Buyurtmangiz qabul qilindi!*\n🔢 Raqami: #{code}\n👨‍🍳 Oshxonamiz tez orada uni tayyorlashni boshlaydi.", $code),
            $status === 'preparing' => TelegramText::markdown("🍳 *Buyurtmangiz tayyorlanmoqda!*\n🔢 Raqami: #{code}\n🔥 Oshpazlarimiz siz uchun eng shirin taomlarni tayyorlashmoqda.", $code),
            $delivery && in_array($status, ['delivery', 'on_the_way'], true) => TelegramText::markdown("🚚 *Buyurtmangiz yo'lga chiqdi!*\n🔢 Raqami: #{code}\n🚴 Kuryerimiz uni sizga yetkazish uchun tezlikda yo'lga chiqdi.", $code),
            // P6-13: a pickup order with a queue number is called by it (again on every call from the till)
            !$delivery && $status === 'ready' && $order->queue_number !== null => TelegramText::markdown("🔔 *Buyurtmangiz tayyor, raqam {number}!*\n🔢 Buyurtma raqami: #{code}\n🏪 Kassaga kelib, raqamingizni ayting.", $code + ['number' => $order->queue_number]),
            !$delivery && $status === 'ready' => TelegramText::markdown("🔔 *Buyurtmangiz tayyor, olib ketishingiz mumkin!*\n🔢 Raqami: #{code}\n🏪 Biz sizni kutmoqdamiz!", $code),
            $status === 'ready' => TelegramText::markdown("📦 *Buyurtmangiz tayyor!*\n🔢 Raqami: #{code}\n🚴 Uni kuryer olib chiqadi.", $code),
            $status === 'courier_assigned' => TelegramText::markdown("🚴 *Kuryer biriktirildi!*\n🔢 Raqami: #{code}\n📦 Buyurtmangizni kuryer olib chiqadi.", $code),
            $delivery && $status === 'delivered' => TelegramText::markdown("🎉 *Buyurtmangiz yetkazildi!*\n🔢 Raqami: #{code}\n😋 Yoqimli ishtaha! Bizni tanlaganingiz uchun rahmat!", $code),
            $status === 'delivered' => TelegramText::markdown("🎉 *Buyurtmangiz topshirildi!*\n🔢 Raqami: #{code}\n😋 Yoqimli ishtaha tilaymiz! Bizni tanlaganingiz uchun rahmat!", $code),
            default => TelegramText::markdown("🔔 *Buyurtmangiz holati o'zgardi:* {status}\n🔢 Raqami: #{code}", $code + ['status' => $order->status->label($order->order_type)]),
        };

        if ($delivery) {
            $courier = in_array($status, ['delivery', 'on_the_way'], true) ? $order->courier : null;
            if (SelfDelivery::carries($order, $courier)) {
                // Delivery stage 1: the store's own staff: the store's number, never the person's
                $phone = SelfDelivery::phone($order);
                $message->say("\n👤 *Olib boradi:* {person}", ['person' => $courier->name . ($phone !== null ? " ({$phone})" : '')]);
            } elseif ($courier) {
                $message->say("\n👤 *Kuryer:* {courier}", ['courier' => $courier->name . ($courier->phone ? " ({$courier->phone})" : '')]);
            }

            return $message;
        }

        // Taken already: nobody is sent to the counter again
        if ($status === 'delivered') {
            return $message;
        }
        $this->sayPickupPlace($message, $order);

        // Delivery stage 1 (4.4): a store that delivers nothing: how else the food gets home
        return $status === 'ready' && SelfDelivery::pickupOnly($order) ? $message->say("\n\n🚕 {how}", ['how' => SelfDelivery::PICKUP_TEXT]) : $message;
    }

    /** Where a pickup is taken from, and whom to call. */
    private function sayPickupPlace(TelegramText $message, Order $order): TelegramText
    {
        // The branch's number, else the store's own, else a manager's/owner's
        $phone = $order->branch?->phone ?: $order->store?->phone;
        if (!$phone) {
            $manager = \App\Models\User::where('store_id', $order->store_id)
                ->whereIn('role', [\App\Enums\UserRole::MANAGER->value, \App\Enums\UserRole::OWNER->value])
                ->whereNotNull('phone')
                ->first();
            $phone = $manager?->phone ?: 'Ko\'rsatilmagan';
        }

        return $message->say("\n\n🏪 *Olib ketish manzili:*\n🏢 Kafe: *{cafe}*\n📍 Manzil: {address}\n📞 Tel: {phone}", [
            'cafe' => $order->branch?->name ?: ($order->store->name ?? 'Kafe'),
            'address' => $order->branch?->address ?: ($order->store?->address ?: 'Ko\'rsatilmagan'),
            'phone' => $phone,
        ]);
    }

    /**
     * The customer's cancellation message, with the reason (and the store's note) when one was recorded.
     */
    protected function cancelledText(Order $order): TelegramText
    {
        $reason = $order->cancel_reason;
        $message = TelegramText::markdown("❌ *Buyurtmangiz bekor qilindi.*\n🔢 Raqami: #{code}", ['code' => $order->short_code]);
        if ($reason) {
            $message->say("\n📝 *Sabab:* {reason}", ['reason' => $reason->customerLabel()]);
        }
        if ($reason !== CancelReason::CUSTOMER_REQUEST) {
            $this->sayNote($message, $order);
            $message->say("\n😔 Agar xatolik bo'lgan bo'lsa, iltimos biz bilan bog'laning.");
        }

        // L1-7: the money of a paid order, right after the news that there will be no food
        $money = CustomerRefundWords::closed($order);

        return $money !== null ? $message->say("\n{icon} {money}", ['icon' => CustomerRefundWords::storeGivesBack($order) ? '🏪' : '💸', 'money' => $money]) : $message;
    }

    private function sayNote(TelegramText $message, Order $order): void
    {
        if ($order->cancel_note) {
            $message->say("\n💬 {note}", ['note' => $order->cancel_note]);
        }
    }

    /**
     * "Returned" only once the money is back: Payme refunded it (refunded_by_provider) or it went to the keshbek
     * balance, both leaving the payment refunded. Cash, and a card payment flagged for a manual refund, are still to
     * be returned; owner decision 4: by the restaurant from its own account when it was paid there.
     */
    protected function refundText(Order $order): TelegramText
    {
        $returned = CustomerRefundWords::isBack($order);
        $message = $returned
            ? TelegramText::markdown("💸 *Buyurtmangiz bo'yicha pul qaytarildi*\n🔢 Raqami: #{code}", ['code' => $order->short_code])
            : TelegramText::markdown("💸 *Buyurtmangiz bo'yicha pul qaytariladi*\n🔢 Raqami: #{code}", ['code' => $order->short_code]);
        if ((float) $order->total_price > 0) {
            $message->say("\n💰 Summa: *{total} so'm*", ['total' => $this->sum($order->total_price)]);
        }
        if ($returned && $order->payment_method === 'keshbek') {
            $message->say("\n👛 Pul keshbek balansingizga qaytarildi.");
        }

        if (CustomerRefundWords::fromStoresPaylov($order)) {
            return $message->say("\n🏪 {words}", ['words' => CustomerRefundWords::FROM_STORES_PAYLOV]);
        }

        $by = CustomerRefundWords::storeRefundBy($order);

        return $by === null ? $message : $message->say("\n🏪 {label}{how}", [
            'label' => StoreOwnRefund::label($by),
            'how' => $by === StoreOwnRefund::REFUND_BY_CASH ? ': ' . CustomerRefundWords::askForCash($order) : '.',
        ]);
    }

    private function sum(mixed $amount): string
    {
        return number_format((float) $amount, 0, '.', ' ');
    }

    protected function sendMessage(string $chatId, TelegramText $text, array $replyMarkup = []): void
    {
        $this->telegram->sendMessage($chatId, (string) $text, $text->options(['reply_markup' => $replyMarkup]));
    }
}
