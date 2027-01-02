<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Models\AgentPlaceEvent;
use App\Enums\StoreApplicationStage;
use App\Services\Admin\Today\PlatformStats;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * An open place as the pay sees it: when it was opened and by whom, and whose it was at any moment since. Read from its events, for the
 * place itself knows only who holds it today.
 */
final readonly class OpenedPlace
{
    /**
     * @param  list<array{at: string, from: int}>  $moves  in the order they were made; `at` as a column holds it
     */
    private function __construct(
        public AgentPlace $place,
        public int $storeId,
        public CarbonImmutable $at,
        /** "2027-01-25", in Tashkent */
        public string $day,
        public int $openerId,
        private array $moves,
    ) {}

    /**
     * @return Builder<AgentPlace>
     */
    public static function query(): Builder
    {
        return AgentPlace::query()->whereNull('released_at')->whereHas('application', fn (Builder $application) => $application->where('stage', StoreApplicationStage::ACTIVE)->whereNotNull('store_id')->whereNotNull('activated_at'));
    }

    /**
     * @param  Builder<AgentPlace>|null  $places  of query(); null: all
     * @return Collection<int, self> by the place's id
     */
    public static function load(?Builder $places = null): Collection
    {
        $places = ($places ?? self::query())->with('application')->orderBy('id')->get();
        $events = AgentPlaceEvent::query()->whereIn('place_id', $places->modelKeys())->whereIn('kind', [AgentPlaceEventKind::OPENED, AgentPlaceEventKind::MOVED])->orderBy('id')->get()->groupBy('place_id');

        return $places->toBase()->mapWithKeys(fn (AgentPlace $place) => [$place->id => self::of($place, $events->get($place->id) ?? collect())]);
    }

    /**
     * @param  Collection<int, AgentPlaceEvent>  $events
     */
    private static function of(AgentPlace $place, Collection $events): self
    {
        $opened = $events->firstWhere('kind', AgentPlaceEventKind::OPENED);
        $moves = $events->where('kind', AgentPlaceEventKind::MOVED)->map(fn (AgentPlaceEvent $move) => ['at' => $move->created_at->format('Y-m-d H:i:s'), 'from' => (int) ($move->data['from_agent_id'] ?? $move->agent_id)])->values()->all();
        // The office opened it by hand: no event, only the application knows
        $at = CarbonImmutable::instance($opened !== null ? $opened->created_at : $place->application->activated_at ?? throw new \LogicException("The place {$place->id} is not open."));

        return new self($place, (int) $place->application?->store_id, $at, self::dayOf($at), $opened !== null ? $opened->agent_id : self::holder($place, $moves, $at), $moves);
    }

    /** Who held it then: a delivery of the very second of a move is the new one's. */
    public function holderAt(CarbonInterface $moment): int
    {
        return self::holder($this->place, $this->moves, $moment);
    }

    /** Whether the agent brought the owner too: a place the office opened without their consent is paid to nobody. */
    public function brought(): bool
    {
        return $this->place->consent_at !== null;
    }

    public static function dayOf(CarbonInterface $moment): string
    {
        return CarbonImmutable::instance($moment)->setTimezone(PlatformStats::TIMEZONE)->toDateString();
    }

    /**
     * @param  list<array{at: string, from: int}>  $moves
     */
    private static function holder(AgentPlace $place, array $moves, CarbonInterface $moment): int
    {
        $moment = CarbonImmutable::instance($moment)->utc()->format('Y-m-d H:i:s');
        foreach ($moves as $move) {
            if ($move['at'] > $moment) {
                return $move['from'];
            }
        }

        return $place->agent_id;
    }
}
