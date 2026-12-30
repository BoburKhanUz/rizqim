<?php

namespace App\Domain\Courier\Notify;

use App\Domain\Courier\Enums\FailureDecision;
use App\Domain\Courier\Http\CourierRefusal;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Staff\StaffDeliveries;
use App\Enums\UserRole;
use App\Features\Features;
use App\Models\Order;
use App\Models\TelegramAction;
use App\Models\User;
use App\Services\Telegram\TelegramMessenger;

/**
 * Phase 7, K1-S2 (docs/PHASE7_PLAN.md 5.2 moves 9, 11): "Qayta urinish" and "Bekor qilish" under the notice of a failed
 * delivery (StaffNotices). The token only proves that the message reached some chat: who pressed must be staff of the
 * order's store holding the decision's own permission, exactly as on POST /dispatch/deliveries/{uuid}/resolve-failure,
 * which decides by the same service. Token, expiry and order are TelegramCallbackHandler's checks.
 */
class FailureButtons
{
    /** Also after a loss: the refusal is the same */
    private const GO_AGAIN_TEXT = "Ovqat endi kuryerda emas. Hamkor paneli yoki Mini App'da buyurtmani yana jo'nating yoki bekor qiling.";

    public function __construct(
        private readonly TelegramMessenger $telegram,
        private readonly StaffDeliveries $deliveries,
    ) {}

    /**
     * @return 'success'|'forbidden'|'invalid_transition'
     */
    public function press(FailureDecision $decision, Order $order, string $callbackId, mixed $telegramUserId, mixed $chatId, mixed $messageId): string
    {
        $staff = $this->staff($telegramUserId, $order);
        $delivery = Delivery::query()->where('order_id', $order->id)->first();
        if ($staff === null) {
            return $this->refuse($callbackId);
        }
        if ($delivery === null || !Features::enabledFor(Features::COURIER_APP, (int) $order->store_id)) {
            $this->telegram->answerCallbackQuery($callbackId, "Bu tugma endi ishlamaydi: buyurtmani ro'yxatdan oching.", true);

            return 'invalid_transition';
        }

        try {
            $this->deliveries->resolveFailure($staff, (string) $delivery->uuid, $decision, null, null);
        } catch (CourierRefusal $e) {
            // Another branch's order is as forbidden here as one without the permission
            if (in_array($e->status, [403, 404], true)) {
                return $this->refuse($callbackId);
            }
            // The refusal's own sentence offers a new order only, but this one can go out again (StaffDeliveries::reassign)
            $this->telegram->answerCallbackQuery($callbackId, $e->reason === 'already_returned' ? self::GO_AGAIN_TEXT : $e->getMessage(), true);

            return 'invalid_transition';
        }

        // Both buttons of the notice, in every chat it went to: the decision is made
        TelegramAction::query()->where('order_id', $order->id)->whereIn('action', [StaffNotices::RETRY, StaffNotices::CANCEL])->whereNull('used_at')->update(['used_at' => now()]);
        if (is_scalar($chatId) && is_scalar($messageId)) {
            $this->telegram->editMessageReplyMarkup((string) $chatId, (string) $messageId, ['inline_keyboard' => []]);
        }
        $this->telegram->answerCallbackQuery($callbackId, $decision === FailureDecision::RETRY ? 'Kuryer qayta boradi.' : "Buyurtma bekor qilindi: kuryer ovqatni qaytaradi.");

        return 'success';
    }

    /** @return 'forbidden' */
    private function refuse(string $callbackId): string
    {
        $this->telegram->answerCallbackQuery($callbackId, "Sizda bu buyurtma bo'yicha amal bajarishga ruxsat yo'q!", true);

        return 'forbidden';
    }

    /** Any staff account of the order's store behind this Telegram user, not blocked: a cashier may hold the permission. */
    private function staff(mixed $telegramUserId, Order $order): ?User
    {
        if (!is_scalar($telegramUserId) || (string) $telegramUserId === '') {
            return null;
        }

        return User::query()->where('telegram_id', (string) $telegramUserId)->where('store_id', $order->store_id)->whereNull('blocked_at')
            ->whereIn('role', array_map(fn (UserRole $role) => $role->value, UserRole::storeRoles()))->orderBy('id')->first();
    }
}
