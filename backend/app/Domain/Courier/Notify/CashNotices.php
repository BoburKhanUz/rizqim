<?php

namespace App\Domain\Courier\Notify;

use App\Domain\Courier\Cash\CashHandoverResult;
use App\Domain\Courier\Cash\CashOfDelivery;
use App\Domain\Courier\Cash\CashText;
use App\Domain\Courier\Enums\CourierPushEvent;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\HandoverDirection;
use App\Domain\Courier\Enums\TelegramOrderMessageKind;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\TelegramOrderMessage;
use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\TelegramAction;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Notifications\NotificationMessage;
use App\Services\Notifications\NotificationRouter;
use App\Services\Notifications\TelegramContent;
use App\Services\Push\PushContent;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Phase 7, K2-S5 (docs/PHASE7_PLAN.md 5.3, 5.4; docs/PHASE7_K2_PLAN.md 2.3): what is told about a courier's cash. To the
 * courier: a push per hand-over. To the staff who manage that cash in the order's branch (`courier_cash.manage`; the owner
 * when none of them can be reached, as StaffNotices): a courier who must pay before a pickup, an issue about cash, money that
 * goes back to a courier. An issue goes to those of them who can open it: its list is `orders.cancel`'s. Never to the store's
 * Telegram chat: that is a group, and these name a person and their debt.
 *
 * Everything happens after the commit, and only where the courier app is on. Nothing here names a customer.
 */
class CashNotices
{
    public function __construct(
        private readonly NotificationRouter $router,
        private readonly PermissionService $permissions,
        private readonly CashAsks $asks,
        private readonly CashMessages $messages,
    ) {}

    /** Cash changed hands (CashDesk, from any screen; not for a key that came again). */
    public static function handedOver(CashHandoverResult $result): void
    {
        rescue(fn () => DB::afterCommit(fn () => rescue(fn () => app(self::class)->pushHandover($result))));
    }

    /** Somebody decided about an issue (StaffIssues). */
    public static function issueSettled(CourierSyncIssue $issue): void
    {
        $kind = TelegramOrderMessageKind::ofIssue($issue->reason);
        if ($kind === null || $issue->delivery_id === null) {
            return;
        }
        $deliveryId = $issue->delivery_id;
        rescue(fn () => DB::afterCommit(fn () => rescue(function () use ($deliveryId, $kind) {
            $orderId = Delivery::query()->whereKey($deliveryId)->value('order_id');
            app(CashAsks::class)->edit((int) $orderId, $kind);
        })));
    }

    /** The limit kept $courierId from taking the order (CashRefusals): told once, however often they try. */
    public function refused(int $orderId, int $courierId): void
    {
        [$action, $new] = $this->asks->ask($orderId, TelegramOrderMessageKind::CASH_DUE, $courierId);
        if ($action !== null && $new) {
            $this->tellAsk($action);
        }
    }

    /** An issue about cash was opened; $what: the words of StaffNotices. */
    public function issue(CourierSyncIssue $issue, Delivery $delivery, string $what): void
    {
        $kind = TelegramOrderMessageKind::ofIssue($issue->reason);
        if ($kind === null || !Features::enabledInRequest(Features::COURIER_APP, $delivery->store_id)) {
            return;
        }
        $text = $this->messages->about((string) $delivery->order?->short_code, (int) $issue->courier_id) . ' ' . mb_strtoupper(mb_substr($what, 0, 1)) . mb_substr($what, 1) . ". Muammolar ro'yxatida hal qiling.";
        $this->tell($delivery, $kind, 'issue', 'Kuryer muammosi', $text, "❗ Kuryer muammosi\n{$text}", permissions: [Permission::COURIER_CASH_MANAGE, Permission::ORDERS_CANCEL]);
    }

    /**
     * An account or a limit of the store changed, or a till opened or closed (ReviewCashNotices): its open notices may be over, ask
     * for another sum, or have to say again that money is due.
     */
    public function accountChanged(int $storeId): void
    {
        TelegramOrderMessage::query()->where('store_id', $storeId)->whereIn('kind', [TelegramOrderMessageKind::CASH_DUE->value, TelegramOrderMessageKind::CASH_OWED->value])
            ->orderBy('order_id')->get(['order_id', 'kind'])
            ->unique(fn (TelegramOrderMessage $row) => "{$row->order_id}:{$row->kind->value}")
            // One that fails does not keep the others back
            ->each(fn (TelegramOrderMessage $row) => rescue(fn () => $this->asks->review($row->order_id, $row->kind)));
    }

