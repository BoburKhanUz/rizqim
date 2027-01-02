<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Pay\Models\AgentDispute;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Enums\PlatformRole;
use App\Models\User;
use App\Services\Admin\AdminAudit;
use App\Services\Admin\PlatformTeamService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** "Tuzatish": a line of an agent's pay that a person of the office writes, with a reason the agent reads. */
final class AgentPayCorrections
{
    /**
     * Dated today, so it goes into the next list; what was paid is never touched. It belongs to the month of the dispute it answers,
     * else to this one.
     *
     * @param  array{amount: string|int, reason: string, place_uuid?: string|null, dispute_uuid?: string|null}  $data
     * @param  string|null  $key  the Idempotency-Key: the same correction with it is written once, also when the answer kept by it is gone
     *
     * @throws AgentRefusal not_found, no_contract, only_superadmin
     */
    public function write(int $agentId, array $data, User $by, ?string $key): AgentEntry
    {
        $operation = 'correction:' . ($key === null ? Str::uuid() : hash('sha256', json_encode([$by->id, $key, $agentId, (string) $data['amount'], $data['reason'], $data['place_uuid'] ?? null, $data['dispute_uuid'] ?? null], JSON_THROW_ON_ERROR)));

        return Agents::rows(fn () => DB::transaction(function () use ($agentId, $data, $by, $operation) {
            AgentPayRun::lock();
            $written = AgentEntry::query()->with(AgentEntryPresenter::WITH)->where('op_id', $operation)->first();
            if ($written !== null) {
                AdminAudit::for()->skip();

                return $written;
            }
            if ($by->isPlatformSuperadmin() && !self::anotherMayApprove($by)) {
                throw new AgentRefusal(AgentReason::ONLY_SUPERADMIN);
            }
            $agent = Agent::query()->whereKey($agentId)->lock(Agent::LOCK)->first() ?? throw AgentRefusal::notFound();
            $place = isset($data['place_uuid']) ? AgentDisputes::place($agent, $data['place_uuid']) : null;
            $dispute = isset($data['dispute_uuid']) ? AgentDispute::query()->where('agent_id', $agent->id)->where('uuid', strtolower($data['dispute_uuid']))->first() ?? throw AgentRefusal::notFound() : null;
            $today = AgentPayPeriod::today();
            $contract = AgentContracts::atOrLast($agent->id, $today) ?? throw new AgentRefusal(AgentReason::NO_CONTRACT);
            $entry = AgentEntry::query()->create([
                'op_id' => $operation, 'agent_id' => $agent->id, 'contract_id' => $contract->id, 'place_id' => $place?->id, 'kind' => AgentEntryKind::CORRECTION, 'amount' => (string) $data['amount'],
                'earned_on' => $today, 'counts_to' => $dispute !== null ? $dispute->month : substr($today, 0, 8) . '01', 'reason' => $data['reason'], 'created_by' => $by->id, 'dispute_id' => $dispute?->id,
            ]);
            AdminAudit::for()->subject($agent->user)->meta(['agent_id' => $agent->id, 'entry_id' => $entry->id, 'amount' => $entry->amount, 'place' => $place?->uuid, 'dispute' => $dispute?->uuid]);

            return $entry->load(AgentEntryPresenter::WITH);
        }));
    }

    /** Whoever writes a correction approves no list that holds it (AgentPayouts::whyNotApproved): without another superadmin nobody would be paid again. */
    private static function anotherMayApprove(User $by): bool
    {
        return User::query()->whereJsonContains('platform_roles', PlatformRole::SUPERADMIN->value)->whereKeyNot($by->id)->get()->contains(fn (User $other) => PlatformTeamService::canSignIn($other));
    }
}
