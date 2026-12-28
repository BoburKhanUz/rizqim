<?php

namespace App\Domain\Courier\Models;

use App\Models\Concerns\BelongsToStore;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 7, K2 (docs/PHASE7_K2_PLAN.md 2.1): what a courier owes one store in cash. `balance` is the sum of the account's
 * entries (CourierCashEntry), below zero when the store owes the courier; `entries_count` the `seq` of the last one. The
 * row's lock is the account's lock: after the order and its delivery, before any shift (5.4). A courier without a row
 * owes nothing and has the store's limit. Written by the CourierCashBook's side only (App\Domain\Courier\Cash). Under
 * row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property int $store_id
 * @property int $courier_id
 * @property string $balance
 * @property string|null $cash_limit the courier's own limit; null: courier_settings.cash_limit
 * @property int $entries_count
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class CourierCashAccount extends Model
{
    use BelongsToStore;

    protected $fillable = ['store_id', 'courier_id', 'balance', 'cash_limit', 'entries_count', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'courier_id' => 'integer',
            'balance' => 'decimal:2',
            'cash_limit' => 'decimal:2',
            'entries_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }
}
