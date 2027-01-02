<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Pay\Models\AgentContract;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Services\Admin\Today\PlatformStats;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Works out what every agent should have earned (docs/AGENTS.md) and writes what is missing of it, or an opposite line of what is
 * too much: nothing hooks into the path of an order. Each part is a transaction of its own under lock(), so it may be stopped
 * anywhere and run again at any time.
 */
final class AgentPayRun
{
    /** Places of one transaction */
    private const CHUNK = 10;

    private const RECENT_DAYS = 3;

    /**
     * Every order of every place the agents have opened: at night, and before a list is made, so that it lacks nothing. Called inside
     * no transaction: it makes its own, and the caller takes lock() in its own after it.
     *
     * @return int how many entries were written
     */
    public function all(): int
    {
        return $this->run(null);
    }

    /**
     * The orders whose money moved in the last days.
     *
     * @return int how many entries were written
     */
    public function recent(): int
    {
        return $this->run(now()->subDays(self::RECENT_DAYS));
    }

    /**
     * Whoever writes an entry, or takes entries into a list or out of one, holds this until the end of the transaction they are in:
     * before any row, and before an agent's own (Agent::LOCK).
     */
    public static function lock(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('The lock of the agents\' pay is held by a transaction.');
        }
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['agent_pay']);
    }

    private function run(?CarbonInterface $since): int
    {
        if (!Agents::enabled()) {
            return 0;
        }

        return Agents::rows(function () use ($since) {
            $written = 0;
            $people = OpeningPeople::load();
            $failed = null;
            foreach (OpenedPlace::query()->orderBy('id')->pluck('id')->chunk(self::CHUNK) as $ids) {
                try {
                    $written += self::part(function () use ($ids, $since, $people) {
                        // Everything is read under the lock: whose a place is, the contracts and the terms change only under it
                        [$places, $contracts, $terms] = [OpenedPlace::load(OpenedPlace::query()->whereKey($ids)), self::contracts(), AgentPayTerms::load()];

                        return $this->shares($places, $contracts, $terms, $since) + self::write($this->openings($places, $contracts, $terms, $people, $since));
                    });
                } catch (\Throwable $e) {
                    // The other places are not held up, and no list is made of what is not whole
                    $failed ??= $e;
                }
            }
            if ($failed !== null) {
                throw $failed;
            }
            // After everything else of the month; by the long run alone, which misses nothing of it
            return $since !== null ? $written : $written + self::part(fn () => self::write(self::floors(self::contracts(), AgentPayTerms::load())));
        });
    }

    /**
     * A transaction of the run. Without JIT: compiling its queries takes PostgreSQL several times as long as running them.
     *
     * @param  \Closure(): int  $work
     */
    private static function part(\Closure $work): int
    {
        return DB::transaction(function () use ($work) {
            self::lock();
            DB::statement('SET LOCAL jit = off');

            return $work();
        });
    }

    /**
     * A part of what RIZQIM kept of each order, to whoever held the place when it was delivered. Agent and per cent are those of an order's
     * first line for good: a refund months later is taken back from who got it.
     *
     * @param  Collection<int, OpenedPlace>  $places
     * @param  Collection<int, Collection<int, AgentContract>>  $contracts
     * @return int how many were written
     */
    private function shares(Collection $places, Collection $contracts, AgentPayTerms $terms, ?CarbonInterface $since): int
    {
        $byStore = $places->keyBy(fn (OpenedPlace $place) => $place->storeId);
        $written = 0;
        foreach (KeptCommission::unsettled($places->map(fn (OpenedPlace $place) => $place->storeId)->all(), $since) as $orders) {
            $written += self::write($this->sharesOf($orders, $byStore, $contracts, $terms));
        }

        return $written;
    }

    /**
     * @param  Collection<int, \stdClass>  $orders  of KeptCommission
     * @param  Collection<int, OpenedPlace>  $byStore
     * @param  Collection<int, Collection<int, AgentContract>>  $contracts
     * @return list<array<string, mixed>>
     */
    private function sharesOf(Collection $orders, Collection $byStore, Collection $contracts, AgentPayTerms $terms): array
    {
        $today = AgentPayPeriod::today();
        $entries = [];
        foreach ($orders as $order) {
            /** @var OpenedPlace $place */
            $place = $byStore[(int) $order->store_id];
            $delivered = PlatformStats::fromColumn($order->delivered_at);
            $day = OpenedPlace::dayOf($delivered);
            [$agentId, $percent] = [(int) $order->agent_id, $order->percent];
            if ($order->written === null) {
                $agentId = $place->holderAt($delivered);
                $term = $terms->of(AgentEntryKind::SHARE, $day);
                if ($delivered->isBefore($place->at) || $term === null || AgentContracts::covering($contracts->get($agentId), $day) === null) {
                    continue;
                }
                [$first, $months, $later] = $term;
                $percent = $delivered->isBefore($place->at->setTimezone(PlatformStats::TIMEZONE)->addMonthsNoOverflow((int) $months)) ? $first : $later;
            }
            $change = Money::of($order->kept)->percent((string) $percent, 0)->minus($order->written);
            if ($change->isZero()) {
                continue;
            }
            // By the day of the refund, whenever this finds it: what was paid for its month stays paid
            $on = match (true) {
                !$change->isNegative() => $day,
                $order->given_back_at !== null => max($day, OpenedPlace::dayOf(PlatformStats::fromColumn($order->given_back_at))),
                default => $today,
            };
            $entries[] = self::entry(AgentEntryKind::SHARE, "share:{$order->id}", (int) $order->lines, $agentId, AgentContracts::coveringOrLast($contracts->get($agentId), $on)->id ?? (int) $order->contract_id, $change, $on, $day, [
                'place_id' => $place->place->id, 'order_id' => (int) $order->id, 'percent' => $percent, 'facts' => ['kept' => Money::of($order->kept)->toString()],
            ]);
        }

        return $entries;
    }

    /**
     * The pay for opening a place, to whoever opened it, once it has its people. Worked out anew until it is in a list: an order that was
     * given back may undo it, dated as the line it undoes, so that one list has both.
     *
     * @param  Collection<int, OpenedPlace>  $places
     * @param  Collection<int, Collection<int, AgentContract>>  $contracts
     * @return list<array<string, mixed>>
     */
    private function openings(Collection $places, Collection $contracts, AgentPayTerms $terms, OpeningPeople $people, ?CarbonInterface $since): array
    {
        $written = AgentEntry::query()->where('kind', AgentEntryKind::OPENING)->whereIn('place_id', $places->keys())->orderBy('id')->get()->groupBy('place_id');
        $entries = [];
        foreach ($places as $id => $place) {
            $lines = $written->get($id) ?? collect();
            $term = $terms->of(AgentEntryKind::OPENING, $place->day);
            if (!$place->brought() || $term === null || self::listed($lines)) {
                continue;
            }
            [$sum, $need, $days] = [$term[0], (int) $term[1], (int) $term[2]];
            // Its days were over before what the short run looks at
            if ($since !== null && $place->at->addDays($days)->isBefore($since)) {
                continue;
            }
            $found = $people->count($place, $need, $days);
            AgentPlace::query()->whereKey($id)->toBase()->update(['pay_counted' => $found['counted'], 'pay_counted_at' => now()]);

            $own = $contracts->get($place->openerId);
            $day = $found['reached'] !== null ? OpenedPlace::dayOf($found['reached']) : null;
            $earned = $day !== null && AgentContracts::covering($own, $place->day) !== null && AgentContracts::covering($own, $day) !== null;
            $change = Money::of($earned ? $sum : '0')->minus(Money::sum(...$lines->pluck('amount')));
            if ($change->isZero()) {
                continue;
            }
            $last = $change->isNegative() ? $lines->last(fn (AgentEntry $line) => Money::of($line->amount)->isPositive()) : null;
            [$on, $contract] = $last !== null ? [$last->earned_on, $last->contract_id] : [(string) $day, AgentContracts::covering($own, (string) $day)?->id];
            if ($contract === null) {
                continue;
            }
            $entries[] = self::entry(AgentEntryKind::OPENING, "opening:{$id}", $lines->count(), $place->openerId, $contract, $change, $on, $on, [
                'place_id' => $id, 'facts' => ['orders' => $found['orders'], 'customers' => $found['customers']] + ($change->isPositive() ? ['marks' => $people->marks($place, $found)] : []),
            ]);
        }

        return $entries;
    }

    /**
     * The agent's contracts have been changed: the floors written for them and in no list yet are worked out anew, so that none stands for
     * days without a contract. Under lock(), inside Agents::rows().
     */
    public static function floorsAnew(int $agentId): void
    {
        self::write(self::floors(self::contracts(), AgentPayTerms::load(), $agentId));
    }

    /**
     * What each month that is over lacked up to its floor. Worked out anew until it is in a list, and written under the contract of the month:
     * once that is another, or none, the old line is undone under its own. Of a blocked agent the months that were over by then.
     *
     * @param  Collection<int, Collection<int, AgentContract>>  $contracts
     * @param  int|null  $writtenOf  of this agent alone, and only the months that have one
     * @return list<array<string, mixed>>
     */
    private static function floors(Collection $contracts, AgentPayTerms $terms, ?int $writtenOf = null): array
    {
        $written = AgentEntry::query()->where('kind', AgentEntryKind::FLOOR)->when($writtenOf !== null, fn ($query) => $query->where('agent_id', $writtenOf))->orderBy('id')->get()->groupBy(['agent_id', 'counts_to']);
        if ($writtenOf !== null && $written->isEmpty()) {
            return [];
        }
        $opened = OpenedPlace::load()->groupBy(fn (OpenedPlace $place) => $place->openerId);
        $entries = [];
        foreach (Agent::query()->whereKey($writtenOf ?? $contracts->keys())->orderBy('id')->get(['id', 'blocked_at']) as $agent) {
            $floor = new AgentFloor($terms, $contracts->get($agent->id) ?? collect(), $opened->get($agent->id) ?? collect());
            $theirs = $written->get($agent->id) ?? collect();
            $until = $agent->blocked_at !== null ? substr(OpenedPlace::dayOf($agent->blocked_at), 0, 7) : null;
            $over = $writtenOf === null ? array_filter($floor->over(), fn (string $month) => $until === null || substr($month, 0, 7) < $until) : [];
            foreach ($theirs->keys()->merge($over)->unique()->sort() as $month) {
                $lines = $theirs->get($month) ?? collect();
                if (self::listed($lines)) {
                    continue;
                }
                $of = $floor->of($month);
                $lacks = $of !== null && $of['have'] >= $of['need'] ? Money::max(Money::zero(), $of['sum']->minus(AgentFloor::income($agent->id, $month))) : Money::zero();
                $contract = $floor->contract($month)?->id;
                $count = $lines->count();
                foreach ($lines->pluck('contract_id')->push($contract)->filter()->unique() as $id) {
                    $change = ($id === $contract ? $lacks : Money::zero())->minus(Money::sum(...$lines->where('contract_id', $id)->pluck('amount')));
                    if ($change->isZero()) {
                        continue;
                    }
                    $entries[] = self::entry(AgentEntryKind::FLOOR, "floor:{$agent->id}:" . substr($month, 0, 7), $count++, $agent->id, $id, $change, CarbonImmutable::parse($month)->endOfMonth()->toDateString(), $month, [
                        'facts' => $of !== null ? ['opened' => $of['have'], 'without_orders' => $of['without_orders']] : [],
                    ]);
                }
            }
        }

        return $entries;
    }

    /**
     * Whether a list has it: then only a person changes it, by a correction. (A line and its opposite in one list are nothing.)
     *
     * @param  Collection<int, AgentEntry>  $lines
     */
    private static function listed(Collection $lines): bool
    {
        return Money::sum(...$lines->whereNotNull('payout_id')->pluck('amount'))->isPositive();
    }

    /**
     * @param  int  $lines  there already with this `op_id`
     * @param  string  $month  any day of the month it belongs to
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private static function entry(AgentEntryKind $kind, string $opId, int $lines, int $agentId, int $contractId, Money $amount, string $on, string $month, array $with): array
    {
        return [
            'op_id' => $opId . ':' . ($lines + 1), 'agent_id' => $agentId, 'contract_id' => $contractId,
            'place_id' => null, 'order_id' => null, 'kind' => $kind->value, 'amount' => $amount->toString(), 'earned_on' => $on, 'counts_to' => substr($month, 0, 8) . '01', 'percent' => null, ...$with,
            'facts' => json_encode($with['facts'], JSON_THROW_ON_ERROR), 'created_at' => now(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     */
    private static function write(array $entries): int
    {
        foreach (array_chunk($entries, 500) as $chunk) {
            AgentEntry::query()->insert($chunk);
        }

        return count($entries);
    }

    /**
     * @return Collection<int, Collection<int, AgentContract>> by agent
     */
    private static function contracts(): Collection
    {
        return AgentContract::query()->orderBy('id')->get()->toBase()->groupBy('agent_id');
    }
}
