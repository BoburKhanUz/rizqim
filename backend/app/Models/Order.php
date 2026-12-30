<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cast attributes, declared because Larastan does not read casts from the casts() method:
 *
 * @property \App\Enums\OrderStatus $status
 * @property \App\Enums\PaymentStatus $payment_status
 * @property \App\Enums\OrderType $order_type
 * @property array<string, mixed>|null $shipping_address
 * @property array<string, mixed>|null $seller_snapshot Wave P: App\Domain\Receipts\SellerDetails when placed
 * @property numeric-string $subtotal
 * @property numeric-string $delivery_price
 * @property numeric-string $discount
 * @property numeric-string $total_price
 * @property numeric-string $commission_amount
 * @property string|null $commission_channel P4-21: App\Enums\CommissionChannel value at checkout (null before Billing v2)
 * @property numeric-string|null $commission_rate P4-21: the percent charged at checkout
 * @property \Illuminate\Support\Carbon|null $settlement_failed_at
 * @property int $settlement_attempts
 * @property \Illuminate\Support\Carbon|null $store_refund_review_at Wave P: a provider refund of the store's own cashbox waits for a manager (StoreRefundReview)
 * @property \App\Enums\CancelReason|null $cancel_reason
 * @property string|null $cancel_note
 * @property int|null $cancelled_by
 * @property \App\Enums\OrderChannel $channel
 * @property numeric-string $service_charge_amount
 * @property numeric-string $place_fee_amount
 * @property int|null $guests_count
 * @property int|null $delivery_zone_id
 * @property numeric-string|null $delivery_zone_price
 * @property numeric-string|null $delivery_min_order_amount
 * @property array<string, mixed>|null $delivery_fee_breakdown what a fee by the kilometre was counted from (DeliveryQuote::breakdown)
 * @property string|null $delivery_by `rizqim`: placed and priced as one RIZQIM delivers (App\Domain\Fleet\FleetDelivery)
 *
 * P3-12: POS hall orders (hall, table, waiter, terminal, optimistic lock, room fee and minimum spend lines)
 * @property int|null $hall_id
 * @property int|null $table_id
 * @property int|null $waiter_id
 * @property int|null $device_id
 * @property int $version
 * @property numeric-string $room_fee_amount
 * @property numeric-string $min_spend_topup_amount
 *
 * P3-18: shift, business day, queue number, bill lock and close (App\Domain\Pos\Billing, App\Domain\Pos\Shifts)
 * @property int|null $shift_id
 * @property \Illuminate\Support\Carbon|null $business_date
 * @property int|null $queue_number
 * @property \Illuminate\Support\Carbon|null $bill_locked_at
 * @property \Illuminate\Support\Carbon|null $bill_requested_at a waiter asked the till for the bill (P3-26)
 * @property int|null $bill_requested_by
 * @property \Illuminate\Support\Carbon|null $closed_at
 *
 * P3-17: the booking the order was opened from ("Keldi") and when a pre-order is due
 * @property int|null $booking_id
 * @property \Illuminate\Support\Carbon|null $due_at
 * @property numeric-string $packaging_amount P6-34
 * @property array<int, array<string, mixed>>|null $packaging_lines P6-34: App\Domain\Pos\Takeaway\PackagingRules::LINE
 * @property \Illuminate\Support\Carbon|null $pickup_at P6-34: a pickup for later (ScheduledPickup)
 * @property \Illuminate\Support\Carbon|null $payment_due_at the time to pay online ends before the usual one (PaymentWindow)
 * @property \Illuminate\Support\Carbon|null $store_decides_from paid while the store was closed: it answers from then on (PaymentWindow)
 * @property \Illuminate\Support\Carbon|null $store_asked_at when it was asked to (AskStoreAtOpeningJob)
 * @property \Illuminate\Support\Carbon|null $ready_alert_at when the managers and the owner were told that nobody carries it (ReadyWaitingJob)
 * @property int|null $self_by who of the staff sent it off and carries it themself (App\Domain\Delivery\SelfDelivery)
 * @property numeric-string|null $self_cash the cash they were given for it (App\Domain\Pos\Shifts\SelfDeliveryCash)
 * @property int|null $self_cash_shift_id the shift whose Z that cash stands in; null: in none yet
 * @property \Illuminate\Support\Carbon|null $kitchen_fire_at
 * @property \Illuminate\Support\Carbon|null $kitchen_fired_at
 *
 * P3 integration fix: when the owner was told the hall order is open too long (once per order, R20)
 * @property \Illuminate\Support\Carbon|null $long_open_alerted_at
 *
 * P3-31: an order a till sold offline and synced later (App\Domain\Pos\Sync)
 * @property string|null $local_number
 * @property \Illuminate\Support\Carbon|null $offline_created_at
 * @property \Illuminate\Support\Carbon|null $synced_at
 * @property array<int, array<string, mixed>>|null $sync_flags
 *
 * P3-37: a discount given at the till; `discount` above is the amount it comes to (App\Domain\Pos\Orders)
 * @property string|null $discount_kind percent|amount
 * @property numeric-string|null $discount_value
 * @property string|null $discount_reason
 * @property int|null $discount_by
 *
 * P6-13: the pickup queue of a counter order with a queue number (App\Domain\Pos\Orders\PickupQueue)
 * @property string|null $pickup_status preparing|ready|handed
 * @property \Illuminate\Support\Carbon|null $pickup_ready_at
 * @property \Illuminate\Support\Carbon|null $pickup_called_at
 * @property int $pickup_call_count
 * @property \Illuminate\Support\Carbon|null $pickup_handed_at
 * @property string|null $table_label P6-25: the table plate of a counter order carried to the table (kafe)
 * @property string|null $fiscal_route Wave F: ofd_marketplace|payment_provider, fixed at checkout (MarketplaceFiscalRoute)
 */
