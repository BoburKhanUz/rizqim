<?php

namespace App\Domain\Agents\People;

use App\Actions\Auth\ValidateTelegramInitDataAction;
use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Bot\AgentMessages;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Enums\AgentState;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Places\PlaceSteps;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\SuperadminAlertService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Every launch of the agents' Mini App: who it is, by Telegram's signature with the agents' bot's own token, and nothing else. The
 * first launch uses the invitation up, which ties the Telegram account to the agent; one Telegram account is one agent.
 */
final class AgentSignIn
{
    public function __construct(
        private readonly ValidateTelegramInitDataAction $telegram,
        private readonly AgentMessages $messages,
        private readonly SuperadminAlertService $office,
        private readonly AuditLogger $audit,
        private readonly PlaceSteps $steps,
    ) {}

    /**
     * @return array<string, mixed> AgentShapes::SESSION
     *
     * @throws AgentRefusal
     */
    public function enter(string $initData, ?string $accepted): array
    {
        // A forged launch may hold an array where the check expects text
        $launch = rescue(fn () => $this->telegram->verified($initData, trim((string) config('services.agent_telegram.bot_token'))), null, false);
        $telegramId = (string) ($launch['user']['id'] ?? '');
        if ($launch === null || preg_match('/^[1-9]\d{0,17}$/D', $telegramId) !== 1) {
            throw new AgentRefusal(AgentReason::LAUNCH_INVALID);
        }
        $this->count($telegramId);
        $username = $launch['user']['username'] ?? null;

        return Agents::rows(fn () => $this->session((int) $telegramId, is_string($username) && $username !== '' ? mb_substr($username, 0, 64) : null, AgentInvitation::fromStart($launch['start_param']), $accepted));
    }

    /**
     * @return array<string, mixed>
     */
    private function session(int $telegramId, ?string $username, ?AgentInvitation $invitation, ?string $accepted): array
    {
        $agent = self::of($telegramId) ?? $this->invited($invitation);
        $former = null;
        if ($agent->state() === AgentState::BLOCKED && ($anew = self::by($invitation))?->invite_expires_at?->isFuture() === true && $anew->places()->doesntExist()) {
            // The same Telegram under a new number: the office has blocked the one and invited the other. (One with places is let back: no new number)
            [$former, $agent] = [$agent, $anew];
        }
        $this->mayEnter($agent);
        $version = AgentAgreement::version();
        $agreed = $agent->consent_version === $version;
        if (!$agreed && $accepted !== $version) {
            return ['token' => null, 'expires_at' => null, 'agent' => null, 'needs_consent' => AgentAgreement::asked()];
        }
        $consent = $agreed ? [] : ['consent_at' => now(), 'consent_version' => $version];

        if ($agent->joined_at === null) {
            // (An agent found by their Telegram has joined: a block that ends takes both away)
            if ($invitation === null || !$this->join($agent, $invitation, ['telegram_id' => $telegramId, 'telegram_username' => $username, 'joined_at' => now(), 'last_seen_at' => now()] + $consent, $former)) {
                // Somebody was quicker: the same person's second request, or whoever else has the link
                $agent = self::of($telegramId) ?? throw new AgentRefusal(AgentReason::INVITE_USED);
                $this->mayEnter($agent);
            }
        } else {
            $agent->update(['telegram_username' => $username, 'last_seen_at' => now()] + $consent);
        }

        $expires = now()->addHours((int) config('agents.token_hours'));

        return [
            'token' => $agent->user->createToken(Agents::TOKEN, ['*'], $expires)->plainTextToken,
            'expires_at' => $expires->toIso8601String(),
            'agent' => ['id' => $agent->id, 'name' => (string) $agent->user->name, 'area' => $agent->area()],
            'needs_consent' => null,
        ];
    }

    private static function of(int $telegramId): ?Agent
    {
        return Agent::query()->with(['user', 'region', 'district'])->where('telegram_id', $telegramId)->first();
    }

    private static function by(?AgentInvitation $invitation): ?Agent
    {
        return $invitation === null ? null : Agent::query()->with(['user', 'region', 'district'])->where('invite_hash', $invitation->hash())->first();
    }

    /** @throws AgentRefusal */
    private function invited(?AgentInvitation $invitation): Agent
    {
        if ($invitation === null) {
            throw new AgentRefusal(AgentReason::NOT_INVITED);
        }
        // A used link and one that a newer link replaced leave no trace: to whoever has it they are the same
        $agent = self::by($invitation) ?? throw new AgentRefusal(AgentReason::INVITE_USED);
        if ($agent->invite_expires_at?->isFuture() !== true) {
            throw new AgentRefusal(AgentReason::INVITE_EXPIRED);
        }

        return $agent;
    }

    /** @throws AgentRefusal */
    private function mayEnter(Agent $agent): void
    {
        if ($agent->state() === AgentState::BLOCKED) {
            throw new AgentRefusal(AgentReason::BLOCKED);
        }
    }

    /**
     * Uses the invitation up, in one statement: of two launches at once one joins.
     *
     * @param  array<string, mixed>  $columns
     * @param  Agent|null  $former  the blocked one who has this Telegram account: it is taken from them
     */
    private function join(Agent $agent, AgentInvitation $invitation, array $columns, ?Agent $former): bool
    {
        $open = Agent::query()->whereKey($agent->id)->where('invite_hash', $invitation->hash())->where('invite_expires_at', '>', now())->whereNull('blocked_at');
        try {
            return DB::transaction(function () use ($agent, $open, $columns, $former) {
                if ($former !== null) {
                    Agent::query()->whereKey([$former->id, $agent->id])->orderBy('id')->lock(Agent::LOCK)->get();
                    if (!$open->clone()->exists()) {
                        return false;
                    }
                    // As an unblocking empties it, but for the block
                    Agent::query()->whereKey($former->id)->whereNotNull('blocked_at')
                        ->update(['telegram_id' => null, 'telegram_username' => null, 'joined_at' => null, 'consent_at' => null, 'consent_version' => null]);
                }
                $used = $open->update(['invite_hash' => null, 'invite_expires_at' => null] + $columns);
                if ($used === 0) {
                    return false;
                }
                $this->audit->record('agents.joined', $agent->user, [], [], ['consent_version' => AgentAgreement::version()] + ($former !== null ? ['former_agent_id' => $former->id] : []), ['actor' => $agent->user]);
                $this->messages->joined($agent);
                if ($former !== null) {
                    // The message below may have no chat to go to
                    $this->steps->agentTask($agent, "Agent {$agent->user->name} bloklangan agent {$former->user->name}ning Telegram hisobi bilan kirdi. Havola birovga o'tmaganini tekshiring");
                }
                // So that a link that reached somebody else is noticed
                $this->office->send("RIZQIM agenti ilovaga kirdi: {$agent->user->name}" . ($columns['telegram_username'] !== null ? " (Telegram: @{$columns['telegram_username']})" : '') . '.'
                    . ($former !== null ? " Diqqat: bu Telegram hisobi bloklangan agentniki edi: {$former->user->name}." : ''));

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            // This Telegram account joined as another agent in the same moment
            return false;
        }
    }

    /** Only a proved Telegram id is worth a counter (the address is counted by the route). */
    private function count(string $telegramId): void
    {
        $key = "agents-session:telegram:{$telegramId}";
        if (RateLimiter::hit($key, 60) > (int) config('agents.limits.session_per_minute_telegram')) {
            throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => max(1, RateLimiter::availableIn($key))]);
        }
    }
}
