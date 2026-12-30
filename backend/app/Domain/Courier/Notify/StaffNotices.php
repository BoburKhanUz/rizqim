<?php

namespace App\Domain\Courier\Notify;

use App\Domain\Courier\Enums\CourierIssueReason;
use App\Domain\Courier\Enums\CourierShiftEndReason;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\FailReason;
use App\Domain\Courier\Enums\FailureDecision;
use App\Domain\Courier\Enums\TelegramOrderMessageKind;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Staff\SilentCouriers;
use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Store;
use App\Models\TelegramAction;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Notifications\NotificationMessage;
use App\Services\Notifications\NotificationRouter;
use App\Services\Notifications\TelegramContent;
use App\Services\Push\PushContent;
use App\Services\Telegram\TelegramMessenger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Phase 7, K1-S2: what the store's staff are told about deliveries: whoever may hand out couriers there
 * (`orders.assign_courier` in the order's branch). The owner hears when none of them can be reached, the store's own
 * Telegram chat when the owner cannot either: an order that waits for somebody never waits in silence.
 *
 * Called after the commit (CourierNotices). Plain text, no Markdown; never the customer's name, phone or address.
 */
class StaffNotices
{
    /** TelegramAction.action of the buttons under "could not be delivered" (FailureButtons handles the press) */
    public const RETRY = 'delivery_retry';

    public const CANCEL = 'delivery_cancel';

    public function __construct(
        private readonly NotificationRouter $router,
        private readonly PermissionService $permissions,
        private readonly TelegramMessenger $telegram,
    ) {}

    public function offersExhausted(int $deliveryId): void
    {
        $delivery = $this->delivery($deliveryId);
        // Somebody has it again meanwhile
        if ($delivery === null || $delivery->state !== DeliveryState::RELEASED) {
            return;
        }
        $this->tell($delivery, 'offers_exhausted', 'Kuryer kerak', "{$this->code($delivery)}: buyurtmani hech bir kuryer olmadi. Kuryerni o'zingiz biriktiring.", '🔔');
    }

    public function deliveryFailed(int $deliveryId): void
    {
        $delivery = $this->delivery($deliveryId);
        if ($delivery === null || $delivery->state !== DeliveryState::FAILED) {
            return;
        }
        $why = match ($delivery->fail_reason) {
            FailReason::ABSENT => "mijoz joyida yo'q yoki javob bermadi",
            FailReason::REFUSED => 'mijoz buyurtmani olmadi',
            FailReason::WRONG_ADDRESS => "manzil noto'g'ri",
            null => "sabab ko'rsatilmagan",
        };
        $courier = $delivery->courier?->name;
        $this->tell($delivery, 'delivery_failed', "Yetkazib bo'lmadi", "{$this->code($delivery)}: {$why}." . ($courier !== null ? " Kuryer: {$courier}." : '') . ' Qaror qabul qiling.', '⚠️', $this->buttons($delivery));
    }

    public function syncIssue(int $issueId): void
    {
        $issue = CourierSyncIssue::query()->find($issueId);
        $delivery = $issue?->delivery_id !== null ? $this->delivery($issue->delivery_id) : null;
        if ($issue === null || $issue->resolved_at !== null || $delivery === null) {
            return;
        }
        $what = match ($issue->reason) {
            CourierIssueReason::TOO_OLD => 'kuryer ilovasidan juda eski yozuv keldi',
            CourierIssueReason::NOT_ASSIGNED => "buyurtma olib qo'yilgan kuryerdan yozuv keldi",
            CourierIssueReason::ORDER_CANCELED => "bekor qilingan buyurtma bo'yicha kuryerdan yozuv keldi",
            CourierIssueReason::UNPAID_ONLINE => "onlayn to'lanmagan buyurtma topshirildi",
            CourierIssueReason::CODE_MISMATCH => "buyurtma to'g'ri kodsiz topshirildi",
            CourierIssueReason::OVER_LIMIT => "kuryer naqd pul limitidan oshib buyurtmani olib ketdi",
            CourierIssueReason::CASH_UNSETTLED => "buyurtma puli kuryer hisobiga yozilmagan",
            CourierIssueReason::LOST_THEN_DELIVERED => "yo'qolgan deb belgilangan buyurtma topshirildi",
        };
        // K2: an issue about cash goes to whoever manages the couriers' cash
        if (TelegramOrderMessageKind::ofIssue($issue->reason) !== null) {
            app(CashNotices::class)->issue($issue, $delivery, $what);

            return;
        }
        $this->tell($delivery, 'issue', 'Kuryer muammosi', "{$this->code($delivery)}: {$what}. Muammolar ro'yxatida hal qiling.", '❗', subject: $issue);
    }

    public function needsReassign(int $shiftId): void
    {
        $shift = CourierShift::query()->with('courier:id,name')->find($shiftId);
        if ($shift === null || !$shift->needs_reassign) {
            return;
        }
        $waiting = Delivery::query()->with('order:id,short_code')->where('store_id', $shift->store_id)->where('courier_id', $shift->courier_id)->taken()
            ->orderBy('id')->get();
        $codes = $waiting->map(fn (Delivery $delivery) => $this->code($delivery))->implode(', ');
        $name = $shift->courier->name ?? 'Kuryer';
        $text = $waiting->every(fn (Delivery $delivery) => $delivery->isOnTheWay())
            ? "{$name} tizimdan chiqdi, yo'ldagi buyurtmalari bor: {$codes}. Ularni boshqa kuryerga bering."
            : "{$name} tizimdan chiqdi, tugallanmagan buyurtmalari bor: {$codes}. Kuryer bilan bog'laning yoki ularni boshqa kuryerga bering.";
        $this->send((int) $shift->store_id, $shift, 'Kuryer chiqib ketdi', $text, '⚠️', new PushContent('Kuryer chiqib ketdi', $text,
            ['type' => 'dispatch', 'event' => 'needs_reassign'], "dispatch-shift-{$shift->uuid}"));
    }

    /** K3-F2: the shift is past its most hours and something accepted is not finished. Nothing is said when that is over meanwhile. */
    public function shiftOverHours(int $shiftId): void
    {
        $shift = CourierShift::query()->with('courier:id,name')->find($shiftId);
        if ($shift === null || !$shift->isOpen() || $shift->over_hours_at === null) {
            return;
        }
        $left = Delivery::query()->with('order:id,short_code')->where('store_id', $shift->store_id)->where('courier_id', $shift->courier_id)->taken()
            ->orderBy('id')->get();
        if ($left->isEmpty()) {
            return;
        }
        $codes = $left->map(fn (Delivery $delivery) => $this->code($delivery))->implode(', ');
        $name = $shift->courier->name ?? 'Kuryer';
        $hours = (int) config('courier.shift.max_hours');
        $text = "{$name} smenasi {$hours} soatdan oshdi, tugallanmagan buyurtmalari bor: {$codes}. Unga yangi taklif bormaydi, smena shu buyurtmalar tugagach o'zi yopiladi."
            . " Kuryer bilan bog'laning yoki ularni boshqa kuryerga bering.";
        $this->send((int) $shift->store_id, $shift, 'Kuryer smenasi uzaydi', $text, '⏰', new PushContent('Kuryer smenasi uzaydi', $text,
            ['type' => 'dispatch', 'event' => 'shift_over_hours'], "dispatch-shift-{$shift->uuid}"));
    }

    /**
     * K3: no signal from the phone of a courier who is on the way or has accepted an order (it stays theirs until the staff
     * give it to somebody: the food may be with them already, unsent), who holds food of an order that is not theirs to
     * deliver any more, or who has the store's money and whose shift ended for it (`stale`). Silent about it when none is so any
     * more. That there is money is said, never how much: not everybody who hands out couriers may see the cash.
     */
    public function courierSilent(int $shiftId): void
    {
        $shift = CourierShift::query()->with('courier:id,name')->find($shiftId);
        if ($shift === null) {
            return;
        }
        $name = $shift->courier->name ?? 'Kuryer';
        $money = SilentCouriers::holdsMoney($shift);
        if (!$shift->isOpen()) {
            if ($shift->end_reason === CourierShiftEndReason::STALE && $money) {
                $this->silent($shift, "{$name} telefonidan signal kelmadi, smenasi yopildi. Unda restoran puli bor. Kuryerga qo'ng'iroq qiling.");
            }

            return;
        }
        [$away, $waiting] = Delivery::query()->with('order:id,short_code')->where('store_id', $shift->store_id)->where('courier_id', $shift->courier_id)->taken()
            ->orderBy('id')->get()->partition(fn (Delivery $delivery) => $delivery->isOnTheWay());
        $food = Delivery::query()->with('order:id,short_code')->where('store_id', $shift->store_id)->foodLeftWith([(int) $shift->courier_id])->orderBy('id')->get();
        if ($away->isEmpty() && $waiting->isEmpty() && $food->isEmpty()) {
            return;
        }
        $codes = fn (Collection $deliveries): string => $deliveries->map(fn (Delivery $delivery) => $this->code($delivery))->implode(', ');
        $text = "{$name} telefonidan signal kelmayapti."
            . ($away->isNotEmpty() ? " Yo'ldagi buyurtmalari: {$codes($away)}." : '')
            . ($waiting->isNotEmpty() ? " Hali olib ketilmagan buyurtmalari: {$codes($waiting)}." : '')
            . ($food->isNotEmpty() ? " Ovqati unda qolgan buyurtmalar: {$codes($food)}." : '')
            . ($money ? " Unda restoran puli bor." : '')
            . " Kuryerga qo'ng'iroq qiling." . ($waiting->isNotEmpty() ? " Buyurtma hali restoranda bo'lsa, uni boshqa kuryerga berishingiz mumkin." : '');
        $this->silent($shift, $text);
    }

    private function silent(CourierShift $shift, string $text): void
    {
        $this->send((int) $shift->store_id, $shift, "Kuryer bilan aloqa yo'q", $text, '📡', new PushContent("Kuryer bilan aloqa yo'q", $text,
            ['type' => 'dispatch', 'event' => 'courier_silent'], "dispatch-silent-{$shift->uuid}"));
    }

    /** What a button decides. */
    public static function decision(string $action): ?FailureDecision
    {
        return match ($action) {
            self::RETRY => FailureDecision::RETRY,
            self::CANCEL => FailureDecision::CANCEL,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $keyboard
     */
    private function tell(Delivery $delivery, string $event, string $title, string $text, string $sign, array $keyboard = [], ?Model $subject = null): void
    {
        $this->send((int) $delivery->store_id, $subject ?? $delivery, $title, $text, $sign, new PushContent($title, $text, [
            'type' => 'dispatch',
            'event' => $event,
            'delivery_uuid' => (string) $delivery->uuid,
            'order_uuid' => (string) $delivery->order?->uuid,
        ], "dispatch-{$delivery->uuid}"), $keyboard);
    }

    /**
     * @param  Model  $subject  a row with the store and the branch it is about (the permission is asked for it)
     * @param  array<string, mixed>  $keyboard
     */
    private function send(int $storeId, Model $subject, string $title, string $text, string $sign, PushContent $push, array $keyboard = []): void
    {
        $chat = "{$sign} {$title}\n{$text}";
        $message = new NotificationMessage(NotificationType::COURIER_TASKS, telegram: new TelegramContent($chat, ['reply_markup' => $keyboard]), push: $push);

        [$owners, $staff] = $this->router->withoutBlocked(User::query()->where('store_id', $storeId)
            ->whereIn('role', array_map(fn (UserRole $role) => $role->value, UserRole::storeRoles())))
            ->orderBy('id')->get()
            ->filter(fn (User $user) => $this->permissions->allows($user, Permission::ORDERS_ASSIGN_COURIER, $subject))
            ->partition(fn (User $user) => $user->role === UserRole::OWNER);

        foreach ([$staff, $owners] as $group) {
            $reached = false;
            foreach ($group as $user) {
                $reached = $this->router->send($user, $message) !== [] || $reached;
            }
            if ($reached) {
                return;
            }
        }

        $storeChat = Store::query()->whereKey($storeId)->value('telegram_admin_chat_id');
        if (filled($storeChat) && $this->telegram->isConfigured()) {
            $this->telegram->sendMessage((string) $storeChat, $chat, ['reply_markup' => $keyboard]);

            return;
        }
        Log::warning('Nobody of the store could be told about a delivery', ['store_id' => $storeId, 'event' => $push->data['event'] ?? null, 'delivery_uuid' => $push->data['delivery_uuid'] ?? null]);
    }

    /**
     * One pair of buttons at a time: those of an earlier failure of the order would decide about this one.
     *
     * @return array<string, mixed>
     */
    private function buttons(Delivery $delivery): array
    {
        TelegramAction::query()->where('order_id', $delivery->order_id)->whereIn('action', [self::RETRY, self::CANCEL])->whereNull('used_at')->delete();
        $button = fn (string $text, string $action) => ['text' => $text, 'callback_data' => TelegramAction::create([
            'order_id' => $delivery->order_id, 'action' => $action, 'token' => Str::random(32), 'expires_at' => now()->addHours(24),
        ])->token];

        return ['inline_keyboard' => [[$button('🔁 Qayta urinish', self::RETRY), $button('❌ Bekor qilish', self::CANCEL)]]];
    }

    private function delivery(int $id): ?Delivery
    {
        return Delivery::query()->with(['order:id,uuid,short_code', 'courier:id,name'])->find($id);
    }

    private function code(Delivery $delivery): string
    {
        return '#' . $delivery->order?->short_code;
    }
}
