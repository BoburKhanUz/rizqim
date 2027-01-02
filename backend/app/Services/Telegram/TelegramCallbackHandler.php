<?php

namespace App\Services\Telegram;

use App\Domain\Delivery\SelfDelivery;
use App\Domain\Pos\Accounts\DebtReminderService;
use App\Enums\CancelReason;
use App\Enums\NotificationChannel;
use App\Enums\NotificationType;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\TelegramAction;
use App\Models\User;
use App\Services\Notifications\NotificationPreferenceService;
use App\Services\Notifications\OrderAlertService;
use App\Services\Notifications\TelegramNotificationService;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use Illuminate\Support\Facades\Gate;

/**
 * Presses of the one-time action buttons on order cards (TelegramAction tokens). Returns the webhook's answer;
 * the callback answer and the refreshed card are queued.
 *
 * A cancel button ("Rad etish" on a new order, "Bekor qilish" after acceptance) first swaps the card's keyboard for
 * the cancel reasons; each reason button carries the same token plus ":<reason>" (":back" returns to the card), so
 * it passes the very same token, expiry and staff checks before the order is cancelled with that reason.
 */
class TelegramCallbackHandler
{
    /** The buttons of the order's own card. */
    private const CARD_ACTIONS = ['accept', 'prepare', 'deliver', SelfDelivery::BUTTON, 'take', 'complete', 'ready', 'handover', 'cancel', 'abort'];

    public function __construct(
        protected TelegramMessenger $telegram,
        protected TelegramNotificationService $telegramService,
        protected OrderStatusService $orderStatus
    ) {}

