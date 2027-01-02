<?php

namespace App\Domain\Agents\Places;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Models\AgentPlaceEvent;
use App\Enums\StoreFormat;
use App\Models\Category;
use App\Models\District;
use App\Services\Admin\Stores\ApplicationPipeline;
use App\Services\Admin\Today\PlatformStats;
use App\Services\Audit\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What an agent types about a place (PUT /agents/places/{uuid}). The phone keeps its own copy and sends it when it can, so the same
 * may come twice, late, or from a second phone: what changes nothing is always fine, what changes something needs the version it
 * was written over.
 */
class PlaceDraft
{
    public function __construct(
        private readonly ApplicationPipeline $pipeline,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated by AgentDraftController::update; a key that is not there stays as it is
     *
     * @throws AgentRefusal not_found, place_exists, version_changed, not_editable, too_many_places
     * @throws ValidationException a district or a category that is not there
     */
    public function save(Agent $agent, string $uuid, array $data): AgentPlace
    {
        $version = isset($data['version']) ? (int) $data['version'] : null;

        return Agents::rows(fn () => DB::transaction(function () use ($agent, $uuid, $data, $version) {
            $place = AgentPlace::query()->where('uuid', $uuid)->first();
            if ($place === null && $version === null) {
                // Counted one after another; and the same new place sent twice at once is one place
                Agent::query()->whereKey($agent->id)->lock(Agent::LOCK)->first();
                $place = AgentPlace::query()->where('uuid', $uuid)->first();
                if ($place === null) {
                    return $this->begin($agent, $uuid, $data);
                }
            }
            $place = PlaceSteps::lock($place ?? throw AgentRefusal::notFound(), $agent);

            $changes = $this->changes($place, $data);
            if ($changes === []) {
                return $place;
            }
            if ($version === null) {
                throw new AgentRefusal(AgentReason::PLACE_EXISTS);
            }
            if (!$place->step()->editable()) {
                throw new AgentRefusal(AgentReason::NOT_EDITABLE);
            }
            if ($version !== $place->version) {
                throw new AgentRefusal(AgentReason::VERSION_CHANGED, ['place' => PlacePresenter::place($place)]);
            }
            if (array_key_exists('owner_phone', $changes)) {
                $this->endConsent($place, $changes['owner_phone'], $agent);
            }
            $place->update([...$changes, 'version' => $place->version + 1]);

            return $place;
        }));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function begin(Agent $agent, string $uuid, array $data): AgentPlace
    {
        $today = AgentPlaceEvent::query()->where('agent_id', $agent->id)->where('kind', AgentPlaceEventKind::CREATED)
            ->where('created_at', '>=', PlatformStats::column(PlatformStats::dayStart(PlatformStats::now())))->count();
        if ($today >= (int) config('agents.limits.places_per_day')) {
            throw new AgentRefusal(AgentReason::TOO_MANY_PLACES);
        }
        $place = new AgentPlace(['uuid' => $uuid, 'agent_id' => $agent->id, 'version' => 1]);
        $place->fill($this->changes($place, $data))->save();
        $place->record(AgentPlaceEventKind::CREATED, $agent->user);
        $this->audit->record('agents.place_created', $place, [], ['name' => $place->name]);

        return $place;
    }

    /**
     * The consent was of whoever has the phone: with another phone there is none, nor a reservation. The application waits unticked, so
     * nothing moves it on; the agent's own with the new number.
     */
    private function endConsent(AgentPlace $place, ?string $phone, Agent $agent): void
    {
        $agreed = $place->consent_at !== null;
        $place->fill(['consent_asked_at' => null, 'consent_via' => null, 'consent_at' => null, 'consent_terms' => null, 'reserved_until' => null, 'submitted_at' => null]);
        if (!$agreed) {
            return;
        }
        if ($place->application !== null) {
            $phone = ApplicationPipeline::normalizePhone((string) $phone);
            $this->pipeline->update($place->application, $phone !== null && !$place->fromSite() ? ['phone' => $phone] : []);
            $place->setRelation('application', $this->pipeline->tick($place->application, 'contacted', false, $agent->user));
        }
        $this->audit->record('agents.consent_ended', $place, [], [], ['why' => 'phone_changed']);
    }

    /**
     * The columns whose value is another one than now.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function changes(AgentPlace $place, array $data): array
    {
        $new = [];
        foreach (['name', 'address', 'owner_name', 'tin'] as $column) {
            if (array_key_exists($column, $data)) {
                $new[$column] = $data[$column];
            }
        }
        if (array_key_exists('kind', $data)) {
            $new['kind'] = $data['kind'] instanceof StoreFormat ? $data['kind'] : StoreFormat::from((string) $data['kind']);
        }
        if (array_key_exists('owner_phone', $data)) {
            $new['owner_phone'] = self::phone($data['owner_phone']);
        }
        if (array_key_exists('district_id', $data)) {
            $new['district_id'] = $data['district_id'] !== null ? (int) $data['district_id'] : null;
        }
        if (array_key_exists('menu', $data)) {
            $new['menu'] = $data['menu'] !== null ? array_map(self::dish(...), array_values($data['menu'])) : null;
        }
        if (array_key_exists('work', $data)) {
            $new['work'] = $data['work'] !== null ? self::work($data['work']) : null;
        }
        $changes = array_filter($new, fn (mixed $value, string $column) => self::plain($value) !== self::plain($place->getAttribute($column)), ARRAY_FILTER_USE_BOTH);
        if (array_key_exists('point', $data)) {
            $changes += self::point($place, $data['point']);
        }
        self::mustExist($changes);

        return $changes;
    }

    /**
     * @param  array<string, mixed>|null  $point
     * @return array<string, mixed>
     */
    private static function point(AgentPlace $place, ?array $point): array
    {
        $at = fn (string $key): ?float => isset($point[$key]) ? round((float) $point[$key], 7) : null;
        $spot = ['lat' => $at('lat'), 'lng' => $at('lng')];
        $seen = ['seen_lat' => $at('seen_lat'), 'seen_lng' => $at('seen_lng'), 'seen_accuracy_m' => $at('seen_lat') !== null && isset($point['seen_accuracy_m']) ? (int) $point['seen_accuracy_m'] : null];
        $same = fn (array $values): bool => $values === array_map(fn (string $column) => $place->getAttribute($column), array_combine(array_keys($values), array_keys($values)));
        // The same point again without a position: where the phone was when it was set is still known
        if ($same($spot) && ($seen['seen_lat'] === null || $same($seen))) {
            return [];
        }

        return [...$spot, ...$seen, 'seen_at' => $seen['seen_lat'] !== null ? now() : null];
    }

    /**
     * @param  array<string, mixed>  $dish
     * @return array{key: string, name: string, price: string|null, category_id: int|null}
     */
    private static function dish(array $dish): array
    {
        $price = Money::of($dish['price'] ?? 0);

        return [
            'key' => (string) $dish['key'],
            'name' => (string) $dish['name'],
            'price' => $price->isPositive() ? $price->toString() : null,
            'category_id' => isset($dish['category_id']) ? (int) $dish['category_id'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $work
     * @return array<string, mixed>
     */
    private static function work(array $work): array
    {
        $staff = $work['staff'] ?? null;
        $self = (bool) ($staff['self'] ?? false);

        return [
            'delivery' => (bool) $work['delivery'],
            'pickup' => (bool) $work['pickup'],
            'delivery_fee' => isset($work['delivery_fee']) ? Money::of($work['delivery_fee'])->toString() : null,
            'open' => $work['open'] ?? null,
            'close' => $work['close'] ?? null,
            'staff' => $staff !== null ? ['self' => $self, 'name' => $self ? null : $staff['name'] ?? null, 'phone' => $self ? null : self::phone($staff['phone'] ?? null)] : null,
        ];
    }

    /** As the whole system writes one; what is not a phone yet stays as typed, and no code goes there. */
    private static function phone(?string $typed): ?string
    {
        return $typed === null ? null : ApplicationPipeline::normalizePhone($typed) ?? $typed;
    }

    /** jsonb gives an object's keys back in an order of its own. */
    private static function plain(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::plain(...), $value);
    }

    /**
     * @param  array<string, mixed>  $changes
     *
     * @throws ValidationException
     */
    private static function mustExist(array $changes): void
    {
        $wrong = [];
        if (isset($changes['district_id']) && !District::query()->whereKey($changes['district_id'])->exists()) {
            $wrong['district_id'] = 'Tuman topilmadi. Boshqasini tanlang.';
        }
        $used = array_filter(array_column($changes['menu'] ?? [], 'category_id'));
        $known = $used !== [] ? Category::query()->whereKey(array_values(array_unique($used)))->pluck('id')->all() : [];
        foreach ($changes['menu'] ?? [] as $i => $dish) {
            if ($dish['category_id'] !== null && !in_array($dish['category_id'], $known, true)) {
                $wrong["menu.{$i}.category_id"] = 'Taom turi topilmadi. Boshqasini tanlang.';
            }
        }
        if ($wrong !== []) {
            throw ValidationException::withMessages($wrong);
        }
    }
}
