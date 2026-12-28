<?php

namespace App\Domain\Courier\Notify;

use App\Domain\Courier\Cash\CashDesk;
use App\Domain\Courier\Cash\CashHandover;
use App\Domain\Courier\Cash\CashText;
use App\Domain\Courier\Enums\TelegramOrderMessageKind;
use App\Domain\Courier\Http\CourierRefusal;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Order;
use App\Models\TelegramAction;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Telegram\TelegramMessenger;

/**
 * Phase 7, K2-S5 (docs/PHASE7_PLAN.md 5.4): "Pulni oldim: N so'm" under the notice of a courier who must pay before a pickup.
 * The token only proves that the message reached some chat: the store, the permission and the courier app are asked again
 * for whoever pressed. The sum on the button is the sum that is booked, by CashDesk and without a till; when another sum is
 * due by now nothing is booked, and the message gets a new button. The button's token is the key of the hand-over: pressed
 * twice, or by two managers, it is the same money.
 */
class CashButton
{
    private const NOTHING = " Hisobga hech narsa yozilmadi.";

    public function __construct(
        private readonly TelegramMessenger $telegram,
        private readonly PermissionService $permissions,
        private readonly CashDesk $desk,
        private readonly CashAsks $asks,
        private readonly CashMessages $messages,
    ) {}

    public static function owns(TelegramAction $action): bool
    {
        return CashAsk::of((string) $action->action) !== null;
    }

    /**
     * @return array{status: string}
     */
    public function press(TelegramAction $button, string $callbackId, mixed $telegramUserId): array
    {
        $ask = CashAsk::of((string) $button->action);
        $order = $button->order;
        $staff = $order !== null ? $this->staff($telegramUserId, $order) : null;
        if ($ask === null || $order === null || $staff === null || !$ask->button) {
            return $this->answer($callbackId, 'forbidden', "Sizda kuryerdan pul qabul qilishga ruxsat yo'q!");
        }
        if (!Features::enabledFor(Features::COURIER_APP, (int) $order->store_id)) {
            return $this->answer($callbackId, 'invalid_transition', "Bu tugma endi ishlamaydi: kuryer ilovasi o'chirilgan." . self::NOTHING);
        }
        if ($this->messages->handover($button) !== null) {
            $this->asks->review((int) $order->id, TelegramOrderMessageKind::CASH_DUE);

            return $this->alreadyTaken($callbackId, $ask);
        }

        $now = $this->asks->review((int) $order->id, TelegramOrderMessageKind::CASH_DUE);
        if ($now === null || (int) $now->id !== (int) $button->id) {
            // Their message still shows this button: an edit was lost, or two crossed
            $this->asks->edit((int) $order->id, TelegramOrderMessageKind::CASH_DUE);

            return $this->answer($callbackId, 'invalid_transition', $this->instead($ask, $now !== null ? CashAsk::of((string) $now->action) : null));
        }

        try {
            $result = $this->desk->receive(new CashHandover((int) $order->store_id, $ask->courierId, $ask->sum, $staff, CashMessages::key($button)));
        } catch (CourierRefusal $e) {
            // Somebody else took the money, or a part of it, this very moment: the message follows
            $this->asks->review((int) $order->id, TelegramOrderMessageKind::CASH_DUE);

            return $this->answer($callbackId, 'invalid_transition', $e->getMessage() . self::NOTHING);
        }
        if ($result->replayed) {
            return $this->alreadyTaken($callbackId, $ask);
        }

        return $this->answer($callbackId, 'success', CashText::sum($ask->sum) . ' qabul qilindi.', false);
    }

    /** Why this button books nothing any more. */
    private function instead(CashAsk $ask, ?CashAsk $now): string
    {
        return match (true) {
            $now === null || $now->courierId !== $ask->courierId => "Kuryer hozir bu buyurtma uchun pul to'lashi shart emas.",
            !$now->button => 'Kassa ochiq: pulni kassada qabul qiling.',
            !$now->sum->equals($ask->sum) => 'Summa o\'zgardi: endi ' . CashText::sum($now->sum) . '. Yangi tugmani bosing.',
            default => 'Tugma yangilandi. Yangi tugmani bosing.',
        } . self::NOTHING;
    }

    /**
     * @return array{status: string}
     */
    private function alreadyTaken(string $callbackId, CashAsk $ask): array
    {
        return $this->answer($callbackId, 'no_change', 'Bu pul allaqachon qabul qilingan: ' . CashText::sum($ask->sum) . '.');
    }

    /**
     * @return array{status: string}
     */
    private function answer(string $callbackId, string $status, string $text, bool $alert = true): array
    {
        $this->telegram->answerCallbackQuery($callbackId, $text, $alert);

        return ['status' => $status];
    }

    /** The account of this Telegram user in the order's store, not blocked, that manages the couriers' cash in the order's branch. */
    private function staff(mixed $telegramUserId, Order $order): ?User
    {
        if (!is_scalar($telegramUserId) || (string) $telegramUserId === '') {
            return null;
        }
        $staff = User::query()->where('telegram_id', (string) $telegramUserId)->where('store_id', $order->store_id)->whereNull('blocked_at')
            ->whereIn('role', array_map(fn (UserRole $role) => $role->value, UserRole::storeRoles()))->orderBy('id')->first();

        return $staff !== null && $this->permissions->allows($staff, Permission::COURIER_CASH_MANAGE, $order) ? $staff : null;
    }
}
