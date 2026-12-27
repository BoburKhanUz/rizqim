<?php

namespace App\Domain\CustomerApp\Identity;

use Illuminate\Database\Eloquent\Model;

/**
 * Phase 9, C0-S1 (plan 3.1, H9): the account `user_id` lost the proof of its phone to the new account
 * `taken_by_user_id` (PhoneProofReturn).
 *
 * @property int $id
 * @property int $user_id
 * @property int $taken_by_user_id
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon|null $returned_at
 */
class PhoneProofHandover extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'taken_by_user_id', 'created_at', 'returned_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'returned_at' => 'datetime'];
    }
}
