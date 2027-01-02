<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Pay\Models\AgentContract;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Domain\Agents\Pay\Models\AgentPayout;
use App\Domain\Agents\Pay\Models\AgentPayoutList;
use App\Models\User;
use Illuminate\Support\Str;

/** Rows of the agents' pay as its writers leave them. With AgentFixtures. Every number here is made up. */
trait AgentPayFixtures
{
    protected function makeContract(Agent $agent, array $with = []): AgentContract
    {
        return AgentContract::query()->create(['agent_id' => $agent->id, 'kind' => 'yatt', 'number' => 'S-1', 'starts_on' => '2027-01-01', 'created_by' => $this->office->id, ...$with]);
    }

    /** A free entry; `place_id`, `order_id`, `percent`, `reason` and `created_by` as its kind needs them. */
    protected function makeEntry(AgentContract $contract, AgentEntryKind $kind, string $amount, string $earnedOn, ?AgentPlace $place = null, array $with = []): AgentEntry
    {
        static $n = 0;
        $n++;
        $needs = match ($kind) {
            AgentEntryKind::SHARE => ['order_id' => 900_000 + $n, 'percent' => '7.77'],
            AgentEntryKind::CORRECTION => ['reason' => 'Sinov tuzatishi', 'created_by' => $this->office->id],
            default => [],
        };

        return AgentEntry::query()->create([
            'op_id' => "{$kind->value}:test:{$n}", 'agent_id' => $contract->agent_id, 'contract_id' => $contract->id, 'place_id' => $place?->id, 'kind' => $kind, 'amount' => $amount,
            'earned_on' => $earnedOn, 'counts_to' => substr($earnedOn, 0, 8) . '01', ...$needs, ...$with,
        ]);
    }

    protected function makeList(User $by, string $from = '2027-01-01', string $to = '2027-01-15'): AgentPayoutList
    {
        return AgentPayoutList::query()->create(['period_from' => $from, 'period_to' => $to, 'state' => 'pending', 'created_by' => $by->id]);
    }

    /** A payout of a list, all of it of shares, without taxes; `entries` are put into it. */
    protected function makePayout(AgentPayoutList $list, AgentContract $contract, string $sum = '1111.00', AgentEntry ...$entries): AgentPayout
    {
        $payout = AgentPayout::query()->create([
            'list_id' => $list->id, 'agent_id' => $contract->agent_id, 'contract_id' => $contract->id, 'openings' => 0, 'opening_sum' => 0, 'share_sum' => $sum, 'floor_sum' => 0, 'correction_sum' => 0,
            'gross' => $sum, 'tax' => 0, 'net' => $sum, 'social' => 0,
        ]);
        foreach ($entries as $entry) {
            $entry->update(['payout_id' => $payout->id]);
        }

        return $payout;
    }

    protected function disputeUuid(): string
    {
        return strtolower((string) Str::uuid());
    }
}
