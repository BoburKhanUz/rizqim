<?php

namespace App\Domain\Agents\Models;

use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Enums\AgentPlaceRelease;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\PhotoImport\NameKey;
use App\Enums\StoreApplicationStage;
use App\Enums\StoreFormat;
use App\Models\District;
use App\Models\StoreApplication;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place an agent brings, from "Yangi joy" to the opening. Two things are not stored, so that they cannot disagree with what
 * is: the step (step()) and the store (the application's `store_id`). A table of the platform (TenantRls::PLATFORM_ONLY): an
 * agent's or a store's request reads and writes it inside App\Domain\Agents\Agents::rows().
 *
 * @property int $id
 * @property string $uuid made on the phone
 * @property int $agent_id who holds it today
 * @property int|null $application_id
 * @property string $name
 * @property string $name_key NameKey::of(name), kept by the model
 * @property StoreFormat $kind
 * @property float|null $lat
 * @property float|null $lng
 * @property string|null $address
 * @property int|null $district_id
 * @property float|null $seen_lat where the agent's phone was when the point was set
 * @property float|null $seen_lng
 * @property int|null $seen_accuracy_m
 * @property \Illuminate\Support\Carbon|null $seen_at
 * @property string|null $owner_name
 * @property string|null $owner_phone
 * @property string|null $tin
 * @property list<array{key: string, name: string, price: string|null, category_id: int|null}>|null $menu
 * @property array{delivery: bool, pickup: bool, delivery_fee: string|null, open: string|null, close: string|null, staff: array{self: bool, name: string|null, phone: string|null}|null}|null $work
 * @property string|null $photo_path
 * @property \Illuminate\Support\Carbon|null $photo_at
 * @property string|null $stand_photo_path
 * @property \Illuminate\Support\Carbon|null $stand_photo_at
 * @property \Illuminate\Support\Carbon|null $consent_asked_at
 * @property string|null $consent_via bot | sms: for the office only
 * @property \Illuminate\Support\Carbon|null $consent_at
 * @property array<string, mixed>|null $consent_terms the exact words, the commission in them and the agent's name
 * @property \Illuminate\Support\Carbon|null $reserved_until
 * @property \Illuminate\Support\Carbon|null $submitted_at
 * @property \Illuminate\Support\Carbon|null $returned_at
 * @property string|null $return_reason
 * @property \Illuminate\Support\Carbon|null $staff_trained_at
 * @property int|null $test_order_id
 * @property \Illuminate\Support\Carbon|null $test_passed_at
 * @property \Illuminate\Support\Carbon|null $released_at
 * @property AgentPlaceRelease|null $release_reason
 * @property int $version
 * @property int|null $pay_counted customers that count for its opening so far (App\Domain\Agents\Pay\AgentPayRun)
 * @property \Illuminate\Support\Carbon|null $pay_counted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Agent $agent
 * @property-read StoreApplication|null $application
 * @property-read District|null $district
 */
class AgentPlace extends Model
{
    public const MENU_MAX = 300;

    /** Where both pictures are (App\Domain\Agents\Enums\AgentPhoto): private, served to the holder and the office alone */
    public const PHOTO_DISK = 'local';

    /** step() in SQL, over the join of scopeWithStage(): AgentPlaceStepTest holds the two together */
    private const STEP_SQL = "CASE
        WHEN agent_places.released_at IS NOT NULL OR step_application.stage = 'rejected' THEN 'released'
        WHEN step_application.stage = 'active' THEN 'open'
        WHEN step_application.stage IN ('menu', 'devices', 'training', 'trial') THEN 'approved'
        WHEN step_application.stage = 'review' AND agent_places.submitted_at IS NOT NULL THEN 'in_review'
        WHEN agent_places.returned_at IS NOT NULL THEN 'returned'
        WHEN agent_places.consent_at IS NOT NULL THEN 'agreed'
        WHEN step_application.source <> 'agent' THEN 'lead'
        ELSE 'draft' END";

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'agent_id' => 'integer',
            'application_id' => 'integer',
            'kind' => StoreFormat::class,
            'lat' => 'float',
            'lng' => 'float',
            'district_id' => 'integer',
            'seen_lat' => 'float',
            'seen_lng' => 'float',
            'seen_accuracy_m' => 'integer',
            'seen_at' => 'datetime',
            'menu' => 'array',
            'work' => 'array',
            'photo_at' => 'datetime',
            'stand_photo_at' => 'datetime',
            'consent_asked_at' => 'datetime',
            'consent_at' => 'datetime',
            'consent_terms' => 'array',
            'reserved_until' => 'datetime',
            'submitted_at' => 'datetime',
            'returned_at' => 'datetime',
            'staff_trained_at' => 'datetime',
            'test_order_id' => 'integer',
            'test_passed_at' => 'datetime',
            'released_at' => 'datetime',
            'release_reason' => AgentPlaceRelease::class,
            'version' => 'integer',
            'pay_counted' => 'integer',
            'pay_counted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (AgentPlace $place) {
            if ($place->isDirty('name')) {
                $place->name_key = mb_substr(NameKey::of((string) $place->name), 0, 160);
            }
        });
    }

    /**
     * The first that holds wins. The office may move an application by hand at any time, so the stage has the last word; a
     * place in review that nobody has sent (an application of the site the office looks at itself) is still the agent's to fill in.
     */
    public function step(): AgentPlaceStep
    {
        $stage = $this->application?->stage;

        return match (true) {
            $this->released_at !== null, $stage === StoreApplicationStage::REJECTED => AgentPlaceStep::RELEASED,
            $stage === StoreApplicationStage::ACTIVE => AgentPlaceStep::OPEN,
            $stage?->needsStore() === true => AgentPlaceStep::APPROVED,
            $stage === StoreApplicationStage::REVIEW && $this->submitted_at !== null => AgentPlaceStep::IN_REVIEW,
            $this->returned_at !== null => AgentPlaceStep::RETURNED,
            $this->consent_at !== null => AgentPlaceStep::AGREED,
            $this->fromSite() => AgentPlaceStep::LEAD,
            default => AgentPlaceStep::DRAFT,
        };
    }

    /**
     * `work` without the name and number of who takes the orders.
     *
     * @return array<string, mixed>|null
     */
    public function workWithoutStaff(): ?array
    {
        $work = $this->work;
        if (isset($work['staff'])) {
            $work['staff'] = ['self' => $work['staff']['self'], 'name' => null, 'phone' => null];
        }

        return $work;
    }

    /** An application that came by itself and was given to the agent by the office */
    public function fromSite(): bool
    {
        return $this->application !== null && $this->application->source !== StoreApplication::SOURCE_AGENT;
    }

    /**
     * @param  Builder<AgentPlace>  $query
     */
    public function scopeInStep(Builder $query, AgentPlaceStep $step): void
    {
        self::joinStage($query);
        $query->select('agent_places.*')->whereRaw('(' . self::STEP_SQL . ') = ?', [$step->value]);
    }

    /**
     * How many places an agent holds in each step that has any.
     *
     * @return array<string, int> AgentPlaceStep value => number
     */
    public static function countsOf(int $agentId): array
    {
        $query = self::query()->where('agent_places.agent_id', $agentId);
        self::joinStage($query);

        return array_map(intval(...), $query->toBase()->selectRaw(self::STEP_SQL . ' AS step, count(*) AS n')->groupByRaw('1')->pluck('n', 'step')->all());
    }

    /**
     * @param  Builder<AgentPlace>  $query
     */
    private static function joinStage(Builder $query): void
    {
        $query->leftJoin('store_applications AS step_application', 'step_application.id', '=', 'agent_places.application_id');
    }

    /** One more line of "Tarix": with the agent who holds the place at this moment, or whose doing it is. No phone and no name in $data. */
    public function record(AgentPlaceEventKind $kind, ?User $by = null, array $data = [], ?Agent $of = null): AgentPlaceEvent
    {
        return AgentPlaceEvent::query()->create([
            'place_id' => $this->id, 'agent_id' => $of !== null ? $of->id : $this->agent_id, 'user_id' => $by?->id, 'kind' => $kind, 'data' => $data ?: null,
        ]);
    }

    /** phone_verifications.purpose of the owner's consent to this place: 32 characters at most, for any id. */
    public function consentPurpose(): string
    {
        return 'agent_consent:' . $this->id;
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * @return BelongsTo<StoreApplication, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(StoreApplication::class, 'application_id');
    }

    /**
     * @return BelongsTo<District, $this>
     */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /**
     * @return HasMany<AgentPlaceEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(AgentPlaceEvent::class, 'place_id')->orderBy('id');
    }
}
