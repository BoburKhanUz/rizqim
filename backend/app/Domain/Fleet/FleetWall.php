<?php

namespace App\Domain\Fleet;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * The wall between a RIZQIM courier and the stores (docs/PHASE8_COURIERS_PLAN.md, 9): their token is good for the routes named
 * here and for no other, whatever a route's own middleware asks. Shut unless opened: a route added tomorrow refuses them (401)
 * without anybody thinking of it. Asked where a token becomes a user (AccessServiceProvider), so it holds for every guard, the
 * broadcast channels included; FleetWallTest walks the whole route list.
 */
final class FleetWall
{
    /** Their own routes: closed from the first moment (Http\Middleware\EnterFleet) */
    private const OWN = 'api/v1/fleet/courier/';

    /** What any app does with its own session; nothing of a store is behind them */
    private const SESSION = [
        'api/v1/auth/logout',
        'api/v1/auth/logout-all',
        'api/v1/devices/{uuid}/push-token',
    ];

    /** Whether the token of $user may open the request: always, but for a RIZQIM courier. */
    public static function lets(User $user, Request $request): bool
    {
        if ($user->role !== UserRole::FLEET_COURIER) {
            return true;
        }
        $route = $request->route();
        if (!Fleet::enabled() || !$route instanceof Route) {
            return false;
        }

        return self::opens($route->uri());
    }

    public static function opens(string $uri): bool
    {
        return str_starts_with($uri, self::OWN) || in_array($uri, self::SESSION, true);
    }
}
