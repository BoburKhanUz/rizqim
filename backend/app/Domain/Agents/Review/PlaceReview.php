<?php

namespace App\Domain\Agents\Review;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\AgentSettings;
use App\Domain\Agents\Enums\AgentPhoto;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Enums\AgentQueue;
use App\Domain\Agents\Http\AdminAgentShapes;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Models\AgentPlaceEvent;
use App\Domain\Agents\Opening\OpeningChecks;
use App\Domain\Agents\Places\PlacePresenter;
use App\Domain\Delivery\Geometry;
use App\Domain\PhotoImport\NameKey;
use App\Enums\StoreApplicationStage;
use App\Models\Category;
use App\Models\User;
use App\Services\Admin\AdminPii;
use App\Services\Admin\Stores\StoreProvisioner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * What the office sees of the places the agents bring: two lists, and one place with what to look at before the restaurant is
 * made. Nothing here refuses anything, and nothing of it is ever told to an agent.
 */
class PlaceReview
{
    private const WITH = [...PlacePresenter::WITH, 'agent.user:id,name'];

    /** The longest waiting; `counts` are of all */
    private const ROWS = 200;

    public function __construct(private readonly AdminPii $pii) {}

    /**
     * @return array<string, mixed> AdminAgentShapes::QUEUE
     *
     * @see AdminAgentShapes::QUEUE
     */
    public function queue(AgentQueue $queue): array
    {
        $places = Agents::rows(fn () => self::waiting($queue)->with(self::WITH)->orderByRaw('coalesce(agent_places.submitted_at, agent_places.created_at)')->orderBy('agent_places.id')->limit(self::ROWS)->get());
        $known = self::known($places);

        return Agents::rows(fn () => [
            'places' => $places->map(fn (AgentPlace $place) => $this->row($place, $known))->all(),
            'counts' => array_combine(array_column(AgentQueue::cases(), 'value'), array_map(fn (AgentQueue $of) => self::waiting($of)->count(), AgentQueue::cases())),
        ]);
    }

