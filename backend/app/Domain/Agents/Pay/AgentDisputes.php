<?php

namespace App\Domain\Agents\Pay;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\AgentSettings;
use App\Domain\Agents\Bot\AgentMessages;
use App\Domain\Agents\Enums\AgentDisputeState;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Http\AdminAgentShapes;
use App\Domain\Agents\Http\AgentShapes;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Models\AgentPlaceEvent;
use App\Domain\Agents\Pay\Models\AgentDispute;
use App\Models\User;
use App\Services\Admin\AdminAudit;
use App\Services\Admin\Today\PlatformStats;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** "Xato haqida yozish" of the agents' app and "E'tirozlar" of the office. A dispute stops no payment. */
final class AgentDisputes
{
    /** What forAgent() and forOffice() read */
    public const WITH_PLACE = ['place:id,uuid,name'];

    private const WITH_OFFICE = [...self::WITH_PLACE, 'agent.user:id,name', 'answerer:id,name', 'corrections:id,dispute_id,amount'];

    private const PAGE = 50;

    public function __construct(private readonly AgentMessages $messages) {}

    /**
     * @param  array{uuid: string, month: string, kind: string, place_uuid?: string|null, text?: string|null}  $data  `month` YYYY-MM
     *
     * @throws AgentRefusal not_found, dispute_open
     */
    public function write(Agent $agent, array $data): AgentDispute
    {
        $uuid = strtolower($data['uuid']);

        return Agents::rows(function () use ($agent, $data, $uuid) {
            $known = AgentDispute::query()->with(self::WITH_PLACE)->where('uuid', $uuid);
            try {
                $dispute = $known->first() ?? DB::transaction(fn () => AgentDispute::query()->create([
                    'uuid' => $uuid, 'agent_id' => $agent->id, 'place_id' => isset($data['place_uuid']) ? self::place($agent, $data['place_uuid'])->id : null,
                    'month' => $data['month'] . '-01', 'kind' => $data['kind'], 'text' => $data['text'] ?? null,
                ]))->load(self::WITH_PLACE);
            } catch (UniqueConstraintViolationException) {
                // The same message a moment ago, or the same thing in another one
                $dispute = $known->firstOr(fn () => throw new AgentRefusal(AgentReason::DISPUTE_OPEN));
            }

            return $dispute->agent_id === $agent->id ? $dispute : throw AgentRefusal::notFound();
        });
    }

    /**
     * A place the agent holds or ever held.
     *
     * @throws AgentRefusal not_found
     */
    public static function place(Agent $agent, string $uuid): AgentPlace
    {
        return AgentPlace::query()->where('uuid', strtolower($uuid))
            ->where(fn ($query) => $query->where('agent_id', $agent->id)->orWhereIn('id', AgentPlaceEvent::query()->where('agent_id', $agent->id)->select('place_id')))->first() ?? throw AgentRefusal::notFound();
    }

    /**
     * Once, and the agent is told. The same answer again from the same person is that answer.
     *
     * @return array<string, mixed> AdminAgentShapes::DISPUTE
     *
     * @throws AgentRefusal not_found, dispute_answered
     */
    public function answer(string $uuid, string $answer, User $by): array
    {
        return Agents::rows(fn () => DB::transaction(function () use ($uuid, $answer, $by) {
            $dispute = AgentDispute::query()->where('uuid', strtolower($uuid))->lockForUpdate()->first() ?? throw AgentRefusal::notFound();
            if ($dispute->answered_at === null) {
                $dispute->update(['answer' => $answer, 'answered_by' => $by->id, 'answered_at' => now()]);
                AdminAudit::for()->subject($dispute)->meta(['agent_id' => $dispute->agent_id, 'answer' => $answer]);
                $this->messages->disputeAnswered($dispute->agent);
            } elseif ($dispute->answered_by === (int) $by->id && $dispute->answer === $answer) {
                AdminAudit::for()->skip();
            } else {
                throw new AgentRefusal(AgentReason::DISPUTE_ANSWERED);
            }

            return self::forOffice($dispute->load(self::WITH_OFFICE));
        }));
    }

    /**
     * The open ones, the oldest first; then the answered, the newest first.
     *
     * @return array<string, mixed>
     *
     * @see AdminAgentShapes::DISPUTES
     */
    public function page(?AgentDisputeState $state): array
    {
        return Agents::rows(function () use ($state) {
            $open = AgentDispute::query()->whereNull('answered_at');
            $page = AgentDispute::query()->with(self::WITH_OFFICE)->select('agent_disputes.*')->selectRaw('(CASE WHEN answered_at IS NULL THEN id ELSE 9000000000000000000 - id END) AS turn')
                ->when($state !== null, fn ($query) => $state === AgentDisputeState::OPEN ? $query->whereNull('answered_at') : $query->whereNotNull('answered_at'))
                ->orderBy('turn')->cursorPaginate(self::PAGE);

            return ['disputes' => $page->getCollection()->map(self::forOffice(...))->all(), 'open' => $open->count(), 'next_cursor' => $page->nextCursor()?->encode()];
        });
    }

    /**
     * @return array<string, mixed>
     *
     * @see AgentShapes::DISPUTE
     */
    public static function forAgent(AgentDispute $dispute): array
    {
        return [
            'uuid' => $dispute->uuid,
            'kind' => $dispute->kind->value,
            'kind_label' => $dispute->kind->label(),
            'place' => $dispute->place?->only(['uuid', 'name']),
            'month' => substr($dispute->month, 0, 7),
            'text' => $dispute->text,
            'state' => $dispute->state()->value,
            'answer' => $dispute->answer,
            'created_at' => $dispute->created_at->toIso8601String(),
            'answered_at' => $dispute->answered_at?->toIso8601String(),
            'due_on' => self::dueOn($dispute),
        ];
    }

    /** @return array<string, mixed> AdminAgentShapes::DISPUTE */
    private static function forOffice(AgentDispute $dispute): array
    {
        $dueOn = self::dueOn($dispute);

        return self::forAgent($dispute) + [
            'agent' => ['id' => $dispute->agent_id, 'name' => (string) $dispute->agent->user->name, 'state' => $dispute->agent->state()->value],
            'late' => $dispute->state() === AgentDisputeState::OPEN && $dueOn !== null && $dueOn < AgentPayPeriod::today(),
            'answered_by' => $dispute->answerer !== null ? ['id' => (int) $dispute->answerer->id, 'name' => (string) $dispute->answerer->name] : null,
            'corrected' => $dispute->corrections->isEmpty() ? null : Money::sum(...$dispute->corrections->pluck('amount'))->toString(),
        ];
    }

    /** The day of Tashkent an answer is promised by; null: the office has promised none */
    private static function dueOn(AgentDispute $dispute): ?string
    {
        $days = AgentSettings::disputeDays();

        return $days !== null ? $dispute->created_at->copy()->setTimezone(PlatformStats::TIMEZONE)->addDays($days)->toDateString() : null;
    }
}
