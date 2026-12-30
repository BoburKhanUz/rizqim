<?php

namespace App\Models;

use App\Domain\Fiscal\FiscalFailureKind;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The content a refused receipt had before it was put right (App\Domain\Fiscal\FiscalService::replaceContent writes
 * it): what was sent, why it was refused, who replaced it. Append only (a database trigger). `revision` is the number
 * of the content that was replaced: 0 is what was sent first; the receipt's own `revision` is that of its content now.
 * Under row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property int $store_id
 * @property string $receipt_uuid
 * @property int $revision
 * @property list<array<string, mixed>> $lines
 * @property numeric-string $vat_total
 * @property string|null $tax_regime
 * @property string $driver
 * @property FiscalFailureKind|null $failure_kind
 * @property string|null $error
 * @property int $attempts
 * @property int|null $replaced_by_user null: put back by an attempt, the provider held an earlier content
 * @property \Illuminate\Support\Carbon $replaced_at
 * @property-read User|null $replacedBy
 */
class FiscalReceiptRevision extends Model
{
    use BelongsToStore;

    public $timestamps = false;

    protected $fillable = [
        'store_id', 'receipt_uuid', 'revision', 'lines', 'vat_total', 'tax_regime', 'driver', 'failure_kind', 'error',
        'attempts', 'replaced_by_user', 'replaced_at',
    ];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'revision' => 'integer',
            'lines' => 'array',
            'vat_total' => 'decimal:2',
            'failure_kind' => FiscalFailureKind::class,
            'attempts' => 'integer',
            'replaced_by_user' => 'integer',
            'replaced_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function replacedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replaced_by_user');
    }
}
