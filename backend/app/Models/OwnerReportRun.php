<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Wave H (docs/H_DESIGN.md 3): one nightly report of a store for one business day: its state, the figures it was
 * sent with (`totals`) and the one late-sales correction. UNIQUE (store_id, business_date): never sent twice.
 * Under row-level security (TenantRls::TABLES).
 *
 * @property int $store_id
 * @property \Illuminate\Support\Carbon $business_date
 * @property string $status
 * @property \Illuminate\Support\Carbon $due_at
 * @property \Illuminate\Support\Carbon|null $sent_at
 * @property array<string, mixed>|null $totals
 * @property \Illuminate\Support\Carbon|null $correction_due_at
 * @property \Illuminate\Support\Carbon|null $corrected_at
 * @property string|null $error
 */
class OwnerReportRun extends Model
{
    use BelongsToStore;
    use MassPrunable;

    /** A run is kept this many days (the panel shows the latest only), then removed by the daily `model:prune`. */
    public const KEEP_DAYS = 400;

    /** Queued, not sent yet */
    public const PENDING = 'pending';

    public const SENT = 'sent';

    /** Telegram refused it (a blocked bot, a deleted group) or kept failing */
    public const FAILED = 'failed';

    /** The worker lost the call (a timeout): maybe delivered, never sent again by itself */
    public const UNKNOWN = 'unknown';

    /** No sale that day, nor the day before */
    public const SKIPPED_EMPTY = 'skipped_empty';

    /** Nobody to send it to */
    public const SKIPPED_NO_CHAT = 'skipped_no_chat';

    /** The store is not active, its subscription is locked or ended, or the report was switched off meanwhile */
    public const SKIPPED_PAUSED = 'skipped_paused';

    /** The send time passed too long ago (the scheduler was down) */
    public const MISSED = 'missed';

    protected $fillable = [
        'store_id', 'business_date', 'status', 'due_at', 'sent_at', 'totals', 'correction_due_at', 'corrected_at', 'error',
    ];

    protected $casts = [
        'business_date' => 'date',
        'due_at' => 'datetime',
        'sent_at' => 'datetime',
        'totals' => 'array',
        'correction_due_at' => 'datetime',
        'corrected_at' => 'datetime',
    ];

    /**
     * @return Builder<OwnerReportRun>
     */
    public function prunable(): Builder
    {
        return static::where('business_date', '<', now()->subDays(self::KEEP_DAYS)->toDateString());
    }
}
