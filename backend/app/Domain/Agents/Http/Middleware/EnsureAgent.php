<?php

namespace App\Domain\Agents\Http\Middleware;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Enums\AgentState;
use App\Domain\Agents\Models\Agent;
use App\Enums\UserRole;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `agents.agent`, the gate of /agents/*: a RIZQIM agent's own account and no other (403 `not_agent`), asked for its state at
 * every request. Blocked, or not joined (any more): 401, and the next launch says why. The agent goes on in the request's
 * attributes (Http\Controllers\AgentController::agent()).
 */
class EnsureAgent
{
    public const ATTRIBUTE = 'agents.agent';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user instanceof User || $user->role !== UserRole::AGENT) {
            throw new AgentRefusal(AgentReason::NOT_AGENT);
        }
        $agent = Agents::rows(fn () => Agent::query()->where('user_id', $user->id)->first());
        if ($agent === null || $agent->state() !== AgentState::ACTIVE) {
            throw new AuthenticationException('Unauthenticated.', ['sanctum']);
        }
        $request->attributes->set(self::ATTRIBUTE, $agent->setRelation('user', $user));

        return $next($request);
    }
}
