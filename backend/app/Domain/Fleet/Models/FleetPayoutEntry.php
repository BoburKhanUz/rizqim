<?php

namespace App\Domain\Fleet\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Which earning (FleetEntry) is in which payout: in one at a time (a unique index), and never out of an approved one. Written by
 * App\Domain\Fleet\Payouts\FleetPayouts only.
 *
 * @property int $id
 * @property int $payout_id
 * @property int $entry_id
 * @property \Illuminate\Support\Carbon|null $released_at the list was rejected: the earning is free again
 */
class FleetPayoutEntry extends Model
{
    public $timestamps = false;

    protected $fillable = ['payout_id', 'entry_id', 'released_at'];

    protected function casts(): array
    {
        return [
            'payout_id' => 'integer',
            'entry_id' => 'integer',
            'released_at' => 'datetime',
        ];
    }
}
