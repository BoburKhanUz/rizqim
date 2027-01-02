<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\AgentSettings;
use App\Domain\Agents\Enums\AgentContractState;
use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Http\AdminAgentShapes;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Models\AgentPlaceEvent;
use App\Domain\Agents\Pay\Models\AgentContract;
use App\Domain\Agents\Pay\Models\AgentDispute;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Domain\Agents\Pay\Models\AgentPayout;
use App\Domain\Agents\Pay\Models\AgentPayoutList;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\Today\PlatformStats;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** "To'lov" of the control centre: the lists of the agents' payouts, and what the office has still to do. */
final class AgentPayoutPresenter
{
    /** From how many days before its end a contract that nothing follows is said to end soon */
    private const ENDS_SOON_DAYS = 14;

    /** How long after the payment an order given back is still looked for */
    private const LOOKS_BACK_DAYS = 90;

    private const PAGE = 20;

    private const SUMS = ['opening_sum', 'share_sum', 'floor_sum', 'correction_sum', 'gross'];

    public function __construct(private readonly AgentPayouts $payouts) {}

    /**
     * @return array<string, mixed>
     *
     * @see AdminAgentShapes::PAY
     */
    public function tab(): array
    {
        return Agents::rows(function () {
            $next = $this->payouts->next();
            $next === null ?: $next['payouts']->load(['contract.author:id,name', 'contract.startChanger:id,name']);
            $lists = AgentPayoutList::query()->with(['maker:id,name', 'decider:id,name', 'payouts'])->orderByDesc('id')->cursorPaginate(self::PAGE);

            return [
                'next' => $next === null ? null : [
                    'period_from' => $next['from'], 'period_to' => $next['to'], 'pays_on' => $next['pays_on'],
                    'totals' => self::totals($next['payouts']),
                    'payouts' => $next['payouts']->map(fn (AgentPayout $payout) => self::payout($payout))->all(),
                ],
                'why_not' => self::whyNot($next === null ? AgentReason::PAYDAY_UNSET : $next['why_not']),
                'unset' => ['payday' => $next === null, 'tax' => AgentSettings::taxPercent() === null || AgentSettings::socialPercent() === null],
                ...$this->contracts(),
                'debts' => self::debts($next['to'] ?? AgentPayPeriod::today()),
                'openings_given_back' => self::openingsGivenBack(),
                'open_disputes' => AgentDispute::query()->whereNull('answered_at')->count(),
                'lists' => $lists->getCollection()->map(fn (AgentPayoutList $list) => self::row($list))->all(),
                'next_cursor' => $lists->nextCursor()?->encode(),
            ];
        });
    }

    /**
     * @return array<string, mixed>
     *
     * @see AdminAgentShapes::PAY_LIST
     *
     * @throws AgentRefusal not_found
     */
    public function list(AgentPayoutList|int $list, User $viewer): array
    {
        return Agents::rows(function () use ($list, $viewer) {
            $list = AgentPayoutList::query()->with(['maker:id,name', 'decider:id,name', 'payouts.agent:id,user_id', 'payouts.agent.user:id,name', 'payouts.contract.author:id,name', 'payouts.contract.startChanger:id,name', 'payouts.payer:id,name'])
                ->find(is_int($list) ? $list : $list->id) ?? throw AgentRefusal::notFound();
            $ids = $list->payouts->modelKeys();
            $entries = AgentEntry::query()->with(AgentEntryPresenter::WITH)->whereIn('payout_id', $ids)->where('kind', '!=', AgentEntryKind::SHARE->value)->orderBy('earned_on')->orderBy('id')->get();
            $of = $entries->pluck('payout_id', 'id');
            $entries = collect(AgentEntryPresenter::entries($entries))->groupBy(fn (array $entry) => $of[$entry['id']])->map->all();
            $shares = self::shares($ids);
            $moved = self::movedIn($list);

            return self::row($list) + [
                'approve_why_not' => self::whyNot(AgentPayouts::whyNotApproved($list, $viewer)),
                'payouts' => $list->payouts->sortBy([fn (AgentPayout $a, AgentPayout $b) => Money::of($b->gross)->compareTo($a->gross) ?: $a->id <=> $b->id])->values()->map(fn (AgentPayout $payout) => self::payout($payout) + [
                    'entries' => $entries[$payout->id] ?? [],
                    'shares' => $shares[$payout->id] ?? [],
                    'moved_in' => $moved[$payout->agent_id] ?? [],
                ])->all(),
            ];
        });
    }

