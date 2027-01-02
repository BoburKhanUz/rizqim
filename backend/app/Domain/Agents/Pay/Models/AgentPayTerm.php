<?php

namespace App\Domain\Agents\Pay\Models;

use App\Domain\Agents\Enums\AgentPayKey;
use Illuminate\Database\Eloquent\Model;

/**
 * One version of one value of the agents' pay, append-only (a trigger refuses the rest). In force for a month: of the rows with
 * `from_month` not after it, the one with the greatest id. Written by App\Domain\Agents\Pay\AgentPayTerms alone.
 *
 * @property int $id
 * @property AgentPayKey $key
 * @property string|null $value as it was typed; null: taken away
 * @property string $from_month the 1st of a month, "2027-02-01"
 * @property int|null $created_by users.id
 * @property \Illuminate\Support\Carbon $created_at
 */
class AgentPayTerm extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'key' => AgentPayKey::class,
            'created_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
