<?php

namespace App\Domain\Courier\Http\Middleware;

use App\Domain\Courier\Shifts\CourierDevice;
use App\Domain\Courier\Tracking\CourierSignals;
use App\Domain\Courier\Tracking\Gps;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 7, K3-S5 (docs/PHASE7_PLAN.md 5.1): `courier.heard`: every request of the courier's app is a sign of life of its phone
 * (`seen` of courier:hb:{courier}). Once the answer is gone, so nobody waits for `redis-geo`; nothing while tracking is
 * switched off on the server.
 */
class HearCourier
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (!Gps::serverEnabled() || $response->getStatusCode() === 401) {
            return;
        }
        $user = $request->user();
        if ($user instanceof User && ($deviceId = CourierDevice::idOf($user)) !== null) {
            app(CourierSignals::class)->seen((int) $user->id, $deviceId);
        }
    }
}