class Order extends Model
{
    use BelongsToStore;
    use SoftDeletes;
    use \App\Traits\HasPublicUuid;
    
    // Wave M1: every column but id, listed (a $guarded list made Eloquent read the table's columns once per request).
    // A new column must be added here, or mass assignment drops it: ModelFillableTest fails until it is.
    protected $fillable = [
        'uuid', 'short_code', 'store_id', 'user_id', 'status', 'payment_status', 'order_type', 'subtotal',
        'delivery_price', 'total_price', 'currency', 'notes', 'shipping_address', 'created_at', 'updated_at',
        'deleted_at', 'payment_method', 'courier_id', 'commission_amount', 'branch_id', 'address_id', 'manager_id',
        'payment_owner', 'discount', 'promo_code_id', 'settlement_failed_at', 'settlement_error',
        'settlement_attempts', 'store_refund_review_at', 'cancel_reason', 'cancel_note', 'cancelled_by', 'channel', 'external_id',
        'service_charge_amount', 'place_fee_amount', 'guests_count', 'hall_ref', 'table_ref', 'delivery_zone_id',
        'delivery_zone_name', 'delivery_zone_price', 'delivery_min_order_amount', 'hall_id', 'table_id', 'waiter_id',
        'device_id', 'version', 'room_fee_amount', 'min_spend_topup_amount', 'booking_id', 'due_at', 'shift_id',
        'business_date', 'queue_number', 'bill_locked_at', 'closed_at', 'long_open_alerted_at', 'bill_requested_at',
        'bill_requested_by', 'local_number', 'offline_created_at', 'synced_at', 'sync_flags', 'discount_kind',
        'discount_value', 'discount_reason', 'discount_by', 'commission_channel', 'commission_rate', 'fiscalized_by',
        'pickup_status', 'pickup_ready_at', 'pickup_called_at', 'pickup_call_count', 'pickup_handed_at',
        'table_label', 'assembled_at', 'assembled_by', 'packaging_amount', 'packaging_lines', 'pickup_at',
        'kitchen_fire_at', 'kitchen_fired_at', 'promo_note', 'banquet_amount', 'banquet_lines', 'seller_snapshot',
        'fiscal_route', 'payment_due_at', 'store_decides_from', 'store_asked_at', 'ready_alert_at',
        'delivery_fee_breakdown', 'delivery_by',
        'self_by', 'self_cash', 'self_cash_shift_id',
    ];
    
    protected static function boot()
    {
        parent::boot();

        // Wave F (review): who issues the order's receipt is decided once, when the order is placed. The column stays
        // fillable (ModelFillableTest: every column of this table is), so the rule is kept here instead: no later save
        // of the model — an update() with request data, a fill(), a careless forceFill() — can move an order to the
        // other route (and so to a second receipt). The change is dropped and logged, never thrown: a save of an
        // order is a payment, a cancellation, a status change
        static::updating(function (Order $order) {
            if ($order->isDirty('fiscal_route')) {
                \Illuminate\Support\Facades\Log::error('An attempt to change orders.fiscal_route after checkout was dropped', [
                    'order_id' => $order->id, 'store_id' => $order->store_id,
                ]);
                $order->setAttribute('fiscal_route', $order->getOriginal('fiscal_route'));
            }
        });
        
        static::creating(function ($order) {
            if (empty($order->short_code)) {
                $order->short_code = static::generateShortCode();
            }
        });
    }

