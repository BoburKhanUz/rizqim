<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use App\Domain\Pos\Billing\BillStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * P3-18: one bill (schyot) of an order and its share of the lines, the discount and the charges (POS_SPEC 2.9).
 *
 * @property BillStatus $status
 * @property numeric-string $subtotal
 * @property numeric-string $discount
 * @property numeric-string $room_fee_amount
 * @property numeric-string $min_spend_topup_amount
 * @property numeric-string $service_charge_amount
 * @property numeric-string $place_fee_amount
 * @property numeric-string $packaging_amount P6-34
 * @property numeric-string $total
 * @property int $printed_count
 * @property \Illuminate\Support\Carbon|null $printed_at
 * @property \Illuminate\Support\Carbon|null $paid_at
 * @property \Illuminate\Support\Carbon|null $voided_at
 * @property \Illuminate\Support\Carbon|null $reopened_at paid on a shift closed since and given back whole: the closed day keeps it, the order is billed again
 * @property int|null $waiter_id the order's waiter when the bill was paid (staff pay sales attribution)
 */
class OrderBill extends Model
{
    use BelongsToStore;
    use \App\Traits\HasPublicUuid;

    /** fiscal_receipts.subject_type of a bill's sale receipt */
    public const FISCAL_SUBJECT = 'order_bill';

    /** The charges a bill carries next to its lines, as FiscalLineBuilder::forCharge names them => column */
    public const CHARGES = [
        'room_fee' => 'room_fee_amount',
        'min_spend_topup' => 'min_spend_topup_amount',
        'service_charge' => 'service_charge_amount',
        'place_fee' => 'place_fee_amount',
        // P6-34: the packaging lines' share (one receipt line per packaging line, App\Domain\Pos\Takeaway\PackagingFiscal)
        'packaging' => 'packaging_amount',
        // P6-54: a banquet event's package, hall rent and extras (one receipt line per part, App\Domain\Pos\Banquet\Ops\BanquetFiscal)
        'banquet' => 'banquet_amount',
    ];

    // Wave M1: every column but id, listed (a $guarded list made Eloquent read the table's columns once per request).
    // A new column must be added here, or mass assignment drops it: ModelFillableTest fails until it is.
    protected $fillable = [
        'uuid', 'store_id', 'branch_id', 'order_id', 'number', 'status', 'split_mode', 'subtotal', 'discount',
        'room_fee_amount', 'min_spend_topup_amount', 'service_charge_amount', 'place_fee_amount', 'total',
        'guests_share', 'basis', 'printed_count', 'printed_at', 'paid_at', 'shift_id', 'fiscal_receipt_uuid',
        'fiscal_status', 'fiscal_error', 'created_by', 'voided_at', 'created_at', 'updated_at', 'seat_no',
        'waiter_id', 'packaging_amount', 'banquet_amount', 'reopened_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => BillStatus::class,
            'number' => 'integer',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'room_fee_amount' => 'decimal:2',
            'min_spend_topup_amount' => 'decimal:2',
            'service_charge_amount' => 'decimal:2',
            'place_fee_amount' => 'decimal:2',
            'packaging_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'guests_share' => 'integer',
            'seat_no' => 'integer',
            'waiter_id' => 'integer',
            'printed_count' => 'integer',
            'printed_at' => 'datetime',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
            'reopened_at' => 'datetime',
        ];
    }

    /**
     * Review LR, E1: as SQL, for a bill `b` made after another bill of its order was reopened (`reopened_at`): the same sale
     * paid again. A report that counts dishes, cost or profit counts them on the first bill's day only; the money of both.
     */
    public const REPEAT_SQL = 'exists (select 1 from order_bills as rb where rb.order_id = b.order_id and rb.reopened_at is not null and rb.reopened_at <= b.created_at and rb.id < b.id)';

    /** REPEAT_SQL of one line `bi` of the bill `b`: it was on the reopened bill (another part of a split order was not). */
    public const REPEAT_LINE_SQL = 'exists (select 1 from order_bills as rb join order_bill_items as ri on ri.bill_id = rb.id and ri.order_item_id = bi.order_item_id'
        . ' where rb.order_id = b.order_id and rb.reopened_at is not null and rb.reopened_at <= b.created_at and rb.id < b.id)';

    /**
     * The bills the order stands on now: neither voided nor given back whole after their shift was closed.
     *
     * @param  Builder<OrderBill>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->where('order_bills.status', '!=', BillStatus::VOID->value)->whereNull('order_bills.reopened_at');
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return HasMany<OrderBillItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderBillItem::class, 'bill_id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'bill_id');
    }
}
