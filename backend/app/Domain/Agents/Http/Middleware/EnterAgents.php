<?php

namespace App\Domain\Agents\Http\Middleware;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `agents.enter`, the first middleware of /agents/* and of their bot's webhook (bootstrap/app.php puts it ahead of every other,
 * the sign-in and the rate limit included). Off (config/agents.php): the route does not exist. On: the whole request, its answer
 * as well, runs with every store shut (TenantContext::closed()): what forgets to name a store finds nothing.
 */
class EnterAgents
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!Agents::enabled()) {
            return AgentRefusal::notFound()->render($request);
        }

        return $this->tenant->closed(fn () => $next($request));
    }
}
