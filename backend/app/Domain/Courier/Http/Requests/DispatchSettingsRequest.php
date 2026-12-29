<?php

namespace App\Domain\Courier\Http\Requests;

use App\Domain\Courier\Enums\ConfirmationMode;
use App\Domain\Courier\Enums\EndShiftWithCash;
use App\Domain\Courier\Enums\OfferMode;
use App\Domain\Courier\Enums\CourierPayMode;
use App\Domain\Courier\Models\CourierSettings;
use App\Rules\WholeSom;
use Illuminate\Validation\Rule;

/**
 * PUT /dispatch/settings (7.3): any subset of the store's courier settings; what is left out stays. The bounds are
 * config/courier.php `bounds` (the table's CHECK holds the same).
 */
class DispatchSettingsRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // An amount saved with tiyin before WholeSom may come back unchanged
        $storeId = $this->user()?->store_id;
        $saved = $storeId !== null ? CourierSettings::forStore((int) $storeId) : null;

        return [
            /** assign: the order is the courier's at once; offer: the courier accepts or declines. */
            'offer_mode' => ['sometimes', Rule::enum(OfferMode::class)],
            /** Seconds an offer waits: 60–900. */
            'offer_timeout_s' => 'sometimes|integer|' . self::between('offer_timeout_s'),
            'decline_enabled' => 'sometimes|boolean',
            /** none, or code: the customer's 4-digit code. */
            'confirmation' => ['sometimes', Rule::enum(ConfirmationMode::class)],
            /** A courier may pick up only an order the kitchen finished. */
            'pickup_requires_ready' => 'sometimes|boolean',
            /** Orders a courier may carry at once: 1–10. */
            'max_active' => 'sometimes|integer|' . self::between('max_active'),
            /** Seconds at the door before "could not deliver": 300–1200. */
            'fail_wait_s' => 'sometimes|integer|' . self::between('fail_wait_s'),
            /** Seconds after a failure before the courier may bring the food back: 300–3600. */
            'fail_return_after_s' => 'sometimes|integer|' . self::between('fail_return_after_s'),
            /** Metres from the address within which "I am there" needs no second confirmation: 50–1000. */
            'arrival_radius_m' => 'sometimes|integer|' . self::between('arrival_radius_m'),
            'tracking_required' => 'sometimes|boolean',
            'track_idle' => 'sometimes|boolean',
            'end_shift_with_cash' => ['sometimes', Rule::enum(EndShiftWithCash::class)],
            'pay_mode' => ['sometimes', Rule::enum(CourierPayMode::class)],
            /** Whole so'm per delivery (pay_mode per_delivery). */
            'pay_amount' => ['sometimes', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999', new WholeSom($saved?->pay_amount)],
            /** K2: the store's money a courier may hold before paying in, whole so'm; 0 (the default): a cash order is paid for before the pickup. */
            'cash_limit' => ['sometimes', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999', new WholeSom($saved?->cash_limit)],
        ];
    }

    public static function between(string $field): string
    {
        [$min, $max] = (array) config("courier.bounds.{$field}");

        return "between:{$min},{$max}";
    }
}