    public function handle(array $callbackQuery): array
    {
        $callbackData = $callbackQuery['data'] ?? '';
        $fromUser = $callbackQuery['from'] ?? [];
        $actorName = trim(($fromUser['first_name'] ?? '') . ' ' . ($fromUser['last_name'] ?? ''));
        if (empty($actorName)) {
            $actorName = $fromUser['username'] ?? 'Courier';
        }

        $message = $callbackQuery['message'] ?? [];
        $chatId = $message['chat']['id'] ?? null;
        $messageId = $message['message_id'] ?? null;

        // Wave U-1: the button under a nasiya debt reminder (not an order action: no token, the presser's own setting)
        if (in_array($callbackData, [DebtReminderService::CALLBACK_OFF, DebtReminderService::CALLBACK_ON], true)) {
            return $this->debtReminders($callbackQuery, $callbackData === DebtReminderService::CALLBACK_ON, $fromUser['id'] ?? null, $chatId, $messageId);
        }

        // Phase 9 (C0-S1): the customer app's sign-in buttons (apv:, nme:): no order and no TelegramAction token
        if (($answer = app(\App\Domain\CustomerApp\Identity\BotButtons::class)->handle($callbackQuery)) !== null) {
            return $answer;
        }

        // RIZQIM's field agents: "Bu men emasman" under the consent code of a restaurant's owner (agd:)
        if (($answer = app(\App\Domain\Agents\Consent\ConsentButton::class)->handle($callbackQuery)) !== null) {
            return $answer;
        }

        // A TelegramAction token, optionally followed by ":<choice>" (a cancel reason, or "back")
        [$token, $choice] = array_pad(explode(':', (string) $callbackData, 2), 2, null);
        $telegramAction = $token !== '' ? TelegramAction::where('token', $token)->first() : null;

        if (!$telegramAction) {
            $this->telegram->answerCallbackQuery($callbackQuery['id'], 'Invalid or expired action!', true);
            return ['status' => 'error', 'message' => 'Invalid token'];
        }

        // Phase 7 (K2-S5): "Pulni oldim" under the notice of a courier who must pay: about their cash, not the order's status.
        // Before the token's own checks: a button of an older sum is not "done already"
        if (\App\Domain\Courier\Notify\CashButton::owns($telegramAction)) {
            return app(\App\Domain\Courier\Notify\CashButton::class)->press($telegramAction, (string) $callbackQuery['id'], $fromUser['id'] ?? null);
        }

        if ($telegramAction->used_at) {
            $this->refreshCard($telegramAction, $fromUser['id'] ?? null, $chatId, $messageId);
            $this->telegram->answerCallbackQuery($callbackQuery['id'], $this->takenText($telegramAction, $fromUser['id'] ?? null) ?? 'Bu amal allaqachon bajarilgan!', true);
            return ['status' => 'error', 'message' => 'Already used'];
        }

        if ($telegramAction->expires_at->isPast()) {
            $fresh = $this->refreshCard($telegramAction, $fromUser['id'] ?? null, $chatId, $messageId);
            $this->telegram->answerCallbackQuery($callbackQuery['id'], $fresh ? 'Tugma muddati tugagan edi, karta yangilandi. Qaytadan bosing.' : 'Amal muddati tugagan!', true);
            return ['status' => 'error', 'message' => 'Expired token'];
        }

        $order = $telegramAction->order;
        if (!$order) {
            $this->telegram->answerCallbackQuery($callbackQuery['id'], 'Order not found!', true);
            return ['status' => 'error', 'message' => 'Order not found'];
        }

        // Phase 7 (K1-S2): the two buttons under "could not be delivered" decide about the delivery, not the order's status
        $decision = \App\Domain\Courier\Notify\StaffNotices::decision((string) $telegramAction->action);
        if ($decision !== null) {
            if ($choice !== null) {
                return ['status' => 'unhandled_action'];
            }

            return match (app(\App\Domain\Courier\Notify\FailureButtons::class)->press($decision, $order, (string) $callbackQuery['id'], $fromUser['id'] ?? null, $chatId, $messageId)) {
                'success' => ['status' => 'success'],
                'forbidden' => ['status' => 'forbidden'],
                default => ['status' => 'invalid_transition'],
            };
        }

        // Map action to status
        $newStatus = match ($telegramAction->action) {
            'accept' => OrderStatus::ACCEPTED,
            'prepare' => OrderStatus::PREPARING,
            'deliver' => OrderStatus::COURIER_ASSIGNED,
            'take', SelfDelivery::BUTTON => OrderStatus::ON_THE_WAY,
            // L1-3: cards sent before `ready` had a button of its own carry `complete` under "Olib ketishga tayyor"
            'complete' => $order->type === 'delivery' ? OrderStatus::DELIVERED : OrderStatus::READY,
            'ready' => OrderStatus::READY,
            'handover' => OrderStatus::DELIVERED,
            'cancel', 'abort' => OrderStatus::CANCELED,
            default => null,
        };

        if (!$newStatus) {
            return ['status' => 'unhandled_action'];
        }

        if ($choice !== null && $newStatus !== OrderStatus::CANCELED) {
            $this->telegram->answerCallbackQuery($callbackQuery['id'], 'Invalid or expired action!', true);
            return ['status' => 'error', 'message' => 'Invalid token'];
        }

        // The button only proves the message reached some chat: the presser must be staff allowed to make this change
        $actor = $this->staffActor($fromUser['id'] ?? null, $order, (string) $telegramAction->action);
        if (!$actor) {
            $this->telegram->answerCallbackQuery($callbackQuery['id'], "Sizda bu buyurtma bo'yicha amal bajarishga ruxsat yo'q!", true);
            return ['status' => 'forbidden'];
        }

        // Delivery stage 1 (SelfDelivery): "Yo'lga chiqdi" of an order without a courier is pressed by whoever carries it. A
        // button from before the store was switched back is drawn anew: the system would pick somebody
        $self = $telegramAction->action === SelfDelivery::BUTTON;
        if ($self && !SelfDelivery::on((int) $order->store_id)) {
            $this->refreshCard($telegramAction, $fromUser['id'] ?? null, $chatId, $messageId);
            $this->telegram->answerCallbackQuery($callbackQuery['id'], 'Karta yangilandi. Qaytadan bosing.', true);
            return ['status' => 'invalid_transition'];
        }
        // "Yetkazishga berish" from before nobody was left to give it to: the system would pick nobody
        if ($telegramAction->action === 'deliver' && SelfDelivery::isForStaff($order)) {
            $this->refreshCard($telegramAction, $fromUser['id'] ?? null, $chatId, $messageId);
            $this->telegram->answerCallbackQuery($callbackQuery['id'], 'Karta yangilandi. Qaytadan bosing.', true);
            return ['status' => 'invalid_transition'];
        }
        if ($telegramAction->action === 'take') {
            $self = app(SelfDelivery::class)->asks($order, $actor, OrderStatus::ON_THE_WAY);
            // A courier's pick-up is not a cashier's or a waiter's to mark, as in the panel (orders.assign_courier)
            if (!$self && $this->isHand($actor) && $order->courier_id !== null && (int) $order->courier_id !== (int) $actor->id) {
                $this->refreshCard($telegramAction, $fromUser['id'] ?? null, $chatId, $messageId);
                $this->telegram->answerCallbackQuery($callbackQuery['id'], SelfDelivery::takenText($order, $actor) ?? "Buyurtma kuryerga biriktirilgan: {$order->courier?->name}.", true);
                return ['status' => 'forbidden'];
            }
        }

        // "Rad etish" is offered on new orders only: an old button must not cancel an accepted order
        $from = match ($telegramAction->action) {
            'cancel' => [OrderStatus::NEW],
            'abort' => [OrderStatus::ACCEPTED, OrderStatus::PREPARING, OrderStatus::READY],
            // Called back to the kitchen since (a line recalled): not handed over from a card that says it is ready
            'handover', SelfDelivery::BUTTON => [OrderStatus::READY],
            default => null,
        };
        $reason = null;

        if ($newStatus === OrderStatus::CANCELED) {
            $reasons = $this->reasonsFor($order, $telegramAction->action);

            if ($choice === null || $choice === 'back') {
                return $this->showReasons($callbackQuery, $telegramAction, $order, $actor, $from, $reasons, $choice === 'back', $chatId, $messageId);
            }

            $reason = CancelReason::tryFrom($choice);
            if (!$reason || !in_array($reason, $reasons, true)) {
                $this->telegram->answerCallbackQuery($callbackQuery['id'], "Bu sababni tanlab bo'lmaydi!", true);
                return ['status' => 'invalid_reason'];
            }
        }

        try {
            $result = $this->orderStatus->transition($order, $newStatus, $actor, [
                'from' => $from,
                'cancel_reason' => $reason,
                'notes' => "Status updated via Telegram Webhook by: {$actorName}",
                'staff_request' => true,
                SelfDelivery::OPTION => $self,
            ]);
        } catch (OrderTransitionException $e) {
            if ($e->reason === 'forbidden') {
                $this->telegram->answerCallbackQuery($callbackQuery['id'], "Sizda bu buyurtma bo'yicha amal bajarishga ruxsat yo'q!", true);
                return ['status' => 'forbidden'];
            }

            $this->refreshCard($telegramAction, $fromUser['id'] ?? null, $chatId, $messageId);

            if ($newStatus === OrderStatus::CANCELED) {
                $this->telegram->answerCallbackQuery($callbackQuery['id'], $this->cannotCancelText($telegramAction->action));
                return ['status' => 'cannot_cancel'];
            }

            $this->telegram->answerCallbackQuery($callbackQuery['id'], $e->getMessage(), true);
            return ['status' => 'invalid_transition'];
        }

        // Spent only once it went through, so a refused press leaves the button usable for staff who may use it
        $telegramAction->update(['used_at' => now()]);

        if (!$result->changed) {
            // Answered at the till, in the panel or on another phone: this card still offered the old button
            $this->refreshCard($telegramAction, $fromUser['id'] ?? null, $chatId, $messageId);
            $this->telegram->answerCallbackQuery($callbackQuery['id'], SelfDelivery::takenText($result->order, $actor) ?? "Buyurtma allaqachon bu holatda!");
            return ['status' => 'no_change'];
        }

        // Delivery stage 1: ready from the bot: the couriers on shift hear of it, or the others who may carry it; once, not
        // again after a recall
        if ($newStatus === OrderStatus::READY && !$result->quiet && $result->order->type === 'delivery' && SelfDelivery::on((int) $result->order->store_id)) {
            app(OrderAlertService::class)->statusChanged($result->order, OrderStatus::READY->value, except: (int) $actor->id);
        }

        // Update the Telegram message visually
        // Wave X round 2 (R4): in a courier's own chat a finished delivery keeps no customer details
        // Round 2 review: only there. A courier who is also in the store's staff group may press the button under
        // the group's card: that message is the staff's and keeps the staff card (a private chat's id is the user's)
        $this->telegramService->updateOrderTelegramMessage($result->order, $actorName, $messageId, $chatId, $this->inOwnCourierChat($result->order, $actor, $fromUser['id'] ?? null, $chatId));

        // Answer callback query with success banner
        $statusLabel = $newStatus === OrderStatus::DELIVERED && $result->order->type !== 'delivery' ? 'Mijozga topshirildi' : $newStatus->label();
        // Review L: handed over, and no till took its cash though one is open: said to who pressed it, never refused
        if ($newStatus === OrderStatus::DELIVERED && \App\Domain\Pos\Billing\OnlineTillPayment::unpaidAtOpenTill($result->order)) {
            $this->telegram->answerCallbackQuery($callbackQuery['id'], "Buyurtma holati: {$statusLabel}! Puli kassada olinmagan: kassada «Pulni olish» tugmasini bosing.", true);
        } else {
            $this->telegram->answerCallbackQuery($callbackQuery['id'], "Buyurtma holati: {$statusLabel}!");
        }

        return ['status' => 'success'];
    }

