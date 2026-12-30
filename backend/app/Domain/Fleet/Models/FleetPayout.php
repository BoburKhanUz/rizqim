<?php

namespace App\Domain\Fleet\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one courier gets by a list: the sum of the earnings linked to it (FleetPayoutEntry). The sum never changes, and once
 * marked as paid nothing of it does (a trigger refuses it). Written by App\Domain\Fleet\Payouts\FleetPayouts only.
 *
 * @property int $id
 * @property int $list_id
 * @property int $courier_id users.id
 * @property numeric-string $amount above zero
 * @property int $deliveries
 * @property int $failed_trips
 * @property \Illuminate\Support\Carbon|null $paid_at
 * @property int|null $paid_by users.id
 * @property string|null $paid_way FleetPayouts::WAYS
 * @property string|null $paid_ref the number of the transfer at the bank
 */
class FleetPayout extends Model
{
    protected $fillable = ['list_id', 'courier_id', 'amount', 'deliveries', 'failed_trips', 'paid_at', 'paid_by', 'paid_way', 'paid_ref'];

    protected function casts(): array
    {
        return [
            'list_id' => 'integer',
            'courier_id' => 'integer',
            'amount' => 'decimal:2',
            'deliveries' => 'integer',
            'failed_trips' => 'integer',
            'paid_at' => 'datetime',
            'paid_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<FleetPayoutList, $this>
     */
    public function list(): BelongsTo
    {
        return $this->belongsTo(FleetPayoutList::class, 'list_id');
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
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