    /** @return array<string, mixed> AdminAgentShapes::PAY_LIST_ROW */
    private static function row(AgentPayoutList $list): array
    {
        $paid = $list->payouts->whereNotNull('paid_at');

        return [
            'id' => $list->id,
            'period_from' => $list->period_from,
            'period_to' => $list->period_to,
            'pays_on' => AgentPayPeriod::of($list->period_from)?->paysOn,
            'state' => $list->state->value,
            'state_label' => $list->state->label(),
            'totals' => self::totals($list->payouts),
            'paid' => ['payouts' => $paid->count(), 'of' => $list->payouts->count(), 'net' => Money::sum(...$paid->pluck('net'))->toString()],
            'created_by' => self::person($list->maker),
            'created_at' => $list->created_at->toIso8601String(),
            'decided_by' => self::person($list->decider),
            'decided_at' => $list->decided_at?->toIso8601String(),
            'reject_reason' => $list->reject_reason,
        ];
    }

    /** @return array<string, mixed> AdminAgentShapes::PAYOUT */
    private static function payout(AgentPayout $payout): array
    {
        return [
            'id' => $payout->id,
            'agent' => ['id' => $payout->agent_id, 'name' => (string) $payout->agent->user->name],
            'contract' => self::contract($payout->contract),
            ...$payout->only(['openings', ...self::SUMS, 'tax_percent', 'tax', 'net', 'social_percent', 'social']),
            'paid' => $payout->paid_at === null ? null : [
                'at' => $payout->paid_at->toIso8601String(), 'by' => self::person($payout->payer), 'way' => $payout->way?->value, 'way_label' => $payout->way?->label(), 'ref' => $payout->ref,
            ],
        ];
    }

    /** @return array<string, mixed> AdminAgentShapes::PAID_BY */
    private static function contract(AgentContract $contract): array
    {
        $typedAt = $contract->start_changed_at ?? $contract->created_at;

        return [
            'id' => $contract->id, 'kind' => $contract->kind->value, 'number' => $contract->number, 'starts_on' => $contract->starts_on,
            'typed_at' => $typedAt?->toIso8601String(), 'typed_by' => self::person($contract->start_changed_by !== null ? $contract->startChanger : $contract->author),
            'typed_late' => $typedAt !== null && $typedAt->copy()->setTimezone(PlatformStats::TIMEZONE)->toDateString() > $contract->starts_on,
        ];
    }

    /**
     * Places that came to its agents from others in its days, the first first.
     *
     * @return array<int, list<array<string, mixed>>> agent => AdminAgentShapes::MOVED_IN
     */
    private static function movedIn(AgentPayoutList $list): array
    {
        $day = fn (string $day) => CarbonImmutable::parse($day, PlatformStats::TIMEZONE);
        $moves = AgentPlaceEvent::query()->with('place:id,uuid,name')->where('kind', AgentPlaceEventKind::MOVED)
            ->where('created_at', '>=', $day($list->period_from)->utc())->where('created_at', '<', $day($list->period_to)->addDay()->utc())->orderBy('id')->get();
        $from = Agent::query()->with('user:id,name')->whereKey($moves->pluck('data.from_agent_id')->unique())->get(['id', 'user_id'])->keyBy('id');
        $by = User::query()->whereKey($moves->pluck('user_id')->filter()->unique())->get(['id', 'name'])->keyBy('id');

        return $moves->groupBy(fn (AgentPlaceEvent $move) => (int) ($move->data['to_agent_id'] ?? 0))->map(fn ($of) => array_values($of->map(fn (AgentPlaceEvent $move) => [
            'place' => $move->place->only(['uuid', 'name']),
            'from' => ($agent = $from->get($move->data['from_agent_id'] ?? 0)) !== null ? ['id' => $agent->id, 'name' => (string) $agent->user->name] : null,
            'at' => $move->created_at->toIso8601String(),
            'by' => self::person($by->get($move->user_id)),
        ])->all()))->all();
    }

