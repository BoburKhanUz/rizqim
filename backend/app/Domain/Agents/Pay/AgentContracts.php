<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Enums\AgentPayoutState;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Http\AdminAgentShapes;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Pay\Models\AgentContract;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Domain\Agents\Pay\Models\AgentPayout;
use App\Models\User;
use App\Services\Admin\AdminAudit;
use App\Services\Admin\Today\PlatformStats;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * An agent's contracts: which of them a day is paid under, and the office typing them from the signed paper. Two of one agent never share
 * a day, and nothing that was earned on a day of one is left outside it. Locks: AgentPayRun::lock(), then the agent: no run reads
 * them half changed.
 */
final class AgentContracts
{
    /**
     * The one that covers a day. Null: nothing is earned on it.
     *
     * @param  string  $day  "2027-01-25", of Tashkent
     */
    public static function at(int $agentId, string $day): ?AgentContract
    {
        return self::covering(AgentContract::query()->where('agent_id', $agentId)->get(), $day);
    }

    /**
     * For what is written of an agent whose contract may be over (a correction, something taken back): the one of the day, else the last
     * that was ever in force. Null: no contract was ever typed.
     */
    public static function atOrLast(int $agentId, string $day): ?AgentContract
    {
        return self::coveringOrLast(AgentContract::query()->where('agent_id', $agentId)->get(), $day);
    }

    /**
     * at() among those of one agent that are read already.
     *
     * @param  Collection<int, AgentContract>|null  $contracts
     */
    public static function covering(?Collection $contracts, string $day): ?AgentContract
    {
        return $contracts?->first(fn (AgentContract $contract) => $contract->covers($day));
    }

    /**
     * @param  Collection<int, AgentContract>|null  $contracts
     */
    public static function coveringOrLast(?Collection $contracts, string $day): ?AgentContract
    {
        return self::covering($contracts, $day)
            ?? $contracts?->filter(fn (AgentContract $contract) => $contract->ends_on === null || $contract->ends_on >= $contract->starts_on)->sortByDesc('starts_on')->first();
    }

    /**
     * All of them, the newest first.
     *
     * @return list<array<string, mixed>>
     *
     * @see AdminAgentShapes::CONTRACT
     */
    public static function rows(int $agentId): array
    {
        $today = AgentPayPeriod::today();
        $paid = self::paid()->whereIn('contract_id', AgentContract::query()->select('id')->where('agent_id', $agentId))->distinct()->pluck('contract_id')->flip();
        $earned = AgentEntry::query()->where('agent_id', $agentId)->groupBy('contract_id')->selectRaw('contract_id, min(earned_on) AS earned_from')->pluck('earned_from', 'contract_id');

        return AgentContract::query()->with('author:id,name')->where('agent_id', $agentId)->orderByDesc('starts_on')->orderByDesc('id')->get()->map(fn (AgentContract $contract) => [
            'id' => $contract->id,
            'kind' => $contract->kind->value,
            'kind_label' => $contract->kind->label(),
            'number' => $contract->number,
            'starts_on' => $contract->starts_on,
            'ends_on' => $contract->ends_on,
            'state' => $contract->state($today)->value,
            'state_label' => $contract->state($today)->label(),
            'locked' => $paid->has($contract->id),
            'earned_from' => $earned[$contract->id] ?? null,
            'created_by' => $contract->author !== null ? ['id' => $contract->created_by, 'name' => (string) $contract->author->name] : null,
            'created_at' => $contract->created_at?->toIso8601String(),
        ])->values()->all();
    }

    /**
     * @param  array{kind: string, number: string, starts_on: string, ends_on?: string|null, cancel?: bool|null}  $typed
     * @return list<array<string, mixed>> rows()
     *
     * @throws AgentRefusal contract_overlap, blocked
     */
    public static function add(int $agentId, array $typed, User $by): array
    {
        return self::write($agentId, function (Agent $agent) use ($typed, $by) {
            $contract = new AgentContract(['agent_id' => $agent->id, 'created_by' => $by->id, ...self::columns($typed)]);
            self::daysFree($agent, $contract);
            $contract->save();
            AdminAudit::for()->subject($agent->user)->changes([], self::said($contract))->meta(['contract_id' => $contract->id]);
        });
    }

