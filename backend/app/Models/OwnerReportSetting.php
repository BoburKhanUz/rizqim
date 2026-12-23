<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * Wave H (docs/H_DESIGN.md 3): a store's nightly Telegram report settings — on or off, the local send time, the
 * recipients (`owners` or `store_chat`), the branches (null: all), one message or one per branch, and the moment the
 * dispatcher takes the store next (`next_due_at`, UTC). One row per store. Wave A1: `include_profit` — the profit
 * message (off by default; in private, to the owners and the managers who may see costs). Wave A3: `include_low_stock` —
 * the stock message (on by default; no money in it, to the report's own chats).
 *
 * @property int $store_id
 * @property bool $enabled
 * @property string $send_time
 * @property string $recipients
 * @property list<int>|null $branch_ids
 * @property bool $per_branch
 * @property bool $include_profit
 * @property bool $include_low_stock
 * @property \Illuminate\Support\Carbon|null $next_due_at
 * @property string|null $last_error
 */
class OwnerReportSetting extends Model
{
    use BelongsToStore;

    public const RECIPIENTS_OWNERS = 'owners';

    public const RECIPIENTS_STORE_CHAT = 'store_chat';

    protected $fillable = [
        'store_id', 'enabled', 'send_time', 'recipients', 'branch_ids', 'per_branch', 'include_profit', 'include_low_stock', 'next_due_at', 'last_error', 'updated_by',
    ];

    /** As the columns' defaults: a row made without them (updateOrCreate) reads as the table will hold it */
    protected $attributes = [
        'include_low_stock' => true,
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'branch_ids' => 'array',
        'per_branch' => 'boolean',
        'include_profit' => 'boolean',
        'include_low_stock' => 'boolean',
        'next_due_at' => 'datetime',
    ];
}