    /** Draws with 6 hex digits first; after this many taken draws it widens to 8 digits. */
    public const SHORT_CODE_NARROW_DRAWS = 10;

    /** Total draws before giving up: a full code space must fail loudly, never loop forever. */
    public const SHORT_CODE_MAX_DRAWS = 30;

    /** @var (\Closure(int): string)|null Test seam: returns the hex of $bytes random bytes; null = random_bytes. */
    protected static ?\Closure $shortCodeEntropy = null;

    /**
     * Test seam: replace the random source (a closure taking the byte count and returning that many bytes as hex),
     * or pass null to restore the real one. Behaviour is unchanged when unset.
     *
     * @param (\Closure(int): string)|null $entropy
     */
    public static function useShortCodeEntropy(?\Closure $entropy): void
    {
        static::$shortCodeEntropy = $entropy;
    }

    /**
     * An unused order code: 'A' + 6 uppercase hex digits (16.7 M codes, unique across all stores). After 10 taken
     * draws it switches to 8 digits; after 30 draws in total it throws. Older 5-character codes stay valid.
     */
    public static function generateShortCode(): string
    {
        for ($draw = 1; $draw <= static::SHORT_CODE_MAX_DRAWS; $draw++) {
            $bytes = $draw <= static::SHORT_CODE_NARROW_DRAWS ? 3 : 4;
            $hex = static::$shortCodeEntropy !== null ? (static::$shortCodeEntropy)($bytes) : bin2hex(random_bytes($bytes));
            $code = 'A' . strtoupper($hex);
            if (! static::shortCodeTaken($code)) {
                return $code;
            }
        }

        throw new \RuntimeException('Could not draw a free order short_code in ' . static::SHORT_CODE_MAX_DRAWS . ' attempts; the code space is exhausted.');
    }

    /**
     * Wave X (au1 F2): an unused order code of a prefixed family — `POS` + 6 (a till's order, PosOrderService) or
     * `ORD-` + 6 (the marketplace checkout, CreateOrderAction) uppercase letters and digits, as before — drawn again
     * while another order of any store holds it (the unique index spans every store: a collision failed the insert,
     * and with it a whole offline sale at sync). After 10 taken draws it draws 8 characters; after 30 it throws.
     * Two orders drawing the same code at the same moment still meet on the unique index: the offline queue sends
     * that operation again (TransientDatabaseError).
     */
    public static function drawShortCode(string $prefix): string
    {
        for ($draw = 1; $draw <= static::SHORT_CODE_MAX_DRAWS; $draw++) {
            $code = $prefix . strtoupper(\Illuminate\Support\Str::random($draw <= static::SHORT_CODE_NARROW_DRAWS ? 6 : 8));
            if (! static::shortCodeTaken($code)) {
                return $code;
            }
        }

        throw new \RuntimeException('Could not draw a free order short_code in ' . static::SHORT_CODE_MAX_DRAWS . ' attempts; the code space is exhausted.');
    }

    /**
     * Whether any order of any store, soft-deleted ones too, has this short code: the unique index spans every store.
     *
     * As the login role (TenantRls::asApp): under the tenant role, which every order a till opens is created as (and,
     * in reads mode, a select outside a transaction too), the policy shows only the request's own store, a code taken
     * by another store would look free, and the insert would then fail on the unique index instead of drawing again.
     * Safe: the caller learns one bit about a code it has just drawn at random, no row.
     */
    public static function shortCodeTaken(string $code): bool
    {
        // Every store's orders: the unique index on short_code spans them all
        return TenantRls::asApp(fn () => static::withoutGlobalScopes()->withTrashed()->where('short_code', $code)->exists());
    }

    protected $appends = ['address', 'type'];

    // Wave P review: the platform's review of a store-initiated provider refund is internal (control centre only: the
    // admin order card reads it explicitly); never serialized into the customer's, the store's or the POS order JSON
    // fiscal_route (wave F): who issues the order's receipt, an internal decision (MarketplaceFiscalRoute)
    protected $hidden = ['store_refund_review_at', 'seller_snapshot', 'fiscal_route', 'store_asked_at', 'delivery_fee_breakdown', 'delivery_by', 'ready_alert_at', 'self_by', 'self_cash', 'self_cash_shift_id'];