    /**
     * @param  array{kind: string, number: string, starts_on: string, ends_on?: string|null, cancel?: bool|null}  $typed
     * @return list<array<string, mixed>> rows()
     *
     * @throws AgentRefusal contract_overlap, contract_earned, blocked
     */
    public static function change(int $agentId, int $id, array $typed, User $by): array
    {
        return self::write($agentId, function (Agent $agent) use ($id, $typed, $by) {
            $contract = AgentContract::query()->where('agent_id', $agent->id)->whereKey($id)->first() ?? throw AgentRefusal::notFound();
            $was = clone $contract;
            $contract->fill(self::columns($typed));
            self::daysFree($agent, $contract);
            if ($contract->isDirty(['kind', 'number']) && self::paid()->where('contract_id', $id)->exists()) {
                throw new AgentRefusal(AgentReason::CONTRACT_EARNED);
            }
            $left = fn (string $day) => $was->covers($day) && !$contract->covers($day);
            $earned = AgentEntry::query()->where('contract_id', $id)->where('kind', '!=', AgentEntryKind::FLOOR)->distinct()->pluck('earned_on');
            // A floor was given for all the days of its month; one in no list is worked out anew below
            $floors = AgentEntry::query()->where('contract_id', $id)->where('kind', AgentEntryKind::FLOOR)->whereNotNull('payout_id')->groupBy('counts_to')->havingRaw('sum(amount) > 0')->pluck('counts_to');
            if ($earned->contains($left) || $floors->flatMap(self::daysOf(...))->contains($left)) {
                throw new AgentRefusal(AgentReason::CONTRACT_EARNED);
            }
            if ($contract->isDirty('starts_on')) {
                $contract->fill(['start_changed_by' => $by->id, 'start_changed_at' => now()]);
            }
            $contract->save();
            AdminAudit::for()->subject($agent->user)->changes(self::said($was), self::said($contract))->meta(['contract_id' => $id]);
        });
    }

    /**
     * The agent is blocked: today is the last day of what runs, and what was to come does not. Called under the agent's lock and the run's.
     */
    public static function close(Agent $agent): void
    {
        $today = AgentPayPeriod::today();
        $open = AgentContract::query()->where('agent_id', $agent->id)->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>', $today))->get();
        foreach ($open as $contract) {
            $contract->update(['ends_on' => $contract->starts_on > $today ? self::dayBefore($contract->starts_on) : $today]);
        }
    }

    /**
     * @param  \Closure(Agent): void  $work
     * @return list<array<string, mixed>>
     */
    private static function write(int $agentId, \Closure $work): array
    {
        return Agents::rows(function () use ($agentId, $work) {
            DB::transaction(function () use ($agentId, $work) {
                AgentPayRun::lock();
                $work(Agent::query()->whereKey($agentId)->lock(Agent::LOCK)->first() ?? throw AgentRefusal::notFound());
                AgentPayRun::floorsAnew($agentId);
            });

            return self::rows($agentId);
        });
    }

    /** Payouts that stand: those of a rejected list paid nothing. */
    private static function paid(): \Illuminate\Database\Eloquent\Builder
    {
        return AgentPayout::query()->whereHas('list', fn ($list) => $list->where('state', '!=', AgentPayoutState::REJECTED));
    }

    /**
     * @throws AgentRefusal
     */
    private static function daysFree(Agent $agent, AgentContract $contract): void
    {
        [$from, $to] = [$contract->starts_on, $contract->ends_on];
        if ($to !== null && $to < $from) {
            return;
        }
        $last = $agent->blocked_at !== null ? CarbonImmutable::instance($agent->blocked_at)->setTimezone(PlatformStats::TIMEZONE)->toDateString() : null;
        if ($last !== null && ($to === null || $to > $last)) {
            throw new AgentRefusal(AgentReason::BLOCKED);
        }
        $overlaps = AgentContract::query()->where('agent_id', $agent->id)->when($contract->exists, fn ($query) => $query->whereKeyNot($contract->id))
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhere(fn ($ends) => $ends->whereColumn('ends_on', '>=', 'starts_on')->where('ends_on', '>=', $from)))
            ->when($to !== null, fn ($query) => $query->where('starts_on', '<=', $to))->exists();
        if ($overlaps) {
            throw new AgentRefusal(AgentReason::CONTRACT_OVERLAP);
        }
    }

    /**
     * @param  array{kind: string, number: string, starts_on: string, ends_on?: string|null, cancel?: bool|null}  $typed
     * @return array{kind: string, number: string, starts_on: string, ends_on: string|null}
     */
    private static function columns(array $typed): array
    {
        return [
            'kind' => $typed['kind'], 'number' => trim($typed['number']), 'starts_on' => $typed['starts_on'],
            'ends_on' => ($typed['cancel'] ?? false) ? self::dayBefore($typed['starts_on']) : $typed['ends_on'] ?? null,
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private static function said(AgentContract $contract): array
    {
        return ['kind' => $contract->kind->value, 'number' => $contract->number, 'starts_on' => $contract->starts_on, 'ends_on' => $contract->ends_on];
    }

    /**
     * @param  string  $month  the 1st
     * @return list<string>
     */
    private static function daysOf(string $month): array
    {
        $first = CarbonImmutable::parse($month);

        return array_map(fn (int $day) => $first->addDays($day)->toDateString(), range(0, $first->daysInMonth - 1));
    }

    private static function dayBefore(string $day): string
    {
        return CarbonImmutable::parse($day)->subDay()->toDateString();
    }
}
