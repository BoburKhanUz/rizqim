<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\Enums\AgentContractState;
use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Pay\Models\AgentContract;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The least a month brings one agent (docs/AGENTS.md): in their first months, and only if they opened enough places in it. Of a month
 * the contract covers a part of, that part of both.
 */
final readonly class AgentFloor
{
    /**
     * @param  Collection<int, AgentContract>  $contracts  the agent's, all
     * @param  Collection<int, OpenedPlace>  $opened  those the agent opened, all
     */
    public function __construct(private AgentPayTerms $terms, private Collection $contracts, private Collection $opened) {}

    /**
     * What a month asks and gives; null: there is no floor in it, the terms are not typed, the first months are over or no day is covered.
     *
     * @param  string  $month  the 1st, "2027-02-01"
     * @return array{sum: Money, need: int, have: int, without_orders: int, month_no: int, months: int}|null
     */
    public function of(string $month): ?array
    {
        $no = $this->monthNo($month);
        $term = $this->terms->of(AgentEntryKind::FLOOR, $month);
        if ($no === null || $term === null) {
            return null;
        }
        [$sum, $months, $places] = array_map(intval(...), $term);
        $from = CarbonImmutable::parse($month);
        $days = $from->daysInMonth;
        $covered = count(array_filter(range(0, $days - 1), fn (int $day) => $this->covered($from->addDays($day)->toDateString())));
        if ($no > $months || $covered === 0) {
            return null;
        }
        $opened = $this->opened->filter(fn (OpenedPlace $place) => $place->brought() && substr($place->day, 0, 7) === substr($month, 0, 7) && $this->covered($place->day));

        return [
            // Half up, and the places rounded up
            'sum' => Money::of(intdiv(2 * $sum * $covered + $days, 2 * $days)),
            'need' => intdiv($places * $covered + $days - 1, $days),
            'have' => $opened->count(),
            'without_orders' => $opened->filter(fn (OpenedPlace $place) => (int) $place->place->pay_counted === 0)->count(),
            'month_no' => $no,
            'months' => $months,
        ];
    }

    /** Which month of theirs it is, from 1: that of their first contract. Null: before it, or there is no contract. */
    public function monthNo(string $month): ?int
    {
        $first = $this->firstMonth();

        return $first !== null && $month >= $first ? (int) round(CarbonImmutable::parse($first)->diffInMonths(CarbonImmutable::parse($month))) + 1 : null;
    }

    /**
     * The months that are over and may have one.
     *
     * @return list<string> the 1st of each
     */
    public function over(): array
    {
        $months = [];
        $first = $this->firstMonth();
        for ($month = $first !== null ? CarbonImmutable::parse($first) : null; $month !== null && $month->endOfMonth()->toDateString() < AgentPayPeriod::today(); $month = $month->addMonth()) {
            $months[] = $month->toDateString();
        }

        return $months;
    }

    /** The contract it is paid under: the last of those that cover a day of the month. */
    public function contract(string $month): ?AgentContract
    {
        $last = CarbonImmutable::parse($month)->endOfMonth()->toDateString();

        return $this->contracts->filter(fn (AgentContract $contract) => $contract->state($last) !== AgentContractState::CANCELLED && $contract->starts_on <= $last && ($contract->ends_on === null || $contract->ends_on >= $month))
            ->sortByDesc('starts_on')->first();
    }

    /**
     * What the month brought already: its openings and shares, and what its corrections added together. What people took away on the whole is
     * not filled up, nor what was given back to a customer after the month.
     */
    public static function income(int $agentId, string $month): Money
    {
        $last = CarbonImmutable::parse($month)->endOfMonth()->toDateString();
        $of = fn () => AgentEntry::query()->where('agent_id', $agentId)->where('counts_to', $month);
        $brought = $of()->whereNotIn('kind', [AgentEntryKind::FLOOR, AgentEntryKind::CORRECTION])->where(fn ($query) => $query->where('amount', '>', 0)->orWhere('earned_on', '<=', $last))->sum('amount');
        $corrected = $of()->where('kind', AgentEntryKind::CORRECTION)->sum('amount');

        return Money::of((string) $brought)->plus(Money::max(Money::zero(), Money::of((string) $corrected)));
    }

    private function firstMonth(): ?string
    {
        $first = $this->contracts->filter(fn (AgentContract $contract) => $contract->ends_on === null || $contract->ends_on >= $contract->starts_on)->min('starts_on');

        return $first !== null ? substr($first, 0, 8) . '01' : null;
    }

    private function covered(string $day): bool
    {
        return AgentContracts::covering($this->contracts, $day) !== null;
    }
}