    /** The column default, so an order just created reads its channel like one loaded back (P1-21). */
    protected $attributes = [
        'channel' => 'telegram',
    ];

    protected function casts(): array
    {
        return [
            'status' => \App\Enums\OrderStatus::class,
            'payment_status' => \App\Enums\PaymentStatus::class,
            'order_type' => \App\Enums\OrderType::class,
            'shipping_address' => 'array',
            // Wave P (receipts): the seller when the order was placed; the customer gets it as `seller` (hidden here)
            'seller_snapshot' => 'array',
            'subtotal' => 'decimal:2',
            'delivery_price' => 'decimal:2',
            'discount' => 'decimal:2',
            'total_price' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'commission_rate' => 'decimal:2', // P4-21
            // A delivered order whose ledger booking failed and is retried (SettlementRecoveryService)
            'settlement_failed_at' => 'datetime',
            'settlement_attempts' => 'integer',
            // Wave P: since when a provider refund on the store's own cashbox waits for a manager (StoreRefundReview)
            'store_refund_review_at' => 'datetime',
            // Why the order was cancelled or rejected; null on older cancellations (App\Enums\CancelReason)
            'cancel_reason' => \App\Enums\CancelReason::class,
            // P1-21: where the order came from; service charge and place fee lines (POS hall), guests
            'channel' => \App\Enums\OrderChannel::class,
            'service_charge_amount' => 'decimal:2',
            'place_fee_amount' => 'decimal:2',
            'guests_count' => 'integer',
            // P1-32: the delivery zone as it was at checkout (null without zones); the fee charged is delivery_price
            'delivery_zone_id' => 'integer',
            'delivery_zone_price' => 'decimal:2',
            'delivery_min_order_amount' => 'decimal:2',
            'delivery_fee_breakdown' => 'array',
            // P3-12: POS hall orders (App\Domain\Pos\Orders)
            'hall_id' => 'integer',
            'table_id' => 'integer',
            'waiter_id' => 'integer',
            'device_id' => 'integer',
            'version' => 'integer',
            'room_fee_amount' => 'decimal:2',
            'min_spend_topup_amount' => 'decimal:2',
            // P3-18: shift, business day, queue number, bill lock and close
            'shift_id' => 'integer',
            'business_date' => 'date',
            'queue_number' => 'integer',
            'bill_locked_at' => 'datetime',
            'bill_requested_at' => 'datetime', // P3-26
            'bill_requested_by' => 'integer',
            'closed_at' => 'datetime',
            // P3-17: booking (its deposits are the order's prepayment) and the due time of a pre-order
            'booking_id' => 'integer',
            'due_at' => 'datetime',
            // P3 integration fix: the long-open alert (App\Domain\Pos\Orders\PosOrderAlerts)
            'long_open_alerted_at' => 'datetime',
            // P3-31: offline sales (App\Domain\Pos\Sync): the device's local number, when it opened and reached us, flags
            'offline_created_at' => 'datetime',
            'synced_at' => 'datetime',
            'sync_flags' => 'array',
            // P3-37: the till's discount (kind, the value typed, who gave it); `discount` is its amount
            'discount_value' => 'decimal:2',
            'discount_by' => 'integer',
            // P6-13: the pickup queue of a counter order with a number (App\Domain\Pos\Orders\PickupQueue)
            'pickup_ready_at' => 'datetime',
            'pickup_called_at' => 'datetime',
            'pickup_call_count' => 'integer',
            'pickup_handed_at' => 'datetime',
            // P6-34: packaging lines (App\Domain\Pos\Takeaway\PackagingRules) and the pickup time (ScheduledPickup)
            'packaging_amount' => 'decimal:2',
            'packaging_lines' => 'array',
            'pickup_at' => 'datetime',
            'payment_due_at' => 'datetime',
            'store_decides_from' => 'datetime',
            'store_asked_at' => 'datetime',
            'ready_alert_at' => 'datetime',
            'self_by' => 'integer',
            'self_cash' => 'decimal:2',
            'self_cash_shift_id' => 'integer',
            'kitchen_fire_at' => 'datetime',
            'kitchen_fired_at' => 'datetime',
        ];
    }

    public function getTypeAttribute(): ?string
    {
        // Null only on an in-memory order created without an order_type (the column default is not read back)
        return $this->order_type->value ?? null;
    }

