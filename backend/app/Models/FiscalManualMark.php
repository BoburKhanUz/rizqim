<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A receipt that was made on another device, written down by hand (App\Domain\Fiscal\FiscalService::recordManual): our
 * own receipt is then `issued` with driver `external`, provider `manual`, and is never sent. `terminal` and `number`
 * are kept without outer spaces and in capitals: one paper receipt is written down once in a store. Under row-level
 * security (TenantRls::TABLES).
 *
 * @property int $id
 * @property int $store_id
 * @property string $receipt_uuid
 * @property string $terminal
 * @property string $number
 * @property \Illuminate\Support\Carbon $issued_at when the paper receipt says it was made
 * @property string|null $sign the fiscal sign on it
 * @property string|null $photo_path on the private document disk
 * @property string $reason
 * @property int|null $marked_by who marked it at the till or in the panel
 * @property int|null $approved_by whose PIN allowed it
 * @property int|null $admin_id the RIZQIM admin who marked it
 * @property string|null $previous_driver the driver our own receipt had; null: there was none
 * @property string|null $previous_error
 * @property bool $may_be_registered our own receipt may be with its provider too (the person confirmed it)
 * @property \Illuminate\Support\Carbon $created_at
 * @property-read User|null $markedBy
 * @property-read User|null $approvedBy
 * @property-read User|null $admin
 */
class FiscalManualMark extends Model
{
    use BelongsToStore;

    public const UPDATED_AT = null;

    protected $fillable = [
        'store_id', 'receipt_uuid', 'terminal', 'number', 'issued_at', 'sign', 'photo_path', 'reason', 'marked_by',
        'approved_by', 'admin_id', 'previous_driver', 'previous_error', 'may_be_registered', 'created_at',
    ];

    protected $hidden = ['photo_path'];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'issued_at' => 'datetime',
            'marked_by' => 'integer',
            'approved_by' => 'integer',
            'admin_id' => 'integer',
            'may_be_registered' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function markedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}
