<?php

namespace App\Domain\Courier\Models;

use App\Domain\Courier\Enums\TelegramOrderMessageKind;
use App\Models\Concerns\BelongsToStore;
use App\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 7, K1 (K1-S2): a Telegram message that carried an order to a member of staff (the courier's card with the
 * customer's name, phone and address), remembered so that it can be edited when the order ends or goes to another
 * courier. Pruned after 30 days. Under row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property int $store_id
 * @property int $order_id
 * @property int $user_id
 * @property int $chat_id
 * @property int $message_id
 * @property TelegramOrderMessageKind $kind
 * @property \Illuminate\Support\Carbon $created_at
 */
class TelegramOrderMessage extends Model
{
    use BelongsToStore;

    public const UPDATED_AT = null;

    protected $fillable = ['store_id', 'order_id', 'user_id', 'chat_id', 'message_id', 'kind', 'created_at'];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'order_id' => 'integer',
            'user_id' => 'integer',
            'chat_id' => 'integer',
            'message_id' => 'integer',
            'kind' => TelegramOrderMessageKind::class,
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
