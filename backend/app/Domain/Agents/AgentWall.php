<?php

namespace App\Domain\Agents;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * The wall between a RIZQIM field agent and everything else (docs/AGENTS.md): their token is good for their own routes and for
 * no other, whatever a route's own middleware asks. Shut unless opened: a route added tomorrow refuses them (401) without
 * anybody thinking of it. Asked beside FleetWall where a token becomes a user (AccessServiceProvider), so it holds for every
 * guard, the broadcast channels included; AgentWallTest walks the whole route list.
 */
final class AgentWall
{
    private const OWN = 'api/v1/agents/';

    private const SESSION = ['api/v1/auth/logout'];

    /** Whether the token of $user may open the request: always, but for a RIZQIM agent. */
    public static function lets(User $user, Request $request): bool
    {
        if ($user->role !== UserRole::AGENT) {
            return true;
        }
        $route = $request->route();

        return Agents::enabled() && $route instanceof Route && self::opens($route->uri());
    }

    public static function opens(string $uri): bool
    {
        return str_starts_with($uri, self::OWN) || in_array($uri, self::SESSION, true);
    }
}