    /**
     * @param  Collection<int, AgentPayout>  $payouts
     * @return array<string, mixed> AdminAgentShapes::TOTALS
     */
    private static function totals(Collection $payouts): array
    {
        $sum = fn (string $column): Money => Money::sum(...$payouts->pluck($column));
        $known = !$payouts->contains('net', null);

        return [
            'agents' => $payouts->unique('agent_id')->count(),
            'openings' => (int) $payouts->sum('openings'),
            ...array_map(fn (string $column) => $sum($column)->toString(), array_combine(self::SUMS, self::SUMS)),
            'tax' => $known ? $sum('tax')->toString() : null,
            'net' => $known ? $sum('net')->toString() : null,
            'social' => $known ? $sum('social')->toString() : null,
            'cost' => $known ? $sum('gross')->plus($sum('social'))->toString() : null,
        ];
    }

    /**
     * By place, the greatest first. An order counts while something of its share is left in the payout.
     *
     * @param  list<int>  $payoutIds
     * @return array<int, list<array<string, mixed>>> payout => AdminAgentShapes::SHARE
     */
    private static function shares(array $payoutIds): array
    {
        $shares = AgentEntry::query()->toBase()->where('kind', AgentEntryKind::SHARE->value)->whereIn('payout_id', $payoutIds)->groupBy('payout_id', 'place_id', 'order_id')->selectRaw('payout_id, place_id, order_id, sum(amount) AS amount');
        $rows = DB::query()->fromSub($shares, 'shares')->leftJoin('orders AS o', 'o.id', '=', 'shares.order_id')->groupBy('payout_id', 'place_id')->orderByRaw('sum(shares.amount) DESC, place_id')
            ->selectRaw('payout_id, place_id, count(*) FILTER (WHERE shares.amount > 0) AS orders, count(DISTINCT o.user_id) FILTER (WHERE shares.amount > 0) AS customers, sum(shares.amount) AS amount')->get();
        $places = AgentPlace::query()->with('application:id,store_id')->whereKey($rows->pluck('place_id')->unique())->get(['id', 'uuid', 'name', 'application_id'])->keyBy('id');
        $stores = Store::query()->whereKey($places->pluck('application.store_id')->filter())->get(['id', 'debt_balance', 'subscription_debt', 'credit_limit'])->keyBy('id');

        return $rows->groupBy('payout_id')->map(fn ($of) => array_values($of->map(function (object $row) use ($places, $stores) {
            $place = $places->get($row->place_id);
            $store = $stores->get($place?->application?->store_id);
            $debt = $store?->commissionDebt();

            return [
                'place' => $place?->only(['uuid', 'name']), 'orders' => (int) $row->orders, 'customers' => (int) $row->customers, 'amount' => Money::of((string) $row->amount)->toString(),
                'debt' => $debt?->isPositive() === true ? $debt->toString() : '0.00', 'debt_over_limit' => $store?->exceedsCreditLimit() ?? false,
            ];
        })->all()))->all();
    }

    /**
     * Agents who work and are not paid for today, or will soon not be.
     *
     * @return array{no_contract: list<array{id: int, name: string, ended_on: string|null, starts_on: string|null}>, ending_soon: list<array{id: int, name: string, ends_on: string}>}
     */
    private function contracts(): array
    {
        $today = AgentPayPeriod::today();
        $soon = CarbonImmutable::parse($today)->addDays(self::ENDS_SOON_DAYS)->toDateString();
        $agents = Agent::query()->with('user:id,name')->whereNotNull('joined_at')->whereNull('blocked_at')->orderBy('id')->get(['id', 'user_id']);
        $contracts = AgentContract::query()->whereIn('agent_id', $agents->modelKeys())->get()->groupBy('agent_id');
        $none = $ending = [];
        foreach ($agents as $agent) {
            $theirs = $contracts->get($agent->id) ?? new Collection();
            $covered = fn (string $day): ?AgentContract => $theirs->first(fn (AgentContract $contract) => $contract->covers($day));
            $who = ['id' => $agent->id, 'name' => (string) $agent->user->name];
            $endsOn = $covered($today)?->ends_on;
            if ($covered($today) === null) {
                $none[] = $who + ['ended_on' => $theirs->filter(fn (AgentContract $contract) => $contract->state($today) === AgentContractState::ENDED)->max('ends_on'), 'starts_on' => $theirs->filter(fn (AgentContract $contract) => $contract->state($today) === AgentContractState::AHEAD)->min('starts_on')];
            } elseif ($endsOn !== null && $endsOn <= $soon && $covered(CarbonImmutable::parse($endsOn)->addDay()->toDateString()) === null) {
                $ending[] = $who + ['ends_on' => $endsOn];
            }
        }
        usort($ending, fn (array $a, array $b) => $a['ends_on'] <=> $b['ends_on']);

        return ['no_contract' => $none, 'ending_soon' => $ending];
    }