    /**
     * @return array<string, mixed> AdminAgentShapes::REVIEW
     *
     * @throws AgentRefusal not_found
     *
     * @see AdminAgentShapes::REVIEW
     */
    public function show(string $uuid, User $member): array
    {
        $place = self::find($uuid);
        $step = $place->step();
        $application = $place->application;
        $phone = fn (?string $phone): ?string => $this->pii->phone($member, $phone, 'agent_place', $place->id);
        $staffPhone = $phone($place->work['staff']['phone'] ?? null);
        $work = $place->work;
        if (isset($work['staff'])) {
            $work['staff']['phone'] = $staffPhone;
        }
        $categories = Category::query()->whereIn('id', array_filter(array_column($place->menu ?? [], 'category_id')))->pluck('name', 'id');
        $facts = $this->facts($place, self::known(collect([$place])));
        $facts['staff']['phone'] = $staffPhone;
        if ($facts['consent']['applicant'] !== null) {
            $facts['consent']['applicant']['phone'] = (string) $phone($facts['consent']['applicant']['phone']);
        }
        $events = Agents::rows(fn () => $place->events()->get());
        $names = User::query()->whereIn('id', $events->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        return [
            'uuid' => $place->uuid,
            'version' => $place->version,
            'name' => $place->name,
            'kind' => $place->kind->value,
            'kind_label' => PlacePresenter::kindLabel($place->kind),
            'address' => $place->address,
            'district' => $place->district !== null ? ['id' => (int) $place->district->id, 'name' => (string) $place->district->name_uz] : null,
            'lat' => $place->lat,
            'lng' => $place->lng,
            'step' => $step->value,
            'step_label' => $step->label(),
            'agent' => self::holder($place->agent),
            'application' => $application !== null ? [
                'uuid' => $application->uuid, 'stage' => $application->stage->value, 'source' => $application->source, 'store_id' => $application->store_id !== null ? (int) $application->store_id : null,
            ] : null,
            'owner_name' => $place->owner_name,
            'owner_phone' => $phone($place->owner_phone),
            'tin' => $place->tin,
            'menu' => array_map(fn (array $dish) => [...$dish, 'category' => $categories[$dish['category_id']] ?? null], $place->menu ?? []),
            'work' => $work,
            'photo' => $place->photo_path !== null,
            'stand_photo' => $place->stand_photo_path !== null,
            'submitted_at' => self::iso($place->submitted_at),
            'returned_at' => self::iso($place->returned_at),
            'return_reason' => $place->return_reason,
            'reserved_until' => self::iso($place->reserved_until),
            'facts' => $facts,
            'events' => $events->map(fn (AgentPlaceEvent $event) => [
                'kind' => $event->kind->value, 'label' => $event->kind->label(), 'at' => $event->created_at->toIso8601String(), 'by' => $names[$event->user_id] ?? null,
            ])->all(),
        ];
    }

    /**
     * @throws AgentRefusal not_found
     */
    public function photo(string $uuid, AgentPhoto $photo): string
    {
        $path = self::find($uuid)->getAttribute($photo->pathColumn());

        return ($path !== null ? Storage::disk(AgentPlace::PHOTO_DISK)->get($path) : null) ?? throw AgentRefusal::notFound();
    }

    /**
     * @throws AgentRefusal not_found
     */
    private static function find(string $uuid): AgentPlace
    {
        return Agents::rows(fn () => AgentPlace::query()->with(self::WITH)->where('uuid', strtolower($uuid))->first()) ?? throw AgentRefusal::notFound();
    }

    /**
     * @return Builder<AgentPlace>
     */
    private static function waiting(AgentQueue $queue): Builder
    {
        return match ($queue) {
            AgentQueue::CHECK => AgentPlace::query()->inStep(AgentPlaceStep::IN_REVIEW),
            AgentQueue::UNASSIGNED => AgentPlace::query()->whereNull('released_at')->whereHas('agent', fn (Builder $agent) => $agent->whereNotNull('blocked_at'))
                ->whereDoesntHave('application', fn (Builder $application) => $application->whereIn('stage', [StoreApplicationStage::ACTIVE->value, StoreApplicationStage::REJECTED->value])),
        };
    }

    /**
     * What the facts of these places are told from: the same few questions however many they are.
     *
     * @param  Collection<int, AgentPlace>  $places
     * @return array{consents: array<string, list<int>>, duplicates: array<int, list<array{kind: string, name: string, address: string|null, metres: int|null, same: list<string>}>>, taken: list<string>, agents: list<string>, managers: array<int, string>, min_dishes: int|null, radius: int|null}
     */
    private static function known(Collection $places): array
    {
        $staff = array_values(array_unique(array_filter($places->map(fn (AgentPlace $place) => $place->work['staff']['phone'] ?? null)->all())));
        $owners = $places->pluck('owner_phone')->filter()->unique();

        return [
            // Places by the phone that has agreed
            'consents' => Agents::rows(fn () => AgentPlace::query()->whereIn('owner_phone', $owners)->whereNotNull('consent_at')->get(['id', 'owner_phone']))
                ->groupBy('owner_phone')->map(fn (Collection $agreed) => $agreed->modelKeys())->all(),
            'duplicates' => PlaceDuplicates::of($places),
            'taken' => StoreProvisioner::takenPhones($staff),
            'agents' => Agent::phonesAmong([...$staff, ...$owners->values()->all()]),
            'managers' => OpeningChecks::managers($places->pluck('application.store_id')->filter()->values()->all()),
            'min_dishes' => AgentSettings::minDishes(),
            'radius' => AgentSettings::pointRadius(),
        ];
    }

    /**
     * @param  array<string, mixed>  $known  known()
     * @return array<string, mixed> AdminAgentShapes::QUEUE_ROW
     *
     * @see AdminAgentShapes::QUEUE_ROW
     */
    private function row(AgentPlace $place, array $known): array
    {
        $step = $place->step();
        ['duplicates' => $duplicates] = $facts = $this->facts($place, $known);
        unset($facts['duplicates']);

        return [
            'uuid' => $place->uuid,
            'name' => $place->name,
            'kind' => $place->kind->value,
            'kind_label' => PlacePresenter::kindLabel($place->kind),
            'address' => $place->address,
            'district' => $place->district?->name_uz,
            'agent' => self::holder($place->agent),
            'step' => $step->value,
            'step_label' => $step->label(),
            'submitted_at' => self::iso($place->submitted_at),
            'duplicates' => count($duplicates['rows']),
            'warnings' => count(array_filter($facts, fn (array $fact) => !$fact['ok'])),
        ];
    }

    /**
     * @param  array<string, mixed>  $known  known()
     * @return array{consent: array{ok: bool, at: string|null, via: string|null, words: string|null, phone_had_consent_before: bool, applicant: array{name: string, phone: string}|null, asked_name: string|null, is_agent: bool}, point: array{ok: bool, metres: int|null, accuracy_m: int|null, seen_at: string|null}, menu: array{ok: bool, dishes: int, with_price: int, min: int|null}, duplicates: array{ok: bool, rows: list<array{kind: string, name: string, address: string|null, metres: int|null, same: list<string>}>}, staff: array{ok: bool, self: bool, name: string|null, phone: string|null, employee_elsewhere: bool, is_agent: bool}}
     */
    private function facts(AgentPlace $place, array $known): array
    {
        $before = $place->owner_phone !== null && array_diff($known['consents'][$place->owner_phone] ?? [], [$place->id]) !== [];
        $applicant = $place->fromSite() && $place->application?->phone !== $place->owner_phone ? ['name' => $place->application->owner_name, 'phone' => $place->application->phone] : null;
        $asked = $place->consent_terms['place'] ?? null;
        $asked = $asked !== null && NameKey::of($asked) !== NameKey::of($place->name) ? $asked : null;
        $metres = $place->lat !== null && $place->seen_lat !== null ? (int) round(Geometry::haversineKm($place->lat, (float) $place->lng, $place->seen_lat, (float) $place->seen_lng) * 1000) : null;
        $menu = $place->menu ?? [];
        $priced = count(array_filter($menu, fn (array $dish) => $dish['price'] !== null));
        $min = $known['min_dishes'];
        $duplicates = $known['duplicates'][$place->id];
        $ownerIsAgent = in_array($place->owner_phone, $known['agents'], true);
        $staff = $place->work['staff'] ?? null;
        $self = $staff['self'] ?? false;
        $name = $staff === null || $self ? null : OpeningChecks::staffName($place, $known['managers']);
        $elsewhere = $staff !== null && !$self && in_array($staff['phone'], $known['taken'], true);
        $isAgent = $staff !== null && !$self && in_array($staff['phone'], $known['agents'], true);

        return [
            'consent' => ['ok' => $place->consent_at !== null && !$before && $applicant === null && $asked === null && !$ownerIsAgent, 'at' => self::iso($place->consent_at), 'via' => $place->consent_via, 'words' => $place->consent_terms['words'] ?? null, 'phone_had_consent_before' => $before, 'applicant' => $applicant, 'asked_name' => $asked, 'is_agent' => $ownerIsAgent],
            'point' => ['ok' => $metres !== null && $metres <= ($known['radius'] ?? PHP_INT_MAX), 'metres' => $metres, 'accuracy_m' => $place->seen_accuracy_m, 'seen_at' => self::iso($place->seen_at)],
            'menu' => ['ok' => $priced === count($menu) && $priced >= ($min ?? 1), 'dishes' => count($menu), 'with_price' => $priced, 'min' => $min],
            'duplicates' => ['ok' => $duplicates === [], 'rows' => $duplicates],
            'staff' => ['ok' => ($self || $name !== null) && !$elsewhere && !$isAgent, 'self' => $self, 'name' => $name, 'phone' => $staff['phone'] ?? null, 'employee_elsewhere' => $elsewhere, 'is_agent' => $isAgent],
        ];
    }

    /**
     * @return array{id: int, name: string, state: string}
     */
    private static function holder(Agent $agent): array
    {
        return ['id' => $agent->id, 'name' => (string) $agent->user->name, 'state' => $agent->state()->value];
    }

    private static function iso(?Carbon $at): ?string
    {
        return $at?->toIso8601String();
    }
}
