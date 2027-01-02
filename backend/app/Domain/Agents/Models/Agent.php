<?php

namespace App\Domain\Agents\Models;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentState;
use App\Models\District;
use App\Models\Region;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A RIZQIM field agent: what the office and the sign-in know of them. The name is the account's (users). A table of the
 * platform (TenantRls::PLATFORM_ONLY): an agent's or a store's request reads and writes it inside App\Domain\Agents\Agents::rows().
 *
 * @property int $id
 * @property int $user_id
 * @property string $phone
 * @property int|null $telegram_id
 * @property string|null $telegram_username
 * @property int $region_id
 * @property int|null $district_id null: the whole region
 * @property string|null $invite_hash sha256
 * @property \Illuminate\Support\Carbon|null $invite_expires_at
 * @property int $invited_by
 * @property \Illuminate\Support\Carbon|null $joined_at
 * @property \Illuminate\Support\Carbon|null $consent_at
 * @property string|null $consent_version
 * @property \Illuminate\Support\Carbon|null $blocked_at
 * @property int|null $blocked_by
 * @property string|null $block_reason
 * @property \Illuminate\Support\Carbon|null $last_seen_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User $user
 * @property-read Region $region
 * @property-read District|null $district
 */
class Agent extends Model
{
    /**
     * For lock(), never lockForUpdate(): each event of a place has a foreign key to this row, and whoever writes one holds the place
     * that the holder of this lock may be waiting for. Before any place.
     */
    public const LOCK = 'for no key update';

    protected $guarded = ['id'];

    protected $hidden = ['invite_hash'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'telegram_id' => 'integer',
            'region_id' => 'integer',
            'district_id' => 'integer',
            'invite_expires_at' => 'datetime',
            'invited_by' => 'integer',
            'joined_at' => 'datetime',
            'consent_at' => 'datetime',
            'blocked_at' => 'datetime',
            'blocked_by' => 'integer',
            'last_seen_at' => 'datetime',
        ];
    }

    public function state(): AgentState
    {
        return match (true) {
            $this->blocked_at !== null => AgentState::BLOCKED,
            $this->joined_at !== null => AgentState::ACTIVE,
            default => AgentState::INVITED,
        };
    }

    /**
     * Whether any of these numbers is an agent's, a former one's too: none of them agrees for a restaurant or takes its orders.
     *
     * @param  string|null  ...$phones  normalized; null: nobody's
     */
    public static function hasPhone(?string ...$phones): bool
    {
        return self::phonesAmong(array_values(array_filter($phones))) !== [];
    }

    /**
     * Those of $phones that are an agent's: the one they were invited by, or one whose account has an agent's Telegram.
     *
     * @param  list<string>  $phones  normalized
     * @return list<string>
     */
    public static function phonesAmong(array $phones): array
    {
        if ($phones === []) {
            return [];
        }
        $telegrams = User::query()->whereIn('phone', $phones)->whereNotNull('telegram_id')->get(['phone', 'telegram_id'])
            ->filter(fn (User $user) => ctype_digit((string) $user->telegram_id))->groupBy('telegram_id')->map->pluck('phone');
        $agents = Agents::rows(fn () => self::query()->whereIn('phone', $phones)->orWhereIn('telegram_id', $telegrams->keys())->get(['phone', 'telegram_id']));

        return array_values(array_intersect($phones, $agents->flatMap(fn (self $agent) => [$agent->phone, ...($telegrams[$agent->telegram_id] ?? [])])->all()));
    }

    /** Where they work, as people say it: the district, or the whole region. */
    public function area(): string
    {
        return $this->district !== null ? (string) $this->district->name_uz : (string) $this->region->name_uz;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Region, $this>
     */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /**
     * @return BelongsTo<District, $this>
     */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /**
     * @return HasMany<AgentPlace, $this>
     */
    public function places(): HasMany
    {
        return $this->hasMany(AgentPlace::class);
    }
}