    /**
     * Who is not in the list because the lines in no list yet come to less than nothing under a contract. Of one that is over, less what the
     * office has taken since by corrections, which are written under the contract of their day.
     *
     * @return list<array{agent: array{id: int, name: string}, contract: array{id: int, number: string}, sum: string, old: bool}> the greatest first
     */
    private static function debts(string $to): array
    {
        $rows = AgentEntry::query()->toBase()->whereNull('payout_id')->where('earned_on', '<=', $to)->groupBy('agent_id', 'contract_id')->havingRaw('sum(amount) < 0')
            ->selectRaw('agent_id, contract_id, -sum(amount) AS sum, min(created_at) FILTER (WHERE amount < 0) AS since')->get();
        $contracts = AgentContract::query()->with(['agent:id,user_id', 'agent.user:id,name'])->whereKey($rows->pluck('contract_id'))->get()->keyBy('id');
        $debts = [];
        foreach ($rows as $row) {
            $contract = $contracts->get($row->contract_id) ?? throw new \LogicException("No contract {$row->contract_id}");
            $old = !$contract->covers(AgentPayPeriod::today());
            $taken = $old ? AgentEntry::query()->where('agent_id', $row->agent_id)->where('contract_id', '!=', $contract->id)->where('kind', AgentEntryKind::CORRECTION)->where('amount', '<', 0)->where('created_at', '>=', $row->since)->sum('amount') : '0';
            $sum = Money::of((string) $row->sum)->plus((string) $taken);
            if ($sum->isPositive()) {
                $debts[] = ['agent' => ['id' => $contract->agent_id, 'name' => (string) $contract->agent->user->name], 'contract' => ['id' => $contract->id, 'number' => $contract->number], 'sum' => $sum->toString(), 'old' => $old];
            }
        }
        usort($debts, fn (array $a, array $b) => Money::of($b['sum'])->compareTo($a['sum']) ?: $a['contract']['id'] <=> $b['contract']['id']);

        return $debts;
    }

    /**
     * Openings paid in the last months whose counted orders were given back since: nothing is taken by itself, a person decides.
     *
     * @return list<array{agent: array{id: int, name: string}, place: array{uuid: string, name: string}, list_id: int, counted: int, counted_now: int}>
     */
    private static function openingsGivenBack(): array
    {
        $entries = AgentEntry::query()->with(['place:id,uuid,name', 'agent:id,user_id', 'agent.user:id,name', 'payout:id,list_id', 'payout.list:id,created_at'])->where('kind', AgentEntryKind::OPENING)->where('amount', '>', 0)
            ->whereIn('payout_id', AgentPayout::query()->where('paid_at', '>=', now()->subDays(self::LOOKS_BACK_DAYS))->select('id'))->orderBy('id')->get();
        $now = AgentEntryPresenter::countedNow($entries);
        $taken = AgentEntry::query()->where('kind', AgentEntryKind::CORRECTION)->where('amount', '<', 0)->whereIn('place_id', $entries->pluck('place_id'))->get(['agent_id', 'place_id', 'created_at']);

        return array_values($entries->filter(fn (AgentEntry $entry) => isset($now[$entry->id]) && $entry->place !== null && $now[$entry->id] < $entry->facts['marks']['counted']
            && !$taken->contains(fn (AgentEntry $minus) => $minus->agent_id === $entry->agent_id && $minus->place_id === $entry->place_id && $minus->created_at >= $entry->payout?->list->created_at))
            ->map(fn (AgentEntry $entry) => [
                'agent' => ['id' => $entry->agent_id, 'name' => (string) $entry->agent->user->name], 'place' => ['uuid' => (string) $entry->place?->uuid, 'name' => (string) $entry->place?->name],
                'list_id' => (int) $entry->payout?->list_id, 'counted' => (int) $entry->facts['marks']['counted'], 'counted_now' => $now[$entry->id],
            ])->all());
    }

    /** @return array{reason: string, text: string}|null */
    private static function whyNot(?AgentReason $reason): ?array
    {
        return $reason === null ? null : ['reason' => $reason->value, 'text' => $reason->text()];
    }

    /** @return array{id: int, name: string}|null */
    private static function person(?User $user): ?array
    {
        return $user === null ? null : ['id' => (int) $user->id, 'name' => (string) $user->name];
    }
}
