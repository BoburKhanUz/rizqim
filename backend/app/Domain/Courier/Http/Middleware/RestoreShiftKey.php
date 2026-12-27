<?php

namespace App\Domain\Courier\Http\Middleware;

use App\Domain\Courier\Shifts\CourierDevice;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 7 (docs/PHASE7_PLAN.md 5.1): GET /courier/me gives an open shift its permission key back when Redis lost it. Its
 * controller does not run for a 304 (ConditionalGet, listed after this one), and a phone where nothing changes hears
 * nothing but 304: the key is looked at here then. One indexed read of the courier's open shift, no lock while the key
 * is there.
 */
class RestoreShiftKey
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = $request->user();
        if ($response->getStatusCode() === Response::HTTP_NOT_MODIFIED && $user instanceof User && ($deviceId = CourierDevice::idOf($user)) !== null) {
            rescue(fn () => app(CourierShifts::class)->restoreKey((int) $user->id, (int) $user->store_id, $deviceId));
        }

        return $response;
    }
}
