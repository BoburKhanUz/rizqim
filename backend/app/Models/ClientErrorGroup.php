<?php

namespace App\Models;

use App\Domain\ClientErrors\ClientErrorStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Wave P, step 6 (docs/ANALYTICS_PLAN.md 4.7, A.3): one distinct error of an app (Monitoring → Ilova xatolari). `type`
 * and `message` are scrubbed text of the first report (of the first signed-in one, once there is one) (App\Domain\ClientErrors\ClientErrorScrubber); `total` counts
 * every report. Platform-level: no store, read only by the RIZQIM team. Written by ClientErrorIngestor (one upsert per
 * group and batch), its status by the Monitoring API.
 *
 * @property int $id
 * @property string $fingerprint
 * @property string $app
 * @property string $type
 * @property string $message
 * @property \Illuminate\Support\Carbon $first_seen_at
 * @property \Illuminate\Support\Carbon $last_seen_at
 * @property string|null $last_release
 * @property int $total
 * @property string $status open | resolved | muted
 * @property int|null $resolved_by
 * @property \Illuminate\Support\Carbon|null $resolved_at
 * @property \Illuminate\Support\Carbon|null $confirmed_at when a signed-in user or a terminal first reported it; null: only reports without a token have
 * @property-read User|null $resolvedBy
 */
class ClientErrorGroup extends Model
{
    use MassPrunable;

    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * Removed by `model:prune` (daily): a resolved group 90 days after it was resolved (a new report of it would have
     * opened it again), and an open one no app has reported for 90 days. A muted group stays: it is somebody's
     * decision, and removing it would let the same noise alert again. The samples go by themselves
     * (partitions.tables.client_error_reports, 2 months).
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        $resolvedBefore = now()->subDays(max(1, (int) config('client_errors.retention.resolved_days', 90)));
        $unseenBefore = now()->subDays(max(1, (int) config('client_errors.retention.unseen_days', 90)));

        return static::query()->where(fn (Builder $query) => $query
            ->where(fn (Builder $q) => $q->where('status', ClientErrorStatus::RESOLVED->value)->where('resolved_at', '<', $resolvedBefore))
            ->orWhere(fn (Builder $q) => $q->where('status', ClientErrorStatus::OPEN->value)->where('last_seen_at', '<', $unseenBefore)));
    }

    protected function casts(): array
    {
        return [
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'resolved_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'total' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
