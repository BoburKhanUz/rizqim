<?php

namespace App\Domain\Courier\Models;

use App\Domain\Courier\Enums\ConfirmationMode;
use App\Domain\Courier\Enums\EndShiftWithCash;
use App\Domain\Courier\Enums\OfferMode;
use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Enums\CourierPayMode;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * Phase 7, K1 (docs/PHASE7_PLAN.md section 6): a store's courier settings, one row per store that saved them. A store
 * without a row reads the defaults of config/courier.php (forStore()). Changed through PUT /dispatch/settings only
 * (staff.manage, audited). Under row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property int $store_id
 * @property OfferMode $offer_mode
 * @property int $offer_timeout_s
 * @property bool $decline_enabled
 * @property ConfirmationMode $confirmation
 * @property bool $pickup_requires_ready
 * @property int $max_active
 * @property int $fail_wait_s
 * @property int $fail_return_after_s
 * @property int $arrival_radius_m
 * @property bool $tracking_required
 * @property bool $track_idle
 * @property EndShiftWithCash $end_shift_with_cash
 * @property CourierPayMode $pay_mode
 * @property string $pay_amount
 * @property string $cash_limit
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class CourierSettings extends Model
{
    use BelongsToStore;

    /** What a store may change, in the order of GET /dispatch/settings */
    public const FIELDS = [
        'offer_mode', 'offer_timeout_s', 'decline_enabled', 'confirmation', 'pickup_requires_ready', 'max_active', 'fail_wait_s',
        'fail_return_after_s', 'arrival_radius_m', 'tracking_required', 'track_idle', 'end_shift_with_cash', 'pay_mode', 'pay_amount',
        'cash_limit',
    ];

    protected $table = 'courier_settings';

    protected $fillable = [
        'store_id', 'offer_mode', 'offer_timeout_s', 'decline_enabled', 'confirmation', 'pickup_requires_ready', 'max_active',
        'fail_wait_s', 'fail_return_after_s', 'arrival_radius_m', 'tracking_required', 'track_idle', 'end_shift_with_cash', 'pay_mode',
        'pay_amount', 'cash_limit', 'created_at', 'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'offer_mode' => OfferMode::class,
            'offer_timeout_s' => 'integer',
            'decline_enabled' => 'boolean',
            'confirmation' => ConfirmationMode::class,
            'pickup_requires_ready' => 'boolean',
            'max_active' => 'integer',
            'fail_wait_s' => 'integer',
            'fail_return_after_s' => 'integer',
            'arrival_radius_m' => 'integer',
            'tracking_required' => 'boolean',
            'track_idle' => 'boolean',
            'end_shift_with_cash' => EndShiftWithCash::class,
            'pay_mode' => CourierPayMode::class,
            'pay_amount' => 'decimal:2',
            'cash_limit' => 'decimal:2',
        ];
    }

    /**
     * What the delivery's courier goes by: the store's settings, or RIZQIM's own for its courier (config/fleet.php `settings`):
     * they work for every store by one set of rules. Not for what the store decides whoever carries (confirmation, the kitchen).
     */
    public static function forDelivery(Delivery $delivery): self
    {
        return $delivery->courier_kind === CourierKind::FLEET ? self::ofFleet((int) $delivery->store_id) : self::forStore((int) $delivery->store_id);
    }

    /** RIZQIM's own rules, for a delivery of $storeId or for none */
    public static function ofFleet(?int $storeId = null): self
    {
        return (new self)->forceFill(['store_id' => $storeId, 'decline_enabled' => true] + (array) config('fleet.settings') + (array) config('courier.settings'));
    }

    /**
     * The store's settings: its row, or an unsaved one holding the defaults (config/courier.php `settings`). Reads
     * only: nothing is written for a store that never changed a setting.
     */
    public static function forStore(int $storeId): self
    {
        // The store is named here; inside a tenant request the store scope says the same
        return self::query()->where('store_id', $storeId)->first()
            ?? (new self)->forceFill(['store_id' => $storeId] + (array) config('courier.settings'));
    }
}
