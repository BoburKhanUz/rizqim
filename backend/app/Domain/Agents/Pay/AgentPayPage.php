<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\AgentSettings;
use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Enums\AgentFloorNeed;
use App\Domain\Agents\Enums\AgentOpeningState;
use App\Domain\Agents\Enums\AgentPayKey;
use App\Domain\Agents\Enums\AgentPayoutState;
use App\Domain\Agents\Http\AdminAgentShapes;
use App\Domain\Agents\Http\AgentShapes;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Models\AgentPlaceEvent;
use App\Domain\Agents\Pay\Models\AgentContract;
use App\Domain\Agents\Pay\Models\AgentDispute;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Domain\Agents\Pay\Models\AgentPayout;
use App\Domain\Agents\Pay\Models\AgentPayoutList;
use App\Services\Admin\Today\PlatformStats;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Haqim": a month of an agent's pay, for them and for the office. Read from the agents' own tables alone: an agent's request has every
 * store shut, and no order, customer or commission of a restaurant is told here.
 */
final class AgentPayPage
{
    /** Of the payments and the disputes, the latest */
    private const LATEST = 50;

    private const MONTHS = 24;

    public function __construct(private readonly AgentPayouts $payouts) {}

    /**
     * @param  string|null  $month  YYYY-MM; null: this one
     * @return array<string, mixed>
     *
     * @see AgentShapes::PAY
     */
    public function month(Agent $agent, ?string $month): array
    {
        return Agents::rows(function () use ($agent, $month) {
            $today = AgentPayPeriod::today();
            $month ??= substr($today, 0, 7);
            $first = "{$month}-01";
            $contracts = AgentContract::query()->where('agent_id', $agent->id)->get()->toBase();
            $terms = AgentPayTerms::load();
            $sums = self::in($month)->where('agent_id', $agent->id)->toBase()->selectRaw(AgentPayoutSums::SELECT)->first();
            [$openingSum, $shareSum, $floorSum] = [Money::of($sums->opening_sum ?? '0'), Money::of($sums->share_sum ?? '0'), Money::of($sums->floor_sum ?? '0')];
            $opening = $terms->of(AgentEntryKind::OPENING, $first);
            $share = $terms->of(AgentEntryKind::SHARE, $first);
            $places = $this->places($agent->id, $month, $contracts, $terms);
            $contract = AgentContracts::coveringOrLast($contracts, $today);

            return [
                'month' => $month,
                'months' => self::months($contracts, $today),
                'today' => $today,
                'total' => Money::sum($openingSum, $shareSum, $floorSum, $sums->correction_sum ?? '0')->toString(),
                'contract' => $contract !== null ? ['kind' => $contract->kind->value, 'state' => $contract->state($today)->value, 'starts_on' => $contract->starts_on, 'ends_on' => $contract->ends_on] : null,
                'opening' => [
                    'set' => $opening !== null, 'sum_each' => $opening !== null ? Money::of($opening[0])->toString() : null, 'orders' => $opening !== null ? (int) $opening[1] : null, 'days' => $opening !== null ? (int) $opening[2] : null,
                    'count' => (int) ($sums->openings ?? 0), 'sum' => $openingSum->toString(),
                ],
                'share' => [
                    'set' => $share !== null, 'percent' => $share !== null ? Money::of($share[0])->toString() : null, 'first_months' => $share !== null ? (int) $share[1] : null, 'later_percent' => $share !== null ? Money::of($share[2])->toString() : null,
                    'sum' => $shareSum->toString(), 'places' => count(array_filter($places, fn (array $place) => $place['orders'] > 0)),
                ],
                'floor' => $this->floor($agent->id, $first, $contracts, $terms, $floorSum),
                'corrections' => self::in($month)->with('place:id,uuid,name')->where('agent_id', $agent->id)->where('kind', AgentEntryKind::CORRECTION)->orderByDesc('earned_on')->orderByDesc('id')->get()
                    ->map(fn (AgentEntry $entry) => ['on' => $entry->earned_on, 'amount' => $entry->amount, 'reason' => (string) $entry->reason, 'place' => $entry->place?->only(['uuid', 'name'])])->values()->all(),
                'next' => $this->next($agent->id, $today),
                'debt' => self::debt($agent->id, $contracts, $today),
                // Under a month that is over: what has something of it inside, whole, whatever days its list is of
                'paid' => AgentPayout::query()->with('list')->where('agent_id', $agent->id)->whereNotNull('paid_at')->when($month < substr($today, 0, 7), fn ($query) => $query->whereIn('id', self::in($month)->where('agent_id', $agent->id)->whereNotNull('payout_id')->select('payout_id')))->orderByDesc('paid_at')->orderByDesc('id')->limit(self::LATEST)->get()
                    ->map(fn (AgentPayout $payout) => ['from' => $payout->list->period_from, 'to' => $payout->list->period_to, 'net' => $payout->net, 'tax' => $payout->tax, 'paid_on' => OpenedPlace::dayOf($payout->paid_at ?? now())])->values()->all(),
                'places' => $places,
                'disputes' => AgentDispute::query()->with(AgentDisputes::WITH_PLACE)->where('agent_id', $agent->id)->orderByDesc('id')->limit(self::LATEST)->get()->map(AgentDisputes::forAgent(...))->values()->all(),
                'dispute_days' => AgentSettings::disputeDays(),
            ];
        });
    }

