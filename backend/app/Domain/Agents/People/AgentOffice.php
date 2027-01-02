<?php

namespace App\Domain\Agents\People;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Bot\AgentMessages;
use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Enums\AgentState;
use App\Domain\Agents\Http\AdminAgentShapes;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Pay\AgentContracts;
use App\Domain\Agents\Pay\AgentPayRun;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Domain\Agents\Places\PlacePresenter;
use App\Domain\Pos\Booking\UzPhone;
use App\Enums\UserRole;
use App\Models\District;
use App\Models\Region;
use App\Models\StoreApplication;
use App\Models\User;
use App\Services\Admin\AdminAudit;
use App\Services\Admin\AdminPii;
use App\Services\Admin\Stores\ApplicationPipeline;
use App\Services\Admin\Today\PlatformStats;
use App\Services\Auth\TokenService;
use App\Services\Sms\SmsServiceInterface;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The office and its agents (Boshqaruv markazi → Agentlar): who works, inviting, blocking, and whose a place is. Every act is a
 * line of the audit log, written by the route (RecordAdminAudit); what it is about is said here.
 */
final class AgentOffice
{
    /** Locks: the run of the pay (AgentPayRun::lock()) where whose day it is changes, agents (Agent::LOCK), places by id, a place's application. */
    public function __construct(
        private readonly AdminPii $pii,
        private readonly TokenService $tokens,
        private readonly SmsServiceInterface $sms,
        private readonly AgentMessages $messages,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @see AdminAgentShapes::AGENTS
     */
    public function all(User $viewer): array
    {
        return Agents::rows(function () use ($viewer) {
            $agents = Agent::query()->with(['user:id,name', 'region', 'district'])->orderBy('id')->get();
            $states = array_flip(array_column([AgentState::ACTIVE, AgentState::INVITED, AgentState::BLOCKED], 'value'));
            $agents = $agents->sortBy(fn (Agent $agent) => $states[$agent->state()->value])->values();
            $counts = $this->counts($agents);
            $pay = self::payThisMonth($agents);
            $inState = fn (AgentState $state) => $agents->filter(fn (Agent $agent) => $agent->state() === $state);

            return [
                'agents' => $agents->map(fn (Agent $agent) => $this->row($agent, $viewer, $counts[$agent->id] ?? null, $pay[$agent->id] ?? null))->all(),
                'totals' => [
                    'active' => $inState(AgentState::ACTIVE)->count(),
                    'invited' => $inState(AgentState::INVITED)->count(),
                    'blocked' => $inState(AgentState::BLOCKED)->count(),
                    'waiting' => AgentPlace::query()->inStep(AgentPlaceStep::IN_REVIEW)->count(),
                    'unassigned' => $inState(AgentState::BLOCKED)->sum(fn (Agent $agent) => $counts[$agent->id]['in_progress'] ?? 0),
                ],
                'areas' => Region::query()->with(['districts' => fn ($districts) => $districts->orderBy('name_uz')])->orderBy('name_uz')->get()->map(fn (Region $region) => [
                    'id' => (int) $region->id, 'name' => (string) $region->name_uz,
                    'districts' => $region->districts->map(fn (District $district) => ['id' => (int) $district->id, 'name' => (string) $district->name_uz])->values()->all(),
                ])->values()->all(),
            ];
        });
    }

    /**
     * @param  string  $phone  +998 and nine digits
     * @return array<string, mixed> AdminAgentShapes::INVITED
     *
     * @throws AgentRefusal agent_exists, blocked
     */
    public function invite(string $name, string $phone, int $regionId, ?int $districtId, User $by): array
    {
        $invitation = AgentInvitation::make();

        return $this->invited($this->withFreePhone(function () use ($name, $phone, $regionId, $districtId, $by, $invitation) {
            $user = new User();
            $user->forceFill(['name' => trim($name), 'role' => UserRole::AGENT])->save();
            $agent = Agent::query()->create(['user_id' => $user->id, 'phone' => $phone, 'region_id' => $regionId, 'district_id' => $districtId, 'invited_by' => $by->id] + $invitation->columns());
            // Their Telegram is the blocked one's still, so the link would open nothing. (After the phone's own check: whoever works with it now comes first)
            if (Agent::query()->where('phone', $phone)->whereNotNull('blocked_at')->whereNotNull('telegram_id')->exists()) {
                throw new AgentRefusal(AgentReason::BLOCKED);
            }
            AdminAudit::for()->subject($user)->changes([], ['phone' => $phone, 'region_id' => $regionId, 'district_id' => $districtId]);

            return $agent;
        }), $invitation, $by);
    }

    /**
     * Another link in place of the one before; for a blocked agent, the way back: whoever had their Telegram has nothing until the
     * new link is used, and whoever uses it is asked for their consent again.
     *
     * @return array<string, mixed> AdminAgentShapes::INVITED
     */
    public function inviteAgain(int $id, User $by, bool $unblock = false): array
    {
        $invitation = AgentInvitation::make();

        return $this->invited($this->withFreePhone(function () use ($id, $unblock, $invitation) {
            $agent = self::locked($id);
            $state = $agent->state();
            if ($state === AgentState::ACTIVE) {
                throw new AgentRefusal(AgentReason::ALREADY_JOINED);
            }
            if ($state === AgentState::BLOCKED && !$unblock) {
                throw new AgentRefusal(AgentReason::BLOCKED);
            }
            $agent->update($invitation->columns() + ($state === AgentState::BLOCKED
                ? ['telegram_id' => null, 'telegram_username' => null, 'joined_at' => null, 'consent_at' => null, 'consent_version' => null, 'blocked_at' => null, 'blocked_by' => null, 'block_reason' => null] : []));
            AdminAudit::for()->subject($agent->user);

            return $agent;
        }), $invitation, $by);
    }

    /**
     * Signed out everywhere at once; an invitation not used yet dies too. Their places stay theirs until moved. Their contract ends with this
     * day: what they earned stays and is paid, and unblocking does not bring it back.
     *
     * @return array<string, mixed> AdminAgentShapes::AGENT
     */
    public function block(int $id, string $reason, User $by): array
    {
        return Agents::rows(function () use ($id, $reason, $by) {
            $agent = DB::transaction(function () use ($id, $reason, $by) {
                AgentPayRun::lock();
                $agent = self::locked($id);
                if ($agent->state() !== AgentState::BLOCKED) {
                    AgentContracts::close($agent);
                    $agent->update(['blocked_at' => now(), 'blocked_by' => $by->id, 'block_reason' => $reason, 'invite_hash' => null, 'invite_expires_at' => null]);
                }
                AdminAudit::for()->subject($agent->user);

                return $agent;
            });
            // (A launch of this very moment too: its token is refused by the state, asked at every request)
            $this->tokens->revokeAllForUser($agent->user);

            return $this->one($agent, $by);
        });
    }

    /**
     * Those of $uuids, or all: what the agent works on, and the open ones, whose orders are the other agent's from this moment.
     *
     * @param  list<string>|null  $uuids  null: all
     */
    public function movePlaces(int $fromId, int $toId, ?array $uuids, User $by): int
    {
        return Agents::rows(fn () => DB::transaction(function () use ($fromId, $toId, $uuids, $by) {
            // A run sees the place with this agent or with the other, never a delivery between the two
            AgentPayRun::lock();
            $agents = Agent::query()->whereKey([$fromId, $toId])->orderBy('id')->lock(Agent::LOCK)->get()->keyBy('id');
            $from = $agents->get($fromId) ?? throw AgentRefusal::notFound();
            $to = $agents->get($toId);
            if ($to === null || $toId === $fromId || $to->state() !== AgentState::ACTIVE) {
                throw new AgentRefusal(AgentReason::TARGET_NOT_ACTIVE);
            }
            $places = AgentPlace::query()->where('agent_id', $fromId)->when($uuids !== null, fn ($query) => $query->whereIn('uuid', array_map(strtolower(...), $uuids ?? [])))
                ->orderBy('id')->lockForUpdate()->get()->load('application')
                ->reject(fn (AgentPlace $place) => $place->step() === AgentPlaceStep::RELEASED);
            self::notTheirs($to, $places->flatMap(fn (AgentPlace $place) => [$place->owner_phone, $place->work['staff']['phone'] ?? null, $place->application?->phone])->all(), $places->pluck('application.store_id')->all());
            foreach ($places as $place) {
                // First: the line says who held the place at that moment
                $place->record(AgentPlaceEventKind::MOVED, $by, ['from_agent_id' => $fromId, 'to_agent_id' => $toId]);
                $place->update(['agent_id' => $toId]);
            }
            AdminAudit::for()->subject($from->user)->meta(['to_agent_id' => $toId, 'places' => $places->pluck('uuid')->values()->all()]);
            $this->messages->moved($from, $to, $places->pluck('name')->values()->all());

            return $places->count();
        }));
    }

    /**
     * @return array<string, mixed> AdminAgentShapes::APPLICATION_AGENT
     */
    public function giveApplication(string $uuid, int $agentId, User $by): array
    {
        return Agents::rows(fn () => DB::transaction(function () use ($uuid, $agentId, $by) {
            $agent = Agent::query()->whereKey($agentId)->lock(Agent::LOCK)->first();
            $application = StoreApplication::query()->where('uuid', strtolower($uuid))->lockForUpdate()->first() ?? throw AgentRefusal::notFound();
            // With a store already it is past what an agent does
            if (!$application->stage->isOpen() || $application->stage->needsStore() || $application->store_id !== null) {
                throw new AgentRefusal(AgentReason::APPLICATION_CLOSED);
            }
            if (AgentPlace::query()->where('application_id', $application->id)->whereNull('released_at')->exists()) {
                throw new AgentRefusal(AgentReason::HAS_AGENT);
            }
            if ($agent?->state() !== AgentState::ACTIVE) {
                throw new AgentRefusal(AgentReason::TARGET_NOT_ACTIVE);
            }
            self::notTheirs($agent, [$application->phone]);
            $place = AgentPlace::query()->create([
                'uuid' => strtolower((string) Str::uuid()), 'agent_id' => $agent->id, 'application_id' => $application->id, 'name' => mb_substr($application->name, 0, 120), 'kind' => $application->format,
                'owner_name' => mb_substr($application->owner_name, 0, 120), 'owner_phone' => UzPhone::normalize($application->phone), 'tin' => $application->tin,
            ]);
            $place->record(AgentPlaceEventKind::CREATED, $by);
            AdminAudit::for()->subject($application)->meta(['agent_id' => $agent->id, 'place' => $place->uuid]);
            $this->messages->applicationGiven($place);

            return PlacePresenter::agentOf($application) ?? throw new \LogicException('The place that was just made is not there.');
        }));
    }

    /**
     * Nobody is given the restaurant they own or work at: the phones written there, and the accounts of the store it has become,
     * by phone and by Telegram too, for its manager may be known by their customer's account alone.
     *
     * @param  array<?string>  $phones
     * @param  array<?int>  $stores
     *
     * @throws AgentRefusal own_place
     */
    private static function notTheirs(Agent $agent, array $phones, array $stores = []): void
    {
        $stores = array_filter($stores);
        $staff = $stores === [] ? collect() : User::query()->whereIn('store_id', $stores)->get(['phone', 'telegram_id']);
        $phones = array_values(array_filter(array_map(ApplicationPipeline::normalizePhone(...), array_filter([...$phones, ...$staff->pluck('phone')]))));
        $theirs = User::query()->where(fn ($query) => $query->where('phone', $agent->phone)->orWhere('telegram_id', (string) $agent->telegram_id))
            ->where(fn ($query) => $query->whereIn('phone', $phones)->orWhereIn('store_id', $stores)->orWhereIn('telegram_id', $staff->pluck('telegram_id')->filter()))->exists();
        if ($theirs || in_array($agent->phone, $phones, true)) {
            throw new AgentRefusal(AgentReason::OWN_PLACE);
        }
    }

    private static function locked(int $id): Agent
    {
        return Agent::query()->whereKey($id)->lock(Agent::LOCK)->first() ?? throw AgentRefusal::notFound();
    }

    /**
     * $work in a transaction; the phone of two agents who are not blocked (agents_phone_unique) is a refusal.
     *
     * @param  \Closure(): Agent  $work
     */
    private function withFreePhone(\Closure $work): Agent
    {
        try {
            return Agents::rows(fn () => DB::transaction($work));
        } catch (UniqueConstraintViolationException) {
            throw new AgentRefusal(AgentReason::AGENT_EXISTS);
        }
    }

    /**
     * The link goes to the agent's phone, and to the office this once.
     *
     * @return array<string, mixed>
     */
    private function invited(Agent $agent, AgentInvitation $invitation, User $viewer): array
    {
        $sent = rescue(fn () => $this->sms->send($agent->phone, $invitation->sms()), false);

        return ['agent' => Agents::rows(fn () => $this->one($agent, $viewer)), 'invite_link' => $invitation->link(), 'sms_sent' => $sent,
            'store_staff' => User::query()->where('phone', $agent->phone)->whereNotNull('store_id')->exists()];
    }

    /**
     * @return array<string, mixed>
     */
    private function one(Agent $agent, User $viewer): array
    {
        $agent = Agent::query()->with(['user:id,name', 'region', 'district'])->findOrFail($agent->id);

        $one = new Collection([$agent]);

        return $this->row($agent, $viewer, $this->counts($one)[$agent->id] ?? null, self::payThisMonth($one)[$agent->id] ?? null);
    }

    /**
     * @param  array{all: int, in_progress: int, open: int, opened_this_month: int}|null  $counts
     * @return array<string, mixed>
     *
     * @see AdminAgentShapes::AGENT
     */
    private function row(Agent $agent, User $viewer, ?array $counts, ?string $pay): array
    {
        $state = $agent->state();

        return [
            'id' => $agent->id,
            'name' => (string) $agent->user->name,
            'phone' => $this->pii->phone($viewer, $agent->phone, 'agent', $agent->id),
            'telegram_username' => $agent->telegram_username,
            'area' => $agent->area(),
            'region' => ['id' => $agent->region_id, 'name' => (string) $agent->region->name_uz],
            'district' => $agent->district !== null ? ['id' => (int) $agent->district->id, 'name' => (string) $agent->district->name_uz] : null,
            'state' => $state->value,
            'state_label' => $state->label(),
            'invite_expires_at' => $agent->invite_expires_at?->toIso8601String(),
            'joined_at' => $agent->joined_at?->toIso8601String(),
            'last_seen_at' => $agent->last_seen_at?->toIso8601String(),
            'blocked_at' => $agent->blocked_at?->toIso8601String(),
            'block_reason' => $agent->block_reason,
            'places' => $counts ?? ['all' => 0, 'in_progress' => 0, 'open' => 0, 'opened_this_month' => 0],
            'pay_this_month' => $pay ?? '0.00',
        ];
    }

    /**
     * What is dated in this month, as "Haqim" adds it up.
     *
     * @param  Collection<int, Agent>  $agents
     * @return array<int, string> by agent
     */
    private static function payThisMonth(Collection $agents): array
    {
        $month = now(PlatformStats::TIMEZONE);

        return AgentEntry::query()->whereIn('agent_id', $agents->modelKeys())->whereBetween('earned_on', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->groupBy('agent_id')->toBase()->selectRaw('agent_id, sum(amount) AS sum')->pluck('sum', 'agent_id')->map(fn ($sum) => Money::of((string) $sum)->toString())->all();
    }

    /**
     * AgentPlace::step() in three: open, released, and everything between.
     *
     * @param  Collection<int, Agent>  $agents
     * @return array<int, array{all: int, in_progress: int, open: int, opened_this_month: int}> by agent
     */
    private function counts(Collection $agents): array
    {
        $month = now(PlatformStats::TIMEZONE)->startOfMonth()->utc();

        return AgentPlace::query()->leftJoin('store_applications', 'store_applications.id', '=', 'agent_places.application_id')->whereIn('agent_places.agent_id', $agents->modelKeys())
            ->groupBy('agent_places.agent_id')->toBase()
            ->selectRaw("agent_places.agent_id, count(*) AS n,
                count(*) FILTER (WHERE released_at IS NULL AND stage = 'active') AS open,
                count(*) FILTER (WHERE released_at IS NULL AND stage = 'active' AND activated_at >= ?) AS opened_this_month,
                count(*) FILTER (WHERE released_at IS NULL AND (stage IS NULL OR stage NOT IN ('active', 'rejected'))) AS in_progress", [$month])
            ->get()->mapWithKeys(fn (object $row) => [(int) $row->agent_id => ['all' => (int) $row->n, 'in_progress' => (int) $row->in_progress, 'open' => (int) $row->open, 'opened_this_month' => (int) $row->opened_this_month]])->all();
    }
}
