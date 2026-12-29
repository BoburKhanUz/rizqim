<?php

namespace App\Domain\Courier\Notify;

use App\Domain\Courier\Cash\CashDesk;
use App\Domain\Courier\Cash\CashHandover;
use App\Domain\Courier\Cash\CashText;
use App\Domain\Courier\Enums\TelegramOrderMessageKind;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Domain\Courier\Models\Delivery;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Order;
use App\Models\TelegramAction;
use App\Models\User;
use App\Services\Auth\PermissionService;
use App\Services\Telegram\TelegramMessenger;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;

/**
 * Phase 7, K2-S5 (docs/PHASE7_PLAN.md 5.4): "Pulni oldim: N so'm" under the notice of a courier who must pay before a pickup.
 * The token only proves that the message reached some chat: the store, the permission and the courier app are asked again
 * for whoever pressed. The sum on the button is the sum that is booked, by CashDesk and without a till; when another sum is
 * due by now nothing is booked, and the message gets a new button. The button's token is the key of the hand-over: pressed
 * twice, or by two managers, it is the same money.
 *
 * Whoever presses may have real cash in hand that this press does not book (they took it for two orders, and the first
 * button booked one of them). So a refusal says what is booked, for which order, and what is still due (K2-FN).
 */
class CashButton
{
    private const NOTHING = " Hisobga hech narsa yozilmadi.";

    /** The same after a sum that is booked: only this press was for nothing */
    private const NOT_NOW = ' Hozir hech narsa yozilmadi.';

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
            return $this->alreadyTaken($callbackId, $ask, $this->asked($order));
        }

        $now = $this->asks->review((int) $order->id, TelegramOrderMessageKind::CASH_DUE);
        if ($now === null || (int) $now->id !== (int) $button->id) {
            // Another press of this very button may have booked its money since it was asked for above
            if ($this->messages->handover($button) !== null) {
                return $this->alreadyTaken($callbackId, $ask, $now !== null ? CashAsk::of((string) $now->action) : null);
            }
            // Their message still shows this button: an edit was lost, or two crossed
            $this->asks->edit((int) $order->id, TelegramOrderMessageKind::CASH_DUE);

            return $this->answer($callbackId, 'invalid_transition', $this->instead($button, $order, $ask, $now !== null ? CashAsk::of((string) $now->action) : null));
        }

        try {
            $result = $this->desk->receive(new CashHandover((int) $order->store_id, $ask->courierId, $ask->sum, $staff, CashMessages::key($button)));
        } catch (CourierRefusal $e) {
            // Somebody else took the money, or a part of it, this very moment: the message follows
            $now = $this->asked($order);
            // `busy`: this very button's, by a press that had the account until now
            if ($this->messages->handover($button) !== null) {
                return $this->alreadyTaken($callbackId, $ask, $now);
            }

            return $this->answer($callbackId, 'invalid_transition', $e->getMessage() . self::NOTHING);
        }
        if ($result->replayed) {
            return $this->alreadyTaken($callbackId, $ask, $this->asked($order));
        }

        return $this->answer($callbackId, 'success', CashText::sum($ask->sum) . ' qabul qilindi.', false);
    }

    private function asked(Order $order): ?CashAsk
    {
        $now = $this->asks->review((int) $order->id, TelegramOrderMessageKind::CASH_DUE);

        return $now !== null ? CashAsk::of((string) $now->action) : null;
    }

    /** Why this button books nothing any more. */
    private function instead(TelegramAction $button, Order $order, CashAsk $ask, ?CashAsk $now): string
    {
        $booked = $this->asks->handedOver((int) $order->store_id, $ask);
        $sum = CashText::sum(Money::sum(...$booked->pluck('counted_amount')->all()));
        if ($now === null || $now->courierId !== $ask->courierId) {
            return "Kuryer hozir bu buyurtma uchun pul to'lashi shart emas" . ($booked->isEmpty() ? '.' . self::NOTHING : ": undan olingan {$sum} yozilgan." . self::NOT_NOW);
        }
        if ($booked->isNotEmpty()) {
            return "{$sum}{$this->wentTo($button, $order, $booked, $ask, $now)}. {$this->rest($now)}" . self::NOT_NOW;
        }

        return match (true) {
            !$now->button => 'Kassa ochiq: pulni kassada qabul qiling.',
            !$now->sum->equals($ask->sum) => 'Summa o\'zgardi: endi ' . CashText::sum($now->sum) . '. Yangi tugmani bosing.',
            default => 'Tugma yangilandi. Yangi tugmani bosing.',
        } . self::NOTHING;
    }

    /**
     * Where the money that was booked went.
     *
     * @param  Collection<int, CourierCashHandover>  $booked
     */
    private function wentTo(TelegramAction $button, Order $order, Collection $booked, CashAsk $ask, CashAsk $now): string
    {
        if ($now->state !== CashAsk::SOME && $now->sum->isLessThan($ask->sum)) {
            // A part of this very order's
            return ' yozilgan';
        }
        $buttons = TelegramAction::query()->whereIn('token', $booked->pluck('request_key'))->where('order_id', '!=', $order->id)->with('order:id,short_code')->orderBy('id')->get();
        $codes = $buttons->map(fn (TelegramAction $button) => "#{$button->order?->short_code}")->unique();
        if ($buttons->count() === $booked->count() && $codes->count() <= 2) {
            return ' ' . $codes->implode(', ') . ($codes->count() === 1 ? ' buyurtma' : ' buyurtmalar') . ' uchun yozilgan';
        }

        if ($now->state === CashAsk::SOME) {
            return ' yozilgan, u kuryerning hamma buyurtmasiga yetmaydi';
        }
        // Other food of theirs left since; otherwise it was given back, or the limit is lower now
        $left = Delivery::query()->where('store_id', $order->store_id)->where('courier_id', $ask->courierId)->where('order_id', '!=', $order->id)
            ->where('picked_up_at', '>=', $button->created_at)->exists();

        return $left ? ' yozilgan, u kuryerning boshqa buyurtmasiga ketgan' : ' yozilgan, u bu buyurtmaga yetmaydi';
    }

    private function rest(CashAsk $now): string
    {
        return 'Yana ' . CashText::sum($now->sum) . ' kerak: ' . ($now->button ? "pul sizda bo'lsa, yangi tugmani bosing." : 'kassa ochiq, pulni kassada qabul qiling.');
    }

    /**
     * @return array{status: string}
     */
    private function alreadyTaken(string $callbackId, CashAsk $ask, ?CashAsk $now): array
    {
        return $this->answer($callbackId, 'no_change', 'Bu pul allaqachon qabul qilingan: ' . CashText::sum($ask->sum) . '.'
            . ($now !== null && $now->courierId === $ask->courierId ? " {$this->rest($now)}" : ''));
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
