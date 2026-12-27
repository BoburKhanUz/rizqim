<?php

namespace App\Domain\Courier\Confirmation;

use App\Domain\Courier\Contracts\CodeCheck;
use App\Domain\Courier\Contracts\DeliveryConfirmation;
use App\Domain\Courier\Enums\ConfirmationMode;
use App\Domain\Courier\Models\CourierSettings;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderChannel;
use App\Models\Order;
use App\Models\User;
use App\Services\Order\OrderQueryService;
use LogicException;

/**
 * Phase 7, K1-S1 (docs/PHASE7_PLAN.md Z4, Z5): the customer's code, HMAC(COURIER_CODE_KEY, order uuid) mod 10^digits.
 * Computed when it is needed, never stored, logged or journalled.
 */
class HmacDeliveryConfirmation implements DeliveryConfirmation
{
    /** Without a key no code can be shown to a customer: new deliveries of such a server ask for none. */
    public function mode(int $storeId): ConfirmationMode
    {
        return $this->key() === null ? ConfirmationMode::NONE : CourierSettings::forStore($storeId)->confirmation;
    }

    public function modeFor(Order $order): ConfirmationMode
    {
        $mode = $this->mode((int) $order->store_id);

        return $mode === ConfirmationMode::CODE && !self::customerSeesCode($order) ? ConfirmationMode::NONE : $mode;
    }

    /** Whether somebody reads `delivery_code` of the order: the list of a customer's own orders carries it, no other does. */
    private static function customerSeesCode(Order $order): bool
    {
        if (!in_array($order->channel->value, OrderChannel::customerValues(), true)) {
            return false;
        }
        $customer = User::query()->find($order->user_id);

        return $customer !== null && app(OrderQueryService::class)->listsOwnOrders($customer) && !$customer->isBlocked()
            // The Mini App knows the account by its Telegram, the app by its proven phone
            && (filled($customer->telegram_id) || $customer->phone_verified_at !== null);
    }

    public function codeFor(Order $order): ?string
    {
        if ($this->key() === null) {
            return null;
        }
        $delivery = Delivery::query()->where('order_id', $order->id)->first();

        return $delivery !== null && $delivery->confirm_mode === ConfirmationMode::CODE && !$delivery->state->isFinal()
            ? $this->code((string) $order->uuid)
            : null;
    }

    public function verify(Delivery $delivery, ?string $code): CodeCheck
    {
        if ($delivery->confirm_mode === ConfirmationMode::NONE) {
            return CodeCheck::passed();
        }
        $max = (int) config('courier.confirmation.max_attempts');
        if ($delivery->code_attempts >= $max) {
            return CodeCheck::locked();
        }
        $code = trim((string) $code);
        if ($code === '') {
            return CodeCheck::required();
        }
        if (hash_equals($this->code((string) $delivery->order->uuid), $code)) {
            return CodeCheck::passed();
        }

        // The app shows the tries left: a write like any other raises the version
        $delivery->code_attempts++;
        $delivery->version++;
        $delivery->save();

        return $delivery->code_attempts >= $max ? CodeCheck::locked() : CodeCheck::invalid($max - $delivery->code_attempts);
    }

    private function code(string $orderUuid): string
    {
        $key = $this->key() ?? throw new LogicException('COURIER_CODE_KEY is empty: a delivery in code mode cannot be confirmed.');
        $digits = (int) config('courier.confirmation.digits');
        // 60 bits of the digest: far more than the digits need, and an integer PHP holds
        $number = (int) hexdec(substr(hash_hmac('sha256', strtolower($orderUuid), $key), 0, 15));

        return str_pad((string) ($number % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    private function key(): ?string
    {
        $key = config('courier.confirmation.code_key');

        return is_string($key) && $key !== '' ? $key : null;
    }
}