    /**
     * The same for the office, with what it sees beside it.
     *
     * @param  bool  $words  whether they may read what was written in a dispute
     * @return array<string, mixed>
     *
     * @see AdminAgentShapes::AGENT_PAY
     *
     * @throws AgentRefusal not_found
     */
    public function forOffice(int $agentId, ?string $month, bool $words): array
    {
        return Agents::rows(function () use ($agentId, $month, $words) {
            $agent = Agent::query()->with('user:id,name')->find($agentId) ?? throw AgentRefusal::notFound();
            $pay = $this->month($agent, $month);
            if (!$words) {
                $pay['disputes'] = array_map(fn (array $dispute) => ['text' => null, 'answer' => null] + $dispute, $pay['disputes']);
            }

            return [
                'agent' => ['id' => $agent->id, 'name' => (string) $agent->user->name, 'state' => $agent->state()->value],
                'pay' => $pay,
                'contracts' => AgentContracts::rows($agent->id),
                'entries' => AgentEntryPresenter::entries(self::in($pay['month'])->with(AgentEntryPresenter::WITH)->where('agent_id', $agent->id)->where('kind', '!=', AgentEntryKind::SHARE)->orderBy('earned_on')->orderBy('id')->get()),
            ];
        });
    }

    /**
     * What an open place brings its holder this month. Inside Agents::rows().
     *
     * @return array<string, mixed>|null AgentShapes::PAY_PLACE
     */
    public static function ofPlace(AgentPlace $place): ?array
    {
        $opened = OpenedPlace::load(OpenedPlace::query()->whereKey($place->id));
        $contracts = AgentContract::query()->where('agent_id', $place->agent_id)->get()->toBase();

        return self::rows($place->agent_id, substr(AgentPayPeriod::today(), 0, 7), $opened, $contracts, AgentPayTerms::load())[0] ?? null;
    }

    /**
     * Those the agent holds, those that brought something in the month, and those they opened and customers are still counted at; the one
     * that brought most first.
     *
     * @param  Collection<int, AgentContract>  $contracts
     * @return list<array<string, mixed>>
     */
    private function places(int $agentId, string $month, Collection $contracts, AgentPayTerms $terms): array
    {
        $brought = self::in($month)->where('agent_id', $agentId)->whereIn('kind', [AgentEntryKind::OPENING, AgentEntryKind::SHARE])->distinct()->pluck('place_id');
        $held = AgentPlaceEvent::query()->where('agent_id', $agentId)->distinct()->select('place_id');
        $places = OpenedPlace::load(OpenedPlace::query()->where(fn ($query) => $query->where('agent_id', $agentId)->orWhereIn('id', $brought)->orWhereIn('id', $held)));
        $rows = self::rows($agentId, $month, $places->filter(fn (OpenedPlace $place) => $place->place->agent_id === $agentId || $place->openerId === $agentId || $brought->contains($place->place->id)), $contracts, $terms);
        $theirs = $places->filter(fn (OpenedPlace $place) => $place->place->agent_id === $agentId || $brought->contains($place->place->id))->map(fn (OpenedPlace $place) => $place->place->uuid)->flip();
        $rows = array_filter($rows, fn (array $row) => $theirs->has($row['uuid']) || $row['opening']['state'] === AgentOpeningState::COUNTING->value);
        usort($rows, fn (array $a, array $b) => Money::of($b['sum'])->compareTo($a['sum']) ?: strcmp($a['name'], $b['name']));

        return $rows;
    }

