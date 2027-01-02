<?php

namespace App\Domain\Agents\People;

use App\Domain\Agents\Agents;
use App\Domain\Agents\AgentSettings;
use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Enums\AgentTodayWhy;
use App\Domain\Agents\Http\AgentShapes;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Models\AgentPlaceEvent;
use App\Domain\Agents\Places\PlacePresenter;
use App\Domain\PhotoImport\NameKey;
use App\Enums\CommissionChannel;
use App\Enums\StoreApplicationStage;
use App\Models\Category;
use App\Models\District;
use App\Services\Admin\Today\PlatformStats;
use App\Services\Finance\Billing\CommissionPolicy;
use Illuminate\Database\Eloquent\Builder;

/** What an agent reads of their own: "Men", "Bugun", "Joylarim". */
final class AgentPages
{
    private const PER_PAGE = 50;

    /** What an agent did, or what came of it at once; the office's own acts are not theirs */
    private const DONE = [
        AgentPlaceEventKind::CREATED, AgentPlaceEventKind::CONTACTED, AgentPlaceEventKind::CONSENTED, AgentPlaceEventKind::SUBMITTED,
        AgentPlaceEventKind::TEST_PASSED, AgentPlaceEventKind::OPENED, AgentPlaceEventKind::POS_WANTED,
    ];

    public function __construct(private readonly CommissionPolicy $commission) {}

    /**
     * @return array<string, mixed>
     *
     * @see AgentShapes::ME
     */
    public function me(Agent $agent): array
    {
        return Agents::rows(function () use ($agent) {
            $named = static fn (District|Category $row): array => ['id' => (int) $row->id, 'name' => (string) ($row instanceof District ? $row->name_uz : $row->name)];

            return [
                'id' => $agent->id,
                'name' => (string) $agent->user->name,
                'area' => $agent->area(),
                'region' => ['id' => $agent->region_id, 'name' => (string) $agent->region->name_uz],
                'district' => $agent->district !== null ? $named($agent->district) : null,
                'districts' => $agent->region->districts()->orderBy('name_uz')->get()->map($named)->values()->all(),
                // Those a dish can be in, as the reading of a menu's photo offers them
                'categories' => Category::query()->where('is_active', true)->whereDoesntHave('children')->orderBy('sort_order')->orderBy('id')->get()->map($named)->values()->all(),
                'kinds' => PlacePresenter::kinds(),
                'texts' => ['min_dishes' => AgentSettings::minDishes(), 'pay_text' => AgentSettings::payText(), 'office_contact' => AgentSettings::officeContact()],
                'commission' => [
                    'rizqim_courier' => $this->commission->defaultRate(CommissionChannel::RIZQIM_COURIER),
                    'own_delivery' => $this->commission->defaultRate(CommissionChannel::OWN_DELIVERY),
                    'pickup' => $this->commission->defaultRate(CommissionChannel::PICKUP),
                ],
            ];
        });
    }

    /**
     * @return array<string, mixed>
     *
     * @see AgentShapes::TODAY
     */
    public function today(Agent $agent): array
    {
        $today = now(PlatformStats::TIMEZONE);

        return Agents::rows(function () use ($agent, $today) {
            $places = AgentPlace::query()->with(PlacePresenter::WITH)->where('agent_id', $agent->id)->whereNull('released_at')
                ->whereDoesntHave('application', fn (Builder $application) => $application->whereIn('stage', [StoreApplicationStage::ACTIVE, StoreApplicationStage::REJECTED]))
                ->orderBy('id')->get();
            $order = array_flip(array_column(AgentTodayWhy::cases(), 'value'));
            $go = $places->map(fn (AgentPlace $place) => ['place' => $place, 'why' => self::why($place->step())?->value, 'due_on' => PlacePresenter::dueOn($place)])
                ->whereNotNull('why')
                // Without a day: after those that have one
                ->sortBy(fn (array $row) => [$order[$row['why']], $row['due_on'] ?? '9999'])
                ->map(fn (array $row) => ['place' => PlacePresenter::row($row['place'])] + $row)->values()->all();

            return ['date' => $today->format('Y-m-d'), 'go' => $go, 'done_today' => $this->doneSince($agent, $today->copy()->startOfDay()->utc())];
        });
    }

    /**
     * @return array<string, mixed>
     *
     * @see AgentShapes::PLACES
     */
    public function places(Agent $agent, ?AgentPlaceStep $step, string $name, int $page): array
    {
        return Agents::rows(function () use ($agent, $step, $name, $page) {
            $key = NameKey::of($name);
            $places = AgentPlace::query()->with(PlacePresenter::WITH)->where('agent_places.agent_id', $agent->id)
                ->when($step !== null, fn (Builder $query) => $query->inStep($step))
                // Letters and digits only, so nothing in it is a pattern; a name without any is nobody's
                ->when(trim($name) !== '', fn (Builder $query) => $key === '' ? $query->whereRaw('false') : $query->where('agent_places.name_key', 'like', '%' . str_replace('_', '\_', $key) . '%'))
                ->orderByDesc('agent_places.id')->paginate(self::PER_PAGE, page: $page);

            return [
                'places' => $places->getCollection()->map(PlacePresenter::row(...))->values()->all(),
                'counts' => array_replace(array_fill_keys(array_column(AgentPlaceStep::cases(), 'value'), 0), AgentPlace::countsOf($agent->id)),
                'total' => $places->total(),
                'page' => $places->currentPage(),
                'has_more' => $places->hasMorePages(),
            ];
        });
    }

    private static function why(AgentPlaceStep $step): ?AgentTodayWhy
    {
        return match ($step) {
            AgentPlaceStep::APPROVED => AgentTodayWhy::APPROVED,
            AgentPlaceStep::RETURNED => AgentTodayWhy::RETURNED,
            AgentPlaceStep::LEAD => AgentTodayWhy::LEAD,
            AgentPlaceStep::DRAFT, AgentPlaceStep::AGREED => AgentTodayWhy::DRAFT,
            default => null,
        };
    }

    /**
     * One line per place that is theirs still: the last thing done to it.
     *
     * @return list<array{uuid: string, name: string, kind: string, label: string, at: string}>
     */
    private function doneSince(Agent $agent, \DateTimeInterface $since): array
    {
        return AgentPlaceEvent::query()->with('place')->where('agent_id', $agent->id)->where('created_at', '>=', $since)->whereIn('kind', self::DONE)
            // By themself, or by the owner and the server (nobody): not by the office
            ->where(fn (Builder $by) => $by->where('user_id', $agent->user_id)->orWhereNull('user_id'))
            ->whereHas('place', fn (Builder $place) => $place->where('agent_id', $agent->id))
            ->orderByDesc('id')->get()->unique('place_id')
            ->map(fn (AgentPlaceEvent $event) => [
                'uuid' => $event->place->uuid, 'name' => $event->place->name, 'kind' => $event->kind->value, 'label' => $event->kind->label(), 'at' => $event->created_at->toIso8601String(),
            ])->values()->all();
    }
}
