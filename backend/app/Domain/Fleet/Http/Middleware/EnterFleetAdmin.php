<?php

namespace App\Domain\Fleet\Http\Middleware;

use App\Domain\Fleet\Fleet;
use App\Domain\Fleet\Payouts\FleetPayouts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `fleet.admin` of /admin/delivery/*: with RIZQIM's couriers switched off (config/fleet.php) the section does not exist.
 * `fleet.admin:payouts`: its payouts do, while anything was ever earned: what is owed is paid whatever the switch says.
 */
class EnterFleetAdmin
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $part = ''): Response
    {
        if (!($part === 'payouts' ? FleetPayouts::reachable() : Fleet::enabled())) {
            return response()->json(['success' => false, 'message' => 'Topilmadi.', 'code' => 'not_found', 'data' => ['reason' => 'not_found']], 404);
        }

        return $next($request);
    }
}
