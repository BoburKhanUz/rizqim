<?php

namespace App\Domain\Fleet\Http\Middleware;

use App\Domain\Fleet\Fleet;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `fleet.enter`, the first middleware of /fleet/courier/* (bootstrap/app.php puts it ahead of every other, the sign-in and the
 * rate limit included). Off (config/fleet.php): the route does not exist, unless food is still out with a courier: then the sign-in
 * and `fleet.courier` say whose it is, and everybody else is refused by them. On: the whole request, its answer as well, runs with
 * every store shut (TenantContext::closed()): what forgets to name a store finds nothing.
 */
class EnterFleet
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!Fleet::enabled() && !$this->tenant->closed(fn () => Fleet::finishing())) {
            return response()->json(['success' => false, 'message' => 'Topilmadi.', 'data' => ['reason' => 'not_found']], 404);
        }

        return $this->tenant->closed(fn () => $next($request));
    }
}
