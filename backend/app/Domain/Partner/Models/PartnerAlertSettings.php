<?php

namespace App\Domain\Partner\Models;

use App\Models\Branch;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 8, H2 (docs/PHASE8_PLAN.md 6.1, 6.8): what a store changed about the SMS of a branch's alarm. No row: SMS on,
 * nobody besides the owner and the managers. Under row-level security (TenantRls::TABLES).
 *
 * `sms_extra_phones` holds whole numbers of people who may have no account: only confirmed ones (the database refuses
 * another), never in an answer, a log line or an audit entry but masked (AuditRedactor::maskPhone).
 *
 * @property int $id
 * @property int $store_id
 * @property int $branch_id
 * @property bool $sms_enabled
 * @property list<array{n: int, phone: string, verified_at: string}> $sms_extra_phones `n` (1, 2): order_alert_deliveries.extra_phone_no
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class PartnerAlertSettings extends Model
{
    use BelongsToStore;

    protected $table = 'partner_alert_settings';

    protected $fillable = ['store_id', 'branch_id', 'sms_enabled', 'sms_extra_phones', 'created_at', 'updated_at'];

    protected $hidden = ['sms_extra_phones'];

    protected $attributes = ['sms_enabled' => true, 'sms_extra_phones' => '[]'];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'branch_id' => 'integer',
            'sms_enabled' => 'boolean',
            'sms_extra_phones' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