    /**
     * L1-10: a card whose button no longer fits the order (answered at the till, in the panel, on another phone; or a
     * day old) is drawn again as the order is now, with the buttons it has now. Only for a presser who may see the
     * order; nothing of the order changes here. Whether the card was drawn.
     */
    private function refreshCard(TelegramAction $telegramAction, mixed $telegramUserId, mixed $chatId, mixed $messageId): bool
    {
        // The other notices with buttons (a delivery that failed, a courier's cash) are not the order's card
        $order = in_array($telegramAction->action, self::CARD_ACTIONS, true) ? $telegramAction->order?->fresh() : null;
        $actor = $order !== null ? $this->staffActor($telegramUserId, $order, (string) $telegramAction->action) : null;
        if ($order === null || $actor === null || !$chatId || !$messageId || Gate::forUser($actor)->denies('view', $order)) {
            return false;
        }

        $this->telegramService->updateOrderTelegramMessage($order, null, (string) $messageId, (string) $chatId, $this->inOwnCourierChat($order, $actor, $telegramUserId, $chatId));

        return true;
    }

    /** Delivery stage 1: who has the order the pressed "Yo'lga chiqdi" was about, for the staff of its store only. */
    private function takenText(TelegramAction $telegramAction, mixed $telegramUserId): ?string
    {
        $action = (string) $telegramAction->action;
        $order = in_array($action, [SelfDelivery::BUTTON, 'take'], true) ? $telegramAction->order?->fresh() : null;
        $actor = $order !== null ? $this->staffActor($telegramUserId, $order, $action) : null;

        return $actor !== null && Gate::forUser($actor)->allows('view', $order) ? SelfDelivery::takenText($order, $actor) : null;
    }

