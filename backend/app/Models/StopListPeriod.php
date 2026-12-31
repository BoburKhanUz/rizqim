<?php

namespace App\Models;

use App\Enums\StopListSubject;
use App\Models\Concerns\BelongsToStore;
use App\Services\Catalog\StopListHistory;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * One time something was on a branch's stop-list (stop_list_history, written by StopListHistory). The daily `model:prune`
 * removes the rows that ended more than StopListHistory::KEEP_DAYS days ago.
 *
 * @property int $id
 * @property int $store_id
 * @property int $branch_id
 * @property int $entry_id
 * @property StopListSubject $subject_type
 * @property int $subject_id
 * @property list<int>|null $product_ids the dishes a stopped ingredient closed; null for any other subject
 * @property bool $ran_out false: it was taken off sale for another reason than running out
 * @property \Illuminate\Support\Carbon $started_at
 * @property \Illuminate\Support\Carbon|null $until
 * @property \Illuminate\Support\Carbon|null $ended_at
 */
class StopListPeriod extends Model
{
    use BelongsToStore;
    use MassPrunable;

    public $timestamps = false;

    protected $table = 'stop_list_history';

    protected $guarded = ['id'];

    protected $attributes = ['ran_out' => true];

    protected function casts(): array
    {
        return [
            'subject_type' => StopListSubject::class,
            'subject_id' => 'integer',
            'product_ids' => 'array',
            'ran_out' => 'boolean',
            'started_at' => 'datetime',
            'until' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /** When it was on sale again: the end that was written, or the time it was stopped until; null: not known to have ended */
    public function end(): ?CarbonInterface
    {
        return $this->ended_at ?? $this->until;
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('ended_at', '<', now()->subDays(StopListHistory::KEEP_DAYS));
    }
}
