<?php

namespace App\Domain\Courier\Models;

use App\Domain\Courier\Enums\DeliveryEventSource;
use App\Domain\Courier\Enums\DeliveryEventType;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Phase 7, K1 (section 6): a line of a delivery's journal. `occurred_at` is when it happened on the phone (shifted by
 * the batch's clock offset and clamped, 5.2 "Vaqt"), `received_at` when the server learnt of it. `payload` never
 * holds a confirmation code, a coordinate, a phone or an address. Append-only (but for
 * three keys of `payload`: EarningsBook::DUE, CashOfDelivery::DUE, and `note` at an account's erasure); pruned after 180 days. Under
 * row-level security (TenantRls::TABLES).
 *
 * @property int $id
 * @property int $store_id
 * @property int $delivery_id
 * @property int|null $courier_id
 * @property int|null $actor_id
 * @property DeliveryEventType $type
 * @property DeliveryEventSource $source
 * @property \Illuminate\Support\Carbon $occurred_at
 * @property \Illuminate\Support\Carbon $received_at
 * @property string|null $op_id
 * @property array<string, mixed> $payload
 * @property int|null $food_no which food of the order it is about (DeliveryFoods); null: none, or from before the numbers
 */
class DeliveryEvent extends Model
{
    use BelongsToStore;

    /** The key of a pickup said before the assignment it was written under */
    public const SAID_AT = 'said_at';

    public $timestamps = false;

    protected $fillable = ['store_id', 'delivery_id', 'courier_id', 'actor_id', 'type', 'source', 'occurred_at', 'received_at', 'op_id', 'payload', 'food_no'];

    protected $attributes = ['payload' => '{}'];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'delivery_id' => 'integer',
            'courier_id' => 'integer',
            'actor_id' => 'integer',
            'type' => DeliveryEventType::class,
            'source' => DeliveryEventSource::class,
            'occurred_at' => 'datetime',
            'received_at' => 'datetime',
            'payload' => 'array',
            'food_no' => 'integer',
        ];
    }

    /** When it was really said: `occurred_at` is never earlier than the assignment the row had when it was heard. */
    public function saidAt(): Carbon
    {
        $said = $this->payload[self::SAID_AT] ?? null;

        return is_string($said) ? Carbon::parse($said) : $this->occurred_at;
    }

    /** A line from before the numbers is about the first food. */
    public function foodNo(): int
    {
        return $this->food_no ?? 1;
    }

    /**
     * @return BelongsTo<Delivery, $this>
     */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }
}
