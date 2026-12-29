<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * Who left a store, or was given another role in it (`changed_to`), when, and as whom (App\Domain\Staff\FormerStaff writes and reads it): the role and the name the store
 * knew them by, for the pay of the days they had worked. Several rows for one who came back and left again. Under
 * row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property int $store_id
 * @property int $user_id
 * @property UserRole $role
 * @property string $name
 * @property \Illuminate\Support\Carbon $left_at the moment the job ended
 * @property UserRole|null $changed_to the role they had after it at the same store; null: they left the store
 */
class StaffDeparture extends Model
{
    use BelongsToStore;

    public $timestamps = false;

    protected $fillable = ['store_id', 'user_id', 'role', 'name', 'left_at', 'changed_to'];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'user_id' => 'integer',
            'role' => UserRole::class,
            'left_at' => 'datetime',
            'changed_to' => UserRole::class,
        ];
    }
}
