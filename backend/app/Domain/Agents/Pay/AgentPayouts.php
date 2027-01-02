<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Bot\AgentMessages;
use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Enums\AgentPayoutState;
use App\Domain\Agents\Enums\AgentPayWay;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Pay\Models\AgentContract;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Domain\Agents\Pay\Models\AgentPayout;
use App\Domain\Agents\Pay\Models\AgentPayoutList;
use App\Models\User;
use App\Services\Admin\AdminAudit;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Paying RIZQIM's field agents (docs/AGENTS.md): the one writer of the lists and payouts. One person makes the list of the last
 * period that is over, of every line no list has yet, older ones too; a superadmin who neither made it nor wrote a correction in it,
 * and who is not paid by it, approves it; then each agent is marked as paid. The money itself is sent by hand in the bank: nothing here moves any.
 *
 * Who is owed nothing, or less, is on no list: their lines wait for the next one. Locks: AgentPayRun::lock(), a list, its payouts.
 */
final class AgentPayouts
{
    /** What making a list may take, and the admin's proxy waits for (platform/admin/src/lib/server/proxy.ts): the run before it reads every order */
    public const TIME_LIMIT_SECONDS = 280;

    public function __construct(private readonly AgentMessages $messages) {}

    /**
     * The list that would be made now: of the last period that is over, and while that has its list, of the one that runs. Days a list
     * has covered are in no other, though the pay-days may have been changed since. Nothing is written: the payouts are not saved.
     * `listed`: the list of the last period. Null: the pay-days are not typed. Call inside Agents::rows().
     *
     * @return array{from: string, to: string, pays_on: string, listed: AgentPayoutList|null, payouts: Collection<int, AgentPayout>, why_not: AgentReason|null}|null
     */
    public function next(): ?array
    {
        $running = AgentPayPeriod::of(AgentPayPeriod::today());
        if ($running === null) {
            return null;
        }
        $last = AgentPayoutList::query()->where('state', '!=', AgentPayoutState::REJECTED->value)->orderByDesc('period_to')->first();
        $period = $running->previous();
        $listed = $last !== null && $last->period_to >= $period->to;
        $period = $listed ? $running : $period;
        $payouts = $this->free($period->to);

        return [
            'from' => $last !== null ? max($period->from, CarbonImmutable::parse($last->period_to)->addDay()->toDateString()) : $period->from,
            'to' => $period->to,
            'pays_on' => $period->paysOn,
            'listed' => $listed ? $last : null,
            'payouts' => $payouts,
            'why_not' => match (true) {
                $listed => AgentReason::PERIOD_OPEN,
                $payouts->isEmpty() => AgentReason::NOTHING_TO_PAY,
                $payouts->contains('net', null) => AgentReason::TAX_UNSET,
                default => null,
            },
        ];
    }

    /**
     * @throws AgentRefusal payday_unset, list_exists, list_being_made, nothing_to_pay, tax_unset
     */
    public function make(User $by): AgentPayoutList
    {
        // Before the work of the run, and once more when nobody else can make one
        Agents::rows(fn () => $this->unlisted());
        // So that a second press starts no second run; that there is one list is not owed to it, but to AgentPayRun::lock()
        $one = Cache::lock('agents:pay:list', self::TIME_LIMIT_SECONDS);
        if (!$one->get()) {
            throw new AgentRefusal(AgentReason::LIST_BEING_MADE);
        }
        try {
            // Not injected: it is made for the one list
            app(AgentPayRun::class)->all();

            return $this->written($by);
        } finally {
            $one->release();
        }
    }

    /** @throws AgentRefusal list_exists, nothing_to_pay, tax_unset */
    private function written(User $by): AgentPayoutList
    {
        return Agents::rows(fn () => DB::transaction(function () use ($by) {
            AgentPayRun::lock();
            $next = $this->unlisted();
            if ($next['why_not'] !== null) {
                throw new AgentRefusal($next['why_not']);
            }
            $list = AgentPayoutList::query()->create(['period_from' => $next['from'], 'period_to' => $next['to'], 'state' => AgentPayoutState::PENDING, 'created_by' => $by->id]);
            foreach ($next['payouts'] as $payout) {
                $payout->list_id = $list->id;
                $payout->save();
                AgentEntry::query()->whereNull('payout_id')->where('earned_on', '<=', $next['to'])->where('agent_id', $payout->agent_id)->where('contract_id', $payout->contract_id)->update(['payout_id' => $payout->id]);
                if (!Money::of((string) $payout->entries()->sum('amount'))->equals($payout->gross)) {
                    throw new \LogicException("The lines of payout {$payout->id} are not its sum: one was written without AgentPayRun::lock().");
                }
            }
            $this->audit($list, []);

            return $list;
        }));
    }