    /**
     * A delivery moved. $courierId: whose it is, or was until now. Food that is no longer theirs, and that they paid for: the
     * store owes them.
     */
    public function deliveryMoved(int $storeId, string $deliveryUuid, ?int $courierId): void
    {
        if (!Features::enabledInRequest(Features::COURIER_APP, $storeId)) {
            return;
        }
        $delivery = Delivery::query()->with('order')->where('store_id', $storeId)->where('uuid', $deliveryUuid)->first();
        if ($delivery === null || $delivery->order === null) {
            return;
        }
        // The courier's other orders too: what they pay or are owed is one account
        $this->accountChanged($storeId);

        if ($courierId === null || $delivery->cash_held_by === $courierId || !CashOfDelivery::isOurs($delivery)
            || ($delivery->courier_id === $courierId && !($delivery->state === DeliveryState::RELEASED || $delivery->state === DeliveryState::CANCELED
                || ($delivery->state === DeliveryState::FAILED && $delivery->returned_at !== null && $delivery->cash_held_by === null)))
            || !CashOfDelivery::goods($delivery->order, CourierSettings::forStore($storeId)->pay_mode)->isPositive()) {
            return;
        }
        [$action, $new] = $this->asks->ask($delivery->order_id, TelegramOrderMessageKind::CASH_OWED, $courierId);
        if ($action !== null && $new) {
            $this->tellAsk($action);
        }
    }

    private function pushHandover(CashHandoverResult $result): void
    {
        $handover = $result->handover;
        $courier = User::query()->find($handover->courier_id);
        if ($courier === null || !Features::enabledFor(Features::COURIER_APP, (int) $handover->store_id)) {
            return;
        }
        $in = $handover->direction === HandoverDirection::IN;
        $event = $in ? CourierPushEvent::CASH_RECEIVED : CourierPushEvent::CASH_PAID_OUT;
        $sum = CashText::sum(Money::of($handover->counted_amount));
        $this->router->send($courier, new NotificationMessage(NotificationType::COURIER_TASKS, push: new PushContent(
            $in ? 'Pul qabul qilindi' : 'Pul qaytarildi',
            $in ? "Restoran sizdan {$sum} oldi." : "Restoran sizga {$sum} berdi.",
            ['type' => CourierPushEvent::TYPE, 'event' => $event->value, 'amount' => Money::of($handover->counted_amount)->toString(), 'balance' => $result->balance->toString()],
            // Each hand-over is news of its own: a second one does not replace the first
            "courier-cash-{$handover->uuid}",
            $event->channel(),
            now()->getTimestamp() + (int) $event->ttl(),
        )));
    }

    private function tellAsk(TelegramAction $action): void
    {
        $ask = CashAsk::of((string) $action->action);
        $delivery = Delivery::query()->with('order')->where('order_id', $action->order_id)->first();
        if ($ask === null || $delivery === null) {
            return;
        }
        $text = $this->messages->text($action, $ask);
        [$title, $body] = explode("\n", $text, 2);
        // Without the sign in front of the title
        $title = explode(' ', $title, 2)[1];
        $this->tell($delivery, $ask->kind, $ask->kind->value, $title, str_replace("\n", ' ', $body), $text, $this->messages->keyboard($action, $ask));
    }

    /**
     * @param  array<string, mixed>  $keyboard
     * @param  list<Permission>  $permissions  what the matter takes, all of it: whoever lacks one could do nothing about it
     */
    private function tell(Delivery $delivery, TelegramOrderMessageKind $kind, string $event, string $title, string $body, string $chat, array $keyboard = [], array $permissions = [Permission::COURIER_CASH_MANAGE]): void
    {
        $push = new PushContent($title, $body, [
            'type' => 'dispatch',
            'event' => $event,
            'delivery_uuid' => (string) $delivery->uuid,
            'order_uuid' => (string) $delivery->order?->uuid,
        ], "dispatch-{$kind->value}-{$delivery->uuid}");

        [$owners, $staff] = $this->router->withoutBlocked(User::query()->where('store_id', $delivery->store_id)
            ->whereIn('role', array_map(fn (UserRole $role) => $role->value, UserRole::storeRoles())))
            ->orderBy('id')->get()
            ->filter(fn (User $user) => array_filter($permissions, fn (Permission $one) => !$this->permissions->allows($user, $one, $delivery)) === [])
            ->partition(fn (User $user) => $user->role === UserRole::OWNER);

        foreach ([$staff, $owners] as $group) {
            $reached = false;
            foreach ($group as $user) {
                $card = ['store_id' => $delivery->store_id, 'order_id' => $delivery->order_id, 'user_id' => (int) $user->id, 'kind' => $kind->value];
                $reached = $this->router->send($user, new NotificationMessage(NotificationType::COURIER_TASKS,
                    telegram: new TelegramContent($chat, ['reply_markup' => ($keyboard['inline_keyboard'] ?? []) !== [] ? $keyboard : []], card: $card), push: $push)) !== [] || $reached;
            }
            if ($reached) {
                return;
            }
        }
        Log::warning('Nobody of the store could be told about a courier\'s cash', ['store_id' => $delivery->store_id, 'event' => $event, 'delivery_uuid' => $delivery->uuid]);
    }
}