    /**
     * @param  Collection<int, OpenedPlace>  $places
     * @param  Collection<int, AgentContract>  $contracts
     * @return list<array<string, mixed>> AgentShapes::PAY_PLACE
     */
    private static function rows(int $agentId, string $month, Collection $places, Collection $contracts, AgentPayTerms $terms): array
    {
        // An order counts while something of its share is left
        $orders = self::in($month)->toBase()->where('agent_id', $agentId)->where('kind', AgentEntryKind::SHARE)->whereIn('place_id', $places->keys())->groupBy('place_id', 'order_id')->selectRaw('place_id, sum(amount) AS amount');
        $shares = DB::query()->fromSub($orders, 'of_orders')->groupBy('place_id')->selectRaw('place_id, count(*) FILTER (WHERE amount > 0) AS orders, sum(amount) AS amount')->get()->keyBy('place_id');
        $openings = AgentEntry::query()->where('agent_id', $agentId)->where('kind', AgentEntryKind::OPENING)->whereIn('place_id', $places->keys())->groupBy('place_id')->selectRaw('place_id, sum(amount) AS amount')->pluck('amount', 'place_id');

        return array_values($places->map(fn (OpenedPlace $place, int $id) => [
            'uuid' => $place->place->uuid,
            'name' => $place->place->name,
            'kind' => $place->place->kind->value,
            'orders' => (int) ($shares->get($id)->orders ?? 0),
            'sum' => Money::of($shares->get($id)->amount ?? '0')->toString(),
            'opening' => self::opening($agentId, $place, Money::of($openings->get($id) ?? '0'), $contracts, $terms),
        ])->all());
    }

    /**
     * @param  Collection<int, AgentContract>  $contracts  the agent's
     * @return array{state: string, counted: int|null, need: int|null, left_days: int|null, sum: string|null}
     */
    private static function opening(int $agentId, OpenedPlace $place, Money $earned, Collection $contracts, AgentPayTerms $terms): array
    {
        $say = fn (AgentOpeningState $state, ?int $counted = null, ?int $need = null, ?int $left = null, ?string $sum = null) => ['state' => $state->value, 'counted' => $counted, 'need' => $need, 'left_days' => $left, 'sum' => $sum];
        $term = $terms->of(AgentEntryKind::OPENING, $place->day);
        if ($place->openerId !== $agentId) {
            return $say(AgentOpeningState::OTHER_AGENT);
        }
        if (!$place->brought()) {
            return $say(AgentOpeningState::OFFICE);
        }
        if ($term === null) {
            return $say(AgentOpeningState::UNSET);
        }
        [$need, $counted] = [(int) $term[1], min((int) $place->place->pay_counted, (int) $term[1])];
        if ($earned->isPositive()) {
            return $say(AgentOpeningState::EARNED, $need, $need, sum: $earned->toString());
        }
        // Enough of them, and nothing for it: the day of the last one is covered by no contract either
        if (AgentContracts::covering($contracts, $place->day) === null || $counted === $need) {
            return $say(AgentOpeningState::NO_CONTRACT);
        }
        $until = $place->at->setTimezone(PlatformStats::TIMEZONE)->addDays((int) $term[2]);
        // Missed once a run has counted after the last moment: what came just before it is counted by the next one
        if ($place->place->pay_counted_at?->greaterThanOrEqualTo($until) === true) {
            return $say(AgentOpeningState::MISSED, $counted, $need);
        }

        return $say(AgentOpeningState::COUNTING, $counted, $need, max(0, (int) round(CarbonImmutable::parse(AgentPayPeriod::today())->diffInDays(CarbonImmutable::parse($until->toDateString())))));
    }

    /**
     * @param  Collection<int, AgentContract>  $contracts
     * @return array<string, mixed>|null
     */
    private function floor(int $agentId, string $first, Collection $contracts, AgentPayTerms $terms, Money $filled): ?array
    {
        // Asked before the places are read: most months have none
        if ($filled->isZero() && $terms->value(AgentPayKey::FLOOR_SUM, $first) === null) {
            return null;
        }
        $opened = OpenedPlace::load(OpenedPlace::query()->where(fn ($query) => $query->where('agent_id', $agentId)->orWhereIn('id', AgentPlaceEvent::query()->where('agent_id', $agentId)->select('place_id'))))
            ->filter(fn (OpenedPlace $place) => $place->openerId === $agentId);
        $floors = new AgentFloor($terms, $contracts, $opened);
        $floor = $floors->of($first);
        if ($floor === null) {
            // It was paid, and the terms or the contracts have been changed since: still a part of the month's sum
            $no = $floors->monthNo($first) ?? 1;

            return $filled->isZero() ? null : ['sum' => $filled->toString(), 'filled' => $filled->toString(), 'needs' => [], 'month_no' => $no, 'months' => $no];
        }

        return [
            'sum' => $floor['sum']->toString(),
            'filled' => $filled->isZero() ? null : $filled->toString(),
            'needs' => [['key' => AgentFloorNeed::PLACES->value, 'label' => AgentFloorNeed::PLACES->label(), 'have' => $floor['have'], 'need' => $floor['need']]],
            'month_no' => $floor['month_no'],
            'months' => $floor['months'],
        ];
    }

