<?php

namespace App\Domain\Partner\Models;

use App\Domain\Partner\Enums\OrderAlertChannel;
use App\Domain\Partner\Enums\OrderAlertClock;
use App\Domain\Partner\Enums\OrderAlertDeliveryStatus;
use App\Domain\Partner\Enums\OrderAlertPriority;
use App\Models\Concerns\BelongsToStore;
use App\Models\Device;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 8, H0 (docs/PHASE8_PLAN.md 4.7, 6.1): one ring handed to one phone, one reminder in Telegram or one SMS, and
 * for a ring what the phone reported back (POST /staff/alerts/receipts). Never a phone number. The push row with
 * `seq` MUTE_SEQ is no ring but the mark that this phone muted the alert (`muted_at`). `store_id` is the alert's
 * store; the user and the device may be another store's (5.3, linked accounts). Under row-level security
 * (TenantRls::TABLES).
 *
 * @property int $id
 * @property int $store_id
 * @property int $alert_id
 * @property int|null $user_id null: the store's Telegram group, or an extra phone
 * @property int|null $device_id push only
 * @property OrderAlertChannel $channel
 * @property int $tier
 * @property int|null $seq push only
 * @property int|null $extra_phone_no SMS only: which of the store's extra phones (SmsRecipient: 1, 2; 3 and more: the ones that took their places)
 * @property \Illuminate\Support\Carbon|null $sent_at with milliseconds; null: a mute mark, or dropped before sending
 * @property OrderAlertDeliveryStatus|null $provider_status null until the provider answered
 * @property \Illuminate\Support\Carbon|null $received_at with milliseconds
 * @property OrderAlertClock|null $received_clock
 * @property bool|null $shown
 * @property OrderAlertPriority|null $priority_delivered
 * @property bool|null $dnd
 * @property \Illuminate\Support\Carbon|null $muted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class OrderAlertDelivery extends Model
{
    use BelongsToStore;

    /** `seq` of the mute mark; a ring's starts at 1 */
    public const MUTE_SEQ = 0;

    public const UPDATED_AT = null;

    /** sent_at and received_at keep milliseconds: their difference is the delay of a ring */
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = [
        'store_id', 'alert_id', 'user_id', 'device_id', 'channel', 'tier', 'seq', 'extra_phone_no', 'sent_at', 'provider_status', 'received_at',
        'received_clock', 'shown', 'priority_delivered', 'dnd', 'muted_at', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'alert_id' => 'integer',
            'user_id' => 'integer',
            'device_id' => 'integer',
            'channel' => OrderAlertChannel::class,
            'tier' => 'integer',
            'seq' => 'integer',
            'extra_phone_no' => 'integer',
            'sent_at' => 'datetime',
            'provider_status' => OrderAlertDeliveryStatus::class,
            'received_at' => 'datetime',
            'received_clock' => OrderAlertClock::class,
            'shown' => 'boolean',
            'priority_delivered' => OrderAlertPriority::class,
            'dnd' => 'boolean',
            'muted_at' => 'datetime',
        ];
    }

    /**
     * The rings (not the mute marks, not Telegram, not SMS).
     *
     * @param  Builder<self>  $query
     */
    public function scopeRings(Builder $query): void
    {
        $query->where('channel', OrderAlertChannel::PUSH->value)->where('seq', '>', self::MUTE_SEQ);
    }

    /**
     * What really went out: not a mute mark, not what the server dropped before sending.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSent(Builder $query): void
    {
        $query->whereNotNull('sent_at');
    }

    /**
     * @return BelongsTo<OrderAlert, $this>
     */
    public function alert(): BelongsTo
    {
        return $this->belongsTo(OrderAlert::class, 'alert_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