    private function isHand(User $actor): bool
    {
        return in_array($actor->role, [UserRole::CASHIER, UserRole::WAITER], true);
    }

    /**
     * A courier's private chat with the bot (its id is the user's), never the store's group they may also be in. Whoever
     * carried the order themself (SelfDelivery) is its courier.
     */
    private function inOwnCourierChat(Order $order, User $actor, mixed $telegramUserId, mixed $chatId): bool
    {
        return ($actor->role === UserRole::COURIER || SelfDelivery::carries($order, $actor)) && is_scalar($chatId) && is_scalar($telegramUserId) && (string) $chatId === (string) $telegramUserId;
    }

    /**
     * Wave U-1: "🔕 Eslatmalarni o'chirish" under a debt reminder (and "🔔 Eslatmalarni qayta yoqish" it turns into):
     * switches NotificationType::DEBT_REMINDERS over Telegram off (or back on) for the person who pressed it, and for
     * nobody else. A Telegram account can be a customer of several stores (one users row each): the choice is the
     * person's, so it is written to each of their customer rows, and no store's next reminder finds another row to
     * write to. The button is then swapped for its opposite, so a press by mistake is undone in the same place.
     */
    protected function debtReminders(array $callbackQuery, bool $enable, mixed $telegramUserId, mixed $chatId, mixed $messageId): array
    {
        $customers = is_scalar($telegramUserId) && (string) $telegramUserId !== ''
            ? User::where('telegram_id', (string) $telegramUserId)->where('role', UserRole::CUSTOMER->value)->get()
            : collect();

        if ($customers->isEmpty()) {
            $this->telegram->answerCallbackQuery($callbackQuery['id'], 'Invalid or expired action!', true);
            return ['status' => 'error', 'message' => 'Unknown user'];
        }

        $preferences = app(NotificationPreferenceService::class);
        foreach ($customers as $customer) {
            $preferences->update($customer, [NotificationType::DEBT_REMINDERS->value => [NotificationChannel::TELEGRAM->value => $enable]]);
        }

        if ($chatId && $messageId) {
            $this->telegram->editMessageReplyMarkup($chatId, $messageId, DebtReminderService::keyboard(off: $enable));
        }
        $this->telegram->answerCallbackQuery($callbackQuery['id'], $enable ? 'Eslatmalar yoqildi.' : "Eslatmalar o'chirildi.", true);

        return ['status' => $enable ? 'debt_reminders_on' : 'debt_reminders_off'];
    }