    public function getAddressAttribute(): ?string
    {
        return $this->shipping_address['address'] ?? null;
    }

    public function getDeliveryAddressAttribute(): ?string
    {
        return $this->shipping_address['address'] ?? null;
    }
    
    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
    
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * The zone the order was priced from (P1-32); null once the zone is deleted, the snapshot columns stay.
     *
     * @return BelongsTo<DeliveryZone, $this>
     */
    public function deliveryZone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
    
    /**
     * @return HasMany<OrderStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return BelongsTo<PromoCode, $this>
     */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    // --- P3-12: POS hall orders -------------------------------------------------------------------------------

    /**
     * @return BelongsTo<Hall, $this>
     */
    public function hall(): BelongsTo
    {
        return $this->belongsTo(Hall::class)->withTrashed();
    }

    /**
     * The table, room or tapchan the order sits at (null: takeaway, or in the hall without a table).
     *
     * @return BelongsTo<DiningTable, $this>
     */
    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'table_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function waiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waiter_id');
    }

    /**
     * @return HasMany<OrderChargeWaiver, $this>
     */
    public function chargeWaivers(): HasMany
    {
        return $this->hasMany(OrderChargeWaiver::class);
    }

    // --- end P3-12 ------------------------------------------------------------------------------------------------

    // --- P3-18: bills, payments and shifts ---------------------------------------------------------------------------

    /**
     * @return HasMany<OrderBill, $this>
     */
    public function bills(): HasMany
    {
        return $this->hasMany(OrderBill::class);
    }

    /**
     * @return BelongsTo<PosShift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(PosShift::class, 'shift_id');
    }

    // --- end P3-18 ------------------------------------------------------------------------------------------------

    /**
     * Whether the customer may still cancel the order themselves (POST /orders/{uuid}/cancel): only while it is new
     * and nothing was paid for it (cash, or an online payment still pending). Keshbek is paid at checkout.
     * An online order the store accepted though it was not paid (an older app could) too, until it is cooked: nothing
     * else would end it. And one paid after the store's closing, until the store decides: it was promised nothing, and
     * the money goes back as of any cancelled paid order.
     */
    public function isCancellableByCustomer(): bool
    {
        $unpaidAccepted = $this->status === \App\Enums\OrderStatus::ACCEPTED
            && in_array((string) $this->payment_method, \App\Services\Admin\Orders\OrderSla::onlineMethods(), true);
        if ($this->status === \App\Enums\OrderStatus::NEW && $this->payment_status === \App\Enums\PaymentStatus::PAID && $this->store_decides_from !== null) {
            return true;
        }

        return ($this->status === \App\Enums\OrderStatus::NEW || $unpaidAccepted)
            && !in_array($this->payment_status, [\App\Enums\PaymentStatus::PAID, \App\Enums\PaymentStatus::REFUNDED], true);
    }

    /**
     * Whether the customer has lost cash payment because of failed cash pickup orders (see config/orders.php).
     * Only pickup orders the store cancelled because the customer never came (cancel_reason no_show) count: store-side
     * reasons and the customer's own cancellation of a still-new order do not. Cancellations from before reasons were
     * recorded have no reason and never count (they were not backfilled).
     */
    public static function cashPickupBanApplies(int $userId): bool
    {
        $threshold = (int) config('orders.cash_pickup_ban.threshold', 1);
        if ($threshold < 1) {
            return false;
        }

        $windowDays = (int) config('orders.cash_pickup_ban.window_days', 30);

        $failedCount = static::query()
            ->where('user_id', $userId)
            ->where('order_type', 'pickup')
            ->where('payment_method', 'cash')
            ->where('status', \App\Enums\OrderStatus::CANCELED->value)
            ->where('cancel_reason', \App\Enums\CancelReason::NO_SHOW->value)
            ->when($windowDays > 0, fn ($query) => $query->where('created_at', '>=', now()->subDays($windowDays)))
            ->count();

        // Phase 9 (C0-S3): or the ban an erased account left to the account that came back by its phone or Telegram id
        return $failedCount >= $threshold || app(\App\Domain\Account\Deletion\ErasedAccountMarkers::class)->cashBanApplies($userId);
    }

    // --- P3-17: bookings --------------------------------------------------------------------------------------

    /**
     * The booking the order was opened from ("Keldi"); its deposits are the order's prepayment (AdvanceLedger).
     *
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