    /**
     * @throws AgentRefusal list_decided, four_eyes, own_correction, own_pay, superadmin_only
     */
    public function approve(int $listId, User $by): AgentPayoutList
    {
        return Agents::rows(fn () => DB::transaction(function () use ($listId, $by) {
            $list = self::locked($listId);
            if ($list->state === AgentPayoutState::APPROVED && $list->decided_by === (int) $by->id) {
                return self::again($list);
            }
            $whyNot = self::whyNotApproved($list, $by);
            if ($whyNot !== null) {
                throw new AgentRefusal($whyNot);
            }
            $list->update(['state' => AgentPayoutState::APPROVED, 'decided_by' => $by->id, 'decided_at' => now()]);
            $this->audit($list, ['state' => AgentPayoutState::PENDING->value]);

            return $list;
        }));
    }

    /** Why $by cannot approve it; null: they can. Corrections are the only money a person writes, so their author is no second person. */
    public static function whyNotApproved(AgentPayoutList $list, User $by): ?AgentReason
    {
        return match (true) {
            $list->state !== AgentPayoutState::PENDING => AgentReason::LIST_DECIDED,
            $list->created_by === (int) $by->id => AgentReason::FOUR_EYES,
            AgentEntry::query()->where('kind', AgentEntryKind::CORRECTION->value)->where('created_by', $by->id)->whereIn('payout_id', $list->payouts()->select('id'))->exists() => AgentReason::OWN_CORRECTION,
            self::paysThem($list, $by) => AgentReason::OWN_PAY,
            !$by->isPlatformSuperadmin() => AgentReason::SUPERADMIN_ONLY,
            default => null,
        };
    }

    /** Whether one of its agents is $by, by the phones and the Telegram of their accounts: an agent's account is never the member's own. */
    private static function paysThem(AgentPayoutList $list, User $by): bool
    {
        $them = SamePeople::of(collect([$by]));

        return Agent::query()->whereIn('id', $list->payouts()->select('agent_id'))->get(['id', 'phone', 'telegram_id'])->contains(fn (Agent $agent) => $them->has($agent->phone, $agent->telegram_id));
    }

    /**
     * Its lines are free for the next list. Whoever made it may take it back as well.
     *
     * @throws AgentRefusal list_decided
     */
    public function reject(int $listId, User $by, string $reason): AgentPayoutList
    {
        return Agents::rows(fn () => DB::transaction(function () use ($listId, $by, $reason) {
            AgentPayRun::lock();
            $list = self::locked($listId);
            if ($list->state === AgentPayoutState::REJECTED && $list->decided_by === (int) $by->id) {
                return self::again($list);
            }
            if ($list->state !== AgentPayoutState::PENDING) {
                throw new AgentRefusal(AgentReason::LIST_DECIDED);
            }
            $list->update(['state' => AgentPayoutState::REJECTED, 'decided_by' => $by->id, 'decided_at' => now(), 'reject_reason' => $reason]);
            AgentEntry::query()->whereIn('payout_id', $list->payouts()->select('id'))->update(['payout_id' => null]);
            $this->audit($list, ['state' => AgentPayoutState::PENDING->value]);

            return $list;
        }));
    }

