<?php

namespace App\Domain\CustomerApp\Identity;

use Illuminate\Database\Eloquent\Model;

/**
 * Phase 9, C0-S1: an app install an account has signed in from (KnownDevices).
 *
 * @property int $user_id
 * @property string $device_uuid_hash
 * @property int|null $device_id
 * @property \Illuminate\Support\Carbon $first_seen_at
 * @property \Illuminate\Support\Carbon $last_seen_at
 * @property \Illuminate\Support\Carbon|null $revoked_at
 */
class DeviceAccountLink extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'device_uuid_hash', 'device_id', 'first_seen_at', 'last_seen_at', 'revoked_at'];

    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'revoked_at' => 'datetime'];
    }
}