    /**
     * What the months before this one left below zero under the contract of today: it is taken from the next payment.
     *
     * @param  Collection<int, AgentContract>  $contracts
     */
    private static function debt(int $agentId, Collection $contracts, string $today): ?string
    {
        $contract = AgentContracts::covering($contracts, $today);
        if ($contract === null) {
            return null;
        }
        $left = Money::of((string) AgentEntry::query()->where('agent_id', $agentId)->where('contract_id', $contract->id)->whereNull('payout_id')->where('earned_on', '<', substr($today, 0, 8) . '01')->sum('amount'));

        return $left->isNegative() ? Money::zero()->minus($left)->toString() : null;
    }

    /**
     * What the coming pay-day brings: a payout that waits for its money, else the period that is over and has no list, else the one that runs.
     *
     * @return array{pays_on: string, late: bool, from: string, to: string, gross: string, tax: string|null, net: string|null}|null
     */
    private function next(int $agentId, string $today): ?array
    {
        $running = AgentPayPeriod::of($today);
        if ($running === null) {
            return null;
        }
        $waits = AgentPayout::query()->with('list')->where('agent_id', $agentId)->whereNull('paid_at')->whereHas('list', fn ($list) => $list->where('state', '!=', AgentPayoutState::REJECTED))->get()->groupBy('list_id')->sortKeys()->first();
        if ($waits !== null) {
            $list = $waits->firstOrFail()->list;

            return self::payment($waits->toBase(), $list->period_from, $list->period_to, AgentPayPeriod::of($list->period_from)->paysOn ?? $running->paysOn);
        }
        $listedTo = AgentPayoutList::query()->where('state', '!=', AgentPayoutState::REJECTED)->max('period_to');
        foreach ([$running->previous(), $running] as $period) {
            if ($listedTo !== null && $listedTo >= $period->to) {
                continue;
            }
            $payouts = $this->payouts->free($period->to, $agentId)->toBase();
            if ($payouts->isNotEmpty()) {
                return self::payment($payouts, $listedTo !== null ? max($period->from, CarbonImmutable::parse($listedTo)->addDay()->toDateString()) : $period->from, $period->to, $period->paysOn);
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, AgentPayout>  $payouts
     * @return array{pays_on: string, late: bool, from: string, to: string, gross: string, tax: string|null, net: string|null}
     */
    private static function payment(Collection $payouts, string $from, string $to, string $paysOn): array
    {
        $known = !$payouts->contains('net', null);
        $sum = fn (string $column): string => Money::sum(...$payouts->pluck($column))->toString();

        return ['pays_on' => $paysOn, 'late' => $paysOn < AgentPayPeriod::today(), 'from' => $from, 'to' => $to, 'gross' => $sum('gross'), 'tax' => $known ? $sum('tax') : null, 'net' => $known ? $sum('net') : null];
    }

    /**
     * From the month of their first contract to this one, the latest first.
     *
     * @param  Collection<int, AgentContract>  $contracts
     * @return list<string>
     */
    private static function months(Collection $contracts, string $today): array
    {
        $first = substr((string) $contracts->min('starts_on'), 0, 7);
        $month = CarbonImmutable::parse(substr($today, 0, 8) . '01');
        $months = [$month->format('Y-m')];
        while ($first !== '' && count($months) < self::MONTHS && ($month = $month->subMonth())->format('Y-m') >= $first) {
            $months[] = $month->format('Y-m');
        }

        return $months;
    }

    /**
     * The lines dated in a month.
     *
     * @return \Illuminate\Database\Eloquent\Builder<AgentEntry>
     */
    private static function in(string $month): \Illuminate\Database\Eloquent\Builder
    {
        return AgentEntry::query()->whereBetween('earned_on', ["{$month}-01", CarbonImmutable::parse("{$month}-01")->endOfMonth()->toDateString()]);
    }
}