    /**
     * First press of a cancel button: the card's keyboard becomes the reasons (nothing changes yet). With $back, the
     * reasons go away and the card's own buttons come back. Refused like the cancel itself would be.
     *
     * @param list<OrderStatus>|null $from
     * @param list<CancelReason> $reasons
     */
    protected function showReasons(array $callbackQuery, TelegramAction $telegramAction, Order $order, User $actor, ?array $from, array $reasons, bool $back, mixed $chatId, mixed $messageId): array
    {
        if (Gate::forUser($actor)->denies('changeStatus', [$order, OrderStatus::CANCELED])) {
            $this->telegram->answerCallbackQuery($callbackQuery['id'], "Sizda bu buyurtma bo'yicha amal bajarishga ruxsat yo'q!", true);
            return ['status' => 'forbidden'];
        }

        if ($back) {
            if ($chatId && $messageId) {
                $this->telegramService->updateOrderTelegramMessage($order, null, (string) $messageId, (string) $chatId);
            }
            $this->telegram->answerCallbackQuery($callbackQuery['id'], 'Bekor qilinmadi.');
            return ['status' => 'back'];
        }

        if ($order->status->isCancellation()) {
            $this->refreshCard($telegramAction, $callbackQuery['from']['id'] ?? null, $chatId, $messageId);
            $this->telegram->answerCallbackQuery($callbackQuery['id'], "Buyurtma allaqachon bu holatda!");
            return ['status' => 'no_change'];
        }

        if ($from !== null && !in_array($order->status, $from, true)) {
            $this->refreshCard($telegramAction, $callbackQuery['from']['id'] ?? null, $chatId, $messageId);
            $this->telegram->answerCallbackQuery($callbackQuery['id'], $this->cannotCancelText($telegramAction->action));
            return ['status' => 'cannot_cancel'];
        }

        if ($chatId && $messageId) {
            $this->telegram->editMessageReplyMarkup($chatId, $messageId, $this->telegramService->cancelReasonKeyboard($telegramAction->token, $reasons));
        }
        $this->telegram->answerCallbackQuery($callbackQuery['id'], 'Bekor qilish sababini tanlang.');

        return ['status' => 'choose_reason'];
    }

    /**
     * Reasons offered for a cancel button: "no show" only once the store accepted a pickup order (the "abort" button,
     * CancelReason::appliesTo), "no courier" only for delivery orders. payment_timeout is the system's own.
     *
     * @return list<CancelReason>
     */
    protected function reasonsFor(Order $order, string $action): array
    {
        return array_values(array_filter(CancelReason::staffCases(), fn (CancelReason $reason) => match ($reason) {
            CancelReason::NO_SHOW => $action === 'abort' && $reason->appliesTo($order->order_type, $order->status),
            CancelReason::COURIER_UNAVAILABLE => $order->type === 'delivery',
            default => true,
        }));
    }

    protected function cannotCancelText(string $action): string
    {
        return $action === 'cancel'
            ? "Buyurtma qabul qilinganidan keyin uni bekor qilib bo'lmaydi!"
            : "Buyurtmani bu holatda bekor qilib bo'lmaydi!";
    }

    /**
     * The staff account behind a Telegram user for this order: their account in the order's store, else a super admin.
     * Whether it may make the change is decided by OrderPolicy inside OrderStatusService. Delivery stage 1: a cashier or a
     * waiter may carry a delivery order themself (SelfDelivery): their buttons, and no others; the one who is out with it
     * finishes it when the store's flag is off by now too.
     */
    protected function staffActor(mixed $telegramUserId, Order $order, string $action): ?User
    {
        $hands = in_array($action, [SelfDelivery::BUTTON, 'take', 'complete'], true) && $order->type === 'delivery' && SelfDelivery::on((int) $order->store_id)
            ? [UserRole::CASHIER->value, UserRole::WAITER->value] : [];
        $carrier = $action === 'complete' && SelfDelivery::isCarried($order) ? (int) $order->courier_id : null;

        if (!is_scalar($telegramUserId) || (string) $telegramUserId === '') {
            return null;
        }

        return User::where('telegram_id', (string) $telegramUserId)
            // P4-31: a blocked staff account no longer moves orders from the Telegram cards
            ->whereNull('blocked_at')
            ->where(fn ($query) => $query
                ->whereIn('role', [UserRole::OWNER->value, UserRole::MANAGER->value, UserRole::COURIER->value, UserRole::SUPER_ADMIN->value, ...$hands])
                ->when($carrier !== null, fn ($query) => $query->orWhere('id', $carrier)))
            ->where(function ($query) use ($order) {
                $query->where('store_id', $order->store_id)
                    ->orWhere('role', UserRole::SUPER_ADMIN->value);
            })
            ->orderByRaw('CASE WHEN store_id = ? THEN 0 ELSE 1 END', [$order->store_id])
            ->first();
    }
}
