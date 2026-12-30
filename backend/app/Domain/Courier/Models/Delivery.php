<?php

namespace App\Domain\Courier\Models;

use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Courier\Enums\ConfirmationMode;
use App\Domain\Courier\Enums\ConfirmResult;
use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Enums\FailReason;
use App\Domain\Courier\Enums\CourierPayMode;
use App\Domain\Delivery\SelfDelivery;
use App\Domain\Fleet\Chain\ChainReason;
use App\Domain\Fleet\FleetCarriage;
use App\Features\Features;
use App\Models\Branch;
use App\Models\Concerns\BelongsToStore;
use App\Models\Order;
use App\Models\User;
use App\Traits\HasPublicUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Phase 7, K1 (docs/PHASE7_PLAN.md 5.2, section 6): the delivery of an order, one row per order (unique order_id),
 * reused when the order is assigned again after a release. Written only under the order's row lock: by the
 * DeliveryTracker inside OrderStatusService::transition, and by the moves that change no order status inside
 * OrderStatusService::locked(). `version` goes up with every write (the app keeps the higher one).
 *
 * `cash_held_by` / `cash_held_amount` (5.4): whose hands the goods are in and what they are worth in cash, written at
 * pickup from K1 on (K2 reads them as H). `cash_to_collect` is only the last value shown; the amount booked comes from
 * the locked order. `cash_booking` (K2): where that booking stands; written by the CourierCashBook only. The `arrived_*` and `done_*` coordinates are cleared after 30 days (`dropoff_distance_m` stays).
 * Under row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property string $uuid
 * @property int $store_id
 * @property int|null $branch_id
 * @property int $order_id
 * @property int|null $courier_id
 * @property CourierKind $courier_kind
 * @property bool $self whoever of the staff sent the order off carries it (App\Domain\Delivery\SelfDelivery): no debt, no limit, no pay, no code
 * @property DeliveryState $state
 * @property \Illuminate\Support\Carbon|null $offer_expires_at
 * @property int $offers_count
 * @property int|null $assigned_by who chose the courier by hand; null: chosen automatically (a decline is then passed on, else it releases)
 * @property int $sequence
 * @property \Illuminate\Support\Carbon|null $assigned_at written at each assignment, cleared at release
 * @property \Illuminate\Support\Carbon|null $accepted_at
 * @property \Illuminate\Support\Carbon|null $picked_up_at
 * @property \Illuminate\Support\Carbon|null $arrived_at
 * @property \Illuminate\Support\Carbon|null $failed_at
 * @property \Illuminate\Support\Carbon|null $completed_at
 * @property \Illuminate\Support\Carbon|null $returned_at
 * @property \Illuminate\Support\Carbon|null $ended_at when it became final (delivered or canceled): `times.ended_at`
 * @property bool $handover_pending
 * @property bool $return_pending
 * @property string $cash_to_collect
 * @property \Illuminate\Support\Carbon|null $cash_booked_at
 * @property CashBooking|null $cash_booking null: nothing is to be booked (no cash order, or from before K2)
 * @property int|null $cash_held_by who holds the food (written at the pickup also when the amount is 0)
 * @property string|null $cash_held_amount
 * @property int $food_no which food of the order left the store last (DeliveryFoods); 0: none yet
 * @property \Illuminate\Support\Carbon|null $food_gone_at that food was written off then: what leaves the store next is another
 * @property CourierPayMode|null $pay_mode
 * @property ConfirmationMode $confirm_mode
 * @property ConfirmResult|null $confirm_result
 * @property int $code_attempts
 * @property bool $disputed
 * @property bool $unpaid_online
 * @property float|null $arrived_lat
 * @property float|null $arrived_lng
 * @property int|null $arrived_distance_m
 * @property bool $arrived_far the courier confirmed "I am there" from further than arrival_radius_m
 * @property float|null $done_lat
 * @property float|null $done_lng
 * @property int|null $done_accuracy_m
 * @property int|null $dropoff_distance_m
 * @property FailReason|null $fail_reason
 * @property string|null $fail_note
 * @property string|null $earning_amount
 * @property numeric-string|null $courier_pay what a RIZQIM courier earned by it; null: not theirs (App\Domain\Fleet\FleetEarnings)
 * @property numeric-string|null $platform_part the rest of the fee, RIZQIM's; below zero when the trip was paid by RIZQIM
 * @property string|null $current_provider who is to bring it, of an order RIZQIM was asked for: DeliveryProvider::RIZQIM, then STORE (App\Domain\Fleet\Chain\DeliveryChain); null: nobody was looked for
 * @property ChainReason|null $provider_reason why it is the store's
 * @property Carbon|null $search_ends_at until when a RIZQIM courier is looked for
 * @property Carbon|null $pickup_due_at when the RIZQIM courier who has accepted is too late
 * @property int $version
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Delivery extends Model
{
    use BelongsToStore;
    use HasPublicUuid;

    /** Not of the row: whoever saves it says that the food is in its courier's hands already, whatever became of the payment (FleetCarriage) */
    public bool $foodIsOut = false;

    protected static function booted(): void
    {
        // Who may carry it, whoever writes the row
        static::saving(FleetCarriage::saving(...));
    }

    protected $fillable = [
        'uuid', 'store_id', 'branch_id', 'order_id', 'courier_id', 'courier_kind', 'self', 'state', 'offer_expires_at', 'offers_count',
        'assigned_by', 'sequence', 'assigned_at', 'accepted_at', 'picked_up_at', 'arrived_at', 'failed_at', 'completed_at', 'returned_at', 'ended_at',
        'handover_pending', 'return_pending', 'cash_to_collect', 'cash_booked_at', 'cash_booking', 'cash_held_by', 'cash_held_amount', 'food_no', 'food_gone_at', 'pay_mode',
        'confirm_mode', 'confirm_result', 'code_attempts', 'disputed', 'unpaid_online', 'arrived_lat', 'arrived_lng', 'arrived_distance_m', 'arrived_far', 'done_lat',
        'done_lng', 'done_accuracy_m', 'dropoff_distance_m', 'fail_reason', 'fail_note', 'earning_amount', 'courier_pay', 'platform_part', 'version', 'created_at',
        'updated_at', 'current_provider', 'provider_reason', 'search_ends_at', 'pickup_due_at',
    ];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'order_id' => 'integer',
            'courier_id' => 'integer',
            'courier_kind' => CourierKind::class,
            'self' => 'boolean',
            'state' => DeliveryState::class,
            'offer_expires_at' => 'datetime',
            'offers_count' => 'integer',
            'assigned_by' => 'integer',
            'sequence' => 'integer',
            'assigned_at' => 'datetime',
            'accepted_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'arrived_at' => 'datetime',
            'failed_at' => 'datetime',
            'completed_at' => 'datetime',
            'returned_at' => 'datetime',
            'ended_at' => 'datetime',
            'handover_pending' => 'boolean',
            'return_pending' => 'boolean',
            'cash_to_collect' => 'decimal:2',
            'cash_booked_at' => 'datetime',
            'cash_booking' => CashBooking::class,
            'cash_held_by' => 'integer',
            'cash_held_amount' => 'decimal:2',
            'food_no' => 'integer',
            'food_gone_at' => 'datetime',
            'pay_mode' => CourierPayMode::class,
            'confirm_mode' => ConfirmationMode::class,
            'confirm_result' => ConfirmResult::class,
            'code_attempts' => 'integer',
            'disputed' => 'boolean',
            'unpaid_online' => 'boolean',
            'arrived_lat' => 'float',
            'arrived_lng' => 'float',
            'arrived_distance_m' => 'integer',
            'arrived_far' => 'boolean',
            'done_lat' => 'float',
            'done_lng' => 'float',
            'done_accuracy_m' => 'integer',
            'dropoff_distance_m' => 'integer',
            'fail_reason' => FailReason::class,
            'earning_amount' => 'decimal:2',
            'courier_pay' => 'decimal:2',
            'platform_part' => 'decimal:2',
            'version' => 'integer',
            'provider_reason' => ChainReason::class,
            'search_ends_at' => 'datetime',
            'pickup_due_at' => 'datetime',
        ];
    }

    /** "On the way" (5.2): the one definition that keeps the courier's shift from ending. */
    public function isOnTheWay(): bool
    {
        return $this->state->isOnTheWay($this->returned_at !== null);
    }

    /**
     * When the food `returned_at` is about was written off as lost; null: it is back at the store, or still out. (The courier may have said
     * before it that they brought it back. One that came back after a loss is another.)
     */
    public function foodLostAt(): ?Carbon
    {
        return $this->returned_at !== null && $this->food_gone_at?->gte($this->returned_at) ? $this->food_gone_at : null;
    }

    /**
     * The deliveries that are "on the way" (5.2): picked up, at the customer, or failed and not brought back.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOnTheWay(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereIn('state', [DeliveryState::PICKED_UP->value, DeliveryState::AT_CUSTOMER->value])
            ->orWhere(fn (Builder $failed) => $failed->where('state', DeliveryState::FAILED->value)->whereNull('returned_at')));
    }

    /**
     * Accepted or on the way: what the courier has said yes to and not finished. The food of an accepted one may be in
     * their hands already, `picked_up` unsent on the phone.
     *
     * @param  Builder<self>  $query
     */
    public function scopeTaken(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->where('state', DeliveryState::ACCEPTED->value)->orWhere(fn (Builder $out) => $out->onTheWay()));
    }

    /**
     * Food in the hands of these couriers of an order that is not theirs to deliver, or not any more: with somebody else by now, whether that one
     * has other food or none (handoverFromId()), cancelled and not back, delivered with another courier's food (isLeftWith()).
     *
     * @param  Builder<self>  $query
     * @param  list<int>  $courierIds
     */
    public function scopeFoodLeftWith(Builder $query, array $courierIds): void
    {
        $query->whereIn('cash_held_by', $courierIds)->where(fn (Builder $why) => $why->where('return_pending', true)
            ->orWhere(fn (Builder $given) => $given->whereColumn('cash_held_by', '!=', 'courier_id')->whereIn('state', array_map(fn (DeliveryState $state) => $state->value, DeliveryState::active())))
            ->orWhere(fn (Builder $left) => $left->where('state', DeliveryState::DELIVERED->value)->whereNull('returned_at')));
    }

    /**
     * Whether $staff cannot be taken off their store's staff yet: in a store with the courier app a delivery in their name
     * is not over, or food waits with them for its next courier; in any store they are out with an order they sent off themself.
     * One rule for the owner's delete (OwnerEmployeeController) and an invite that would release the seat (InviteSeats).
     */
    public static function unfinishedWith(User $staff): bool
    {
        if ($staff->store_id === null) {
            return false;
        }

        return (Features::enabledInRequest(Features::COURIER_APP, (int) $staff->store_id)
            && self::query()->where('store_id', $staff->store_id)
                ->where(fn (Builder $query) => $query
                    ->where(fn (Builder $own) => $own->where('courier_id', $staff->id)->whereIn('state', array_map(fn (DeliveryState $state) => $state->value, DeliveryState::active())))
                    ->orWhere(fn (Builder $held) => $held->where('cash_held_by', $staff->id)->whereIn('state', array_map(fn (DeliveryState $state) => $state->value, DeliveryState::active()))))
                ->exists()) || SelfDelivery::isOutWith($staff);
    }

    /**
     * Whether $courierId is still out with food of an order that another courier's food was delivered for (K2, DeliveryFoods): they bring it
     * back. Their app reads the row as a cancelled one with `return_pending` (DeliveryPresenter::forCourier).
     */
    public function isLeftWith(int $courierId): bool
    {
        return $this->state === DeliveryState::DELIVERED && $this->cash_held_by === $courierId && $this->returned_at === null;
    }

    /**
     * Active (GET /courier/deliveries?scope=active): neither final nor released, or cancelled with the food still out
     * (`return_pending`: "bring it back" stays in the list until the food is back).
     */
    public function isActive(): bool
    {
        return in_array($this->state, DeliveryState::active(), true) || ($this->state === DeliveryState::CANCELED && $this->return_pending);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereIn('state', array_map(fn (DeliveryState $state) => $state->value, DeliveryState::active()))
            ->orWhere(fn (Builder $canceled) => $canceled->where('state', DeliveryState::CANCELED->value)->where('return_pending', true)));
    }

    /**
     * The active list of one courier: the active deliveries that are theirs, and those whose food they still hold
     * although the delivery is another courier's by now (`cash_held_by`): a delivery handed over on the way until
     * the new courier confirms, a cancelled one they must bring back, and one that was delivered with another courier's food
     * (isLeftWith()). The second kind is read without the
     * customer and the address (CourierShapes::DELIVERY, `handover.role = to`).
     *
     * @param  Builder<self>  $query
     */
    public function scopeActiveFor(Builder $query, int $courierId): void
    {
        $query->where(fn (Builder $listed) => $listed->where(fn (Builder $any) => $any->active()->where(fn (Builder $q) => $q
            // Cancelled during a hand-over: the food is brought back by the one who holds it, not by the new courier
            ->where(fn (Builder $own) => $own->where('courier_id', $courierId)
                ->where(fn (Builder $food) => $food->where('return_pending', false)->orWhereNull('cash_held_by')->orWhere('cash_held_by', $courierId)))
            ->orWhere('cash_held_by', $courierId)))
            ->orWhere(fn (Builder $left) => $left->where('cash_held_by', $courierId)->where('state', DeliveryState::DELIVERED->value)->whereNull('returned_at')));
    }

    /**
     * The former courier of a hand-over on the way that the new courier has not confirmed yet: whoever still holds
     * the food (`cash_held_by`, written at the pickup also when the amount is 0). Also when the new one goes on with food that was written
     * off as theirs (K2, DeliveryMoves::takeOver). Null when nobody else has food of the order.
     */
    public function handoverFromId(): ?int
    {
        return !$this->state->isFinal() && $this->cash_held_by !== null && $this->cash_held_by !== $this->courier_id ? $this->cash_held_by : null;
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return HasMany<DeliveryEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(DeliveryEvent::class)->orderBy('id');
    }

    /**
     * @return HasMany<DeliveryDecline, $this>
     */
    public function declines(): HasMany
    {
        return $this->hasMany(DeliveryDecline::class);
    }
}
