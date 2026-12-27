<?php

namespace App\Domain\Partner\Models;

use App\Domain\Partner\Enums\OrderAlertMode;
use App\Models\Branch;
use App\Models\Concerns\BelongsToStore;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 8, H0 (docs/PHASE8_PLAN.md 5.3, 6.1): what a person changed about the alarms they get. A branch's own row
 * wins over the row without a branch, that one over the default of the role (OrderAlertMode). `away_until` ("not at
 * work") is on the row without a branch only. The store of a row is the person's own when it was written: a row left
 * from an earlier store is not theirs any more. Under row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property int $store_id
 * @property int $user_id
 * @property int|null $branch_id null: every branch without a row of its own
 * @property OrderAlertMode|null $mode null: the default of the role
 * @property \Illuminate\Support\Carbon|null $away_until
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class OrderAlertSubscription extends Model
{
    use BelongsToStore;

    protected $fillable = ['store_id', 'user_id', 'branch_id', 'mode', 'away_until', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'user_id' => 'integer',
            'branch_id' => 'integer',
            'mode' => OrderAlertMode::class,
            'away_until' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