    /**
     * The transfer was made in the bank. The same mark again from the same person is that mark; anything else after it is refused.
     *
     * @throws AgentRefusal not_found, list_not_approved, already_paid
     */
    public function pay(int $listId, int $payoutId, User $by, AgentPayWay $way, string $ref): AgentPayoutList
    {
        return Agents::rows(fn () => DB::transaction(function () use ($listId, $payoutId, $by, $way, $ref) {
            $list = self::locked($listId);
            $payout = $list->payouts()->whereKey($payoutId)->lockForUpdate()->first() ?? throw AgentRefusal::notFound();
            if ($list->state !== AgentPayoutState::APPROVED) {
                throw new AgentRefusal(AgentReason::LIST_NOT_APPROVED);
            }
            if ($payout->paid_at !== null) {
                return $payout->paid_by === (int) $by->id && $payout->way === $way && $payout->ref === $ref ? self::again($list) : throw new AgentRefusal(AgentReason::ALREADY_PAID);
            }
            $payout->update(['paid_at' => now(), 'paid_by' => $by->id, 'way' => $way, 'ref' => $ref]);
            AdminAudit::for()->subject($list)->changes(['paid' => false], ['paid' => true])
                ->meta(['payout_id' => $payout->id, 'agent_id' => $payout->agent_id, 'net' => $payout->net, 'way' => $way->value, 'ref' => $ref]);
            $this->messages->paid($payout->agent);

            return $list;
        }));
    }

    /**
     * next(), of a period that has no list.
     *
     * @return array{from: string, to: string, pays_on: string, listed: AgentPayoutList|null, payouts: Collection<int, AgentPayout>, why_not: AgentReason|null}
     */
    private function unlisted(): array
    {
        $next = $this->next() ?? throw new AgentRefusal(AgentReason::PAYDAY_UNSET);
        if ($next['listed'] !== null) {
            [$from, $to] = [CarbonImmutable::parse($next['listed']->period_from), CarbonImmutable::parse($next['listed']->period_to)];
            $days = ($from->equalTo($to) ? '' : "{$from->day}–") . $to->day . '-' . mb_strtolower($to->locale('uz_Latn')->translatedFormat('F'));
            // Said with its days: whoever pressed may be looking at the next period
            throw new AgentRefusal(AgentReason::LIST_EXISTS, ['list_id' => $next['listed']->id], str_replace('Bu davr', $days, AgentReason::LIST_EXISTS->text()));
        }

        return $next;
    }

    /**
     * What each agent is owed under each contract by the lines dated up to $to that are in no list, above zero, the greatest first.
     *
     * @param  int|null  $agentId  of one agent
     * @return Collection<int, AgentPayout> not saved; with agent.user and contract
     */
    public function free(string $to, ?int $agentId = null): Collection
    {
        $sums = AgentEntry::query()->toBase()->when($agentId !== null, fn ($query) => $query->where('agent_id', $agentId))->whereNull('payout_id')->where('earned_on', '<=', $to)->groupBy('agent_id', 'contract_id')->orderBy('contract_id')
            ->selectRaw('agent_id, contract_id, ' . AgentPayoutSums::SELECT)->get();
        $contracts = AgentContract::query()->with(['agent:id,user_id', 'agent.user:id,name'])->whereKey($sums->pluck('contract_id'))->get()->keyBy('id');

        return (new Collection($sums->map(function (object $row) use ($contracts) {
            $contract = $contracts->get($row->contract_id) ?? throw new \LogicException("No contract {$row->contract_id}");

            return (new AgentPayout(['agent_id' => $contract->agent_id, 'contract_id' => $contract->id, ...AgentPayoutSums::of($contract->kind, $row)]))
                ->setRelation('contract', $contract)->setRelation('agent', $contract->agent);
        })->all()))->filter(fn (AgentPayout $payout) => Money::of($payout->gross)->isPositive())->sortBy([fn (AgentPayout $a, AgentPayout $b) => Money::of($b->gross)->compareTo($a->gross)])->values();
    }

    private static function locked(int $listId): AgentPayoutList
    {
        return AgentPayoutList::query()->whereKey($listId)->lockForUpdate()->first() ?? throw AgentRefusal::notFound();
    }

    /** What was asked is done already, by the same person: answered the same, and written down once. */
    private static function again(AgentPayoutList $list): AgentPayoutList
    {
        AdminAudit::for()->skip();

        return $list;
    }

    /** @param  array{state?: string}  $before */
    private function audit(AgentPayoutList $list, array $before): void
    {
        $payouts = $list->payouts()->get();
        AdminAudit::for()->subject($list)->changes($before, ['state' => $list->state->value])->meta(['period_from' => $list->period_from, 'period_to' => $list->period_to,
            'agents' => $payouts->unique('agent_id')->count(), 'gross' => Money::sum(...$payouts->pluck('gross'))->toString(), 'net' => Money::sum(...$payouts->pluck('net'))->toString()]);
    }
}
