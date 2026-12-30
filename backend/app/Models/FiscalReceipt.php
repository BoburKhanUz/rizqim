<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use App\Domain\Fiscal\FiscalDocument;
use App\Domain\Fiscal\FiscalFailureKind;
use App\Domain\Fiscal\FiscalIssueResult;
use App\Domain\Fiscal\FiscalPaymentForm;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\FiscalSnapshot;
use App\Domain\Fiscal\TaxRegime;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A receipt the store issued (P3-11, App\Domain\Fiscal\FiscalService): the lines and payments as sent, the provider's
 * answer (fiscal sign, receipt number, QR link) and the retry state. Written only through FiscalIssuer.
 *
 * @property int $id
 * @property string $uuid
 * @property int $store_id
 * @property int|null $branch_id
 * @property int|null $device_id
 * @property FiscalReceiptType $type
 * @property FiscalPaymentForm $payment_form
 * @property FiscalReceiptStatus $status
 * @property string $driver sandbox | null | … | external (registered by a payment provider)
 * @property string|null $provider payme | click for external receipts
 * @property string $idempotency_key
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string|null $tax_regime
 * @property numeric-string $total
 * @property numeric-string $vat_total
 * @property list<array<string, mixed>> $lines
 * @property list<array<string, mixed>> $payments
 * @property int|null $original_receipt_id
 * @property bool $non_fiscal
 * @property string|null $fiscal_sign
 * @property string|null $receipt_number
 * @property string|null $qr_url
 * @property string|null $terminal_id
 * @property array<string, mixed>|null $provider_payload
 * @property string|null $error
 * @property int $attempts
 * @property \Illuminate\Support\Carbon|null $next_attempt_at
 * @property \Illuminate\Support\Carbon|null $issued_at
 * @property \Illuminate\Support\Carbon|null $sold_at P3-31: when an offline sale happened (the device's clock)
 * @property string|null $lease_token Review P3-35: the attempt registering it now
 * @property \Illuminate\Support\Carbon|null $leased_until
 * @property \Illuminate\Support\Carbon|null $customer_notified_at Wave P: the customer was sent the link
 * @property FiscalFailureKind|null $failure_kind how the last attempt ended; null: nothing failed, or not known
 * @property bool $may_be_registered a send was left without an answer: the provider may hold the receipt
 * @property int $revision how many times the content was put right (FiscalReceiptRevision)
 * @property int $sent_revision the revision of the content that was sent last
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read FiscalReceipt|null $originalReceipt
 * @property-read Store|null $store
 * @property-read \Illuminate\Database\Eloquent\Collection<int, FiscalReceiptRevision> $revisions
 */
class FiscalReceipt extends Model
{
    use BelongsToStore;
    use \App\Traits\HasPublicUuid;

    // Wave M1: every column but id, listed (a $guarded list made Eloquent read the table's columns once per request).
    // A new column must be added here, or mass assignment drops it: ModelFillableTest fails until it is.
    protected $fillable = [
        'uuid', 'store_id', 'branch_id', 'device_id', 'type', 'payment_form', 'status', 'driver', 'provider',
        'idempotency_key', 'subject_type', 'subject_id', 'tax_regime', 'total', 'vat_total', 'lines', 'payments',
        'original_receipt_id', 'non_fiscal', 'fiscal_sign', 'receipt_number', 'qr_url', 'terminal_id',
        'provider_payload', 'error', 'attempts', 'next_attempt_at', 'issued_at', 'created_at', 'updated_at',
        'sold_at', 'lease_token', 'leased_until', 'customer_notified_at',
        'failure_kind', 'may_be_registered', 'revision', 'sent_revision',
    ];

    protected $hidden = [
        'provider_payload', 'lease_token', 'customer_notified_at',
        // Shown by the receipt cards that name them (config('fiscal.refused_ways_out')), never by a bare toArray()
        'failure_kind', 'may_be_registered', 'revision', 'sent_revision',
    ];

    protected $attributes = [
        'status' => 'pending',
        'attempts' => 0,
        'non_fiscal' => false,
        'vat_total' => '0.00',
        'may_be_registered' => false,
        'revision' => 0,
        'sent_revision' => 0,
    ];

    /**
     * Wave M3: created only by FiscalService under its advisory lock (App\Domain\Fiscal\FiscalReceiptLock); a bare
     * create(), save() of a new model, firstOrCreate() or replicate()->save() elsewhere throws.
     */
    protected static function booted(): void
    {
        static::creating(fn (FiscalReceipt $receipt) => \App\Domain\Fiscal\FiscalReceiptLock::assertMayCreate($receipt));
    }

    protected function casts(): array
    {
        return [
            'type' => FiscalReceiptType::class,
            'payment_form' => FiscalPaymentForm::class,
            'status' => FiscalReceiptStatus::class,
            'total' => 'decimal:2',
            'vat_total' => 'decimal:2',
            'lines' => 'array',
            'payments' => 'array',
            'non_fiscal' => 'boolean',
            'provider_payload' => 'array',
            'attempts' => 'integer',
            'subject_id' => 'integer',
            'next_attempt_at' => 'datetime',
            'issued_at' => 'datetime',
            // P3-31: an offline sale receipted at sync: when it happened (the device's clock)
            'sold_at' => 'datetime',
            // Review P3-35: the attempt registering it holds it until then
            'leased_until' => 'datetime',
            // Wave P (receipts): when the order's customer was sent its link (SendCustomerReceiptNotice)
            'customer_notified_at' => 'datetime',
            'failure_kind' => FiscalFailureKind::class,
            'may_be_registered' => 'boolean',
            'revision' => 'integer',
            'sent_revision' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /**
     * The sale a refund (or a credit receipt) belongs to, or the advance a sale offsets.
     *
     * @return BelongsTo<FiscalReceipt, $this>
     */
    public function originalReceipt(): BelongsTo
    {
        return $this->belongsTo(self::class, 'original_receipt_id');
    }

    /**
     * Receipts that point at this one (refunds and credit receipts of a sale).
     *
     * @return HasMany<FiscalReceipt, $this>
     */
    public function linkedReceipts(): HasMany
    {
        return $this->hasMany(self::class, 'original_receipt_id');
    }

    /**
     * The contents this receipt had before they were put right, oldest first.
     *
     * @return HasMany<FiscalReceiptRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(FiscalReceiptRevision::class, 'receipt_uuid', 'uuid')->orderBy('revision');
    }

    /**
     * The receipt made on another device that was written down for this one.
     *
     * @return HasOne<FiscalManualMark, $this>
     */
    public function manualMark(): HasOne
    {
        return $this->hasOne(FiscalManualMark::class, 'receipt_uuid', 'uuid');
    }

    /**
     * May the provider hold this receipt although it is not `issued`: a send left without an answer. An attempt that
     * nothing says how it ended (made by the code of before the column) counts as one.
     */
    public function mayBeRegistered(): bool
    {
        return $this->may_be_registered || ((int) $this->attempts > 0 && $this->failure_kind === null && $this->status !== FiscalReceiptStatus::ISSUED);
    }

    /** Made on another device and written down by a person (FiscalService::recordManual): our provider does not know it */
    public function markedByHand(): bool
    {
        return $this->driver === 'external' && $this->provider === FiscalService::MANUAL_PROVIDER;
    }

    /** An attempt is at the provider with it right now */
    public function isLeased(): bool
    {
        return $this->leased_until !== null && $this->leased_until->isFuture();
    }

    /**
     * @param  Builder<FiscalReceipt>  $query
     * @return Builder<FiscalReceipt>
     */
    public function scopeForSubject(Builder $query, string $subjectType, int $subjectId): Builder
    {
        return $query->where('subject_type', $subjectType)->where('subject_id', $subjectId);
    }

    /**
     * Pending or failed: the sale has no registered receipt yet ("fiskal kutmoqda" / needs the owner).
     *
     * @param  Builder<FiscalReceipt>  $query
     * @return Builder<FiscalReceipt>
     */
    public function scopeUnissued(Builder $query): Builder
    {
        return $query->whereIn('status', [FiscalReceiptStatus::PENDING->value, FiscalReceiptStatus::FAILED->value]);
    }

    /**
     * The document as it was first sent, for a retry.
     */
    public function toDocument(): FiscalDocument
    {
        return new FiscalDocument(
            type: $this->type,
            storeId: (int) $this->store_id,
            branchId: $this->branch_id !== null ? (int) $this->branch_id : null,
            deviceId: $this->device_id !== null ? (int) $this->device_id : null,
            lines: array_map(fn (array $row) => FiscalSnapshot::line($row), $this->lines ?? []),
            payments: array_map(fn (array $row) => FiscalSnapshot::payment($row), $this->payments ?? []),
            total: Money::of($this->total),
            idempotencyKey: $this->idempotency_key,
            originalReceiptUuid: $this->originalReceipt?->uuid,
            subjectType: $this->subject_type,
            subjectId: $this->subject_id,
            soldAt: $this->sold_at,
            taxRegime: TaxRegime::ofStore($this->tax_regime),
        );
    }

    /**
     * The tax regime this receipt goes in when it is sent again: its own, that of the day of the sale, and for a refund
     * that of the sale it gives back. The store's of today ($current) only where a person asked for it, never for a refund.
     */
    public function regimeToSend(TaxRegime $current, bool $today = false): TaxRegime
    {
        if ($this->type === FiscalReceiptType::REFUND && $this->originalReceipt !== null) {
            return TaxRegime::ofStore($this->originalReceipt->tax_regime);
        }

        return $today && $this->type !== FiscalReceiptType::REFUND ? $current : TaxRegime::ofStore($this->tax_regime);
    }

    public function toResult(): FiscalIssueResult
    {
        return new FiscalIssueResult(
            receiptUuid: $this->uuid,
            status: $this->status->value,
            fiscalSign: $this->fiscal_sign,
            qrUrl: $this->qr_url,
            error: $this->error,
        );
    }
}
