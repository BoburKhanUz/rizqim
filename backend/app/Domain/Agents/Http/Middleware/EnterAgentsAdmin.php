<?php

namespace App\Domain\Agents\Http\Middleware;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `agents.admin` of the control centre's Agentlar: with the field agents switched off (config/agents.php) the section does not exist. */
class EnterAgentsAdmin
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return Agents::enabled() ? $next($request) : AgentRefusal::notFound()->render($request);
    }
}
