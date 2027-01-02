<?php

namespace App\Domain\Agents\Http\Controllers;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Http\Middleware\EnsureAgent;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Places\PlacePresenter;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What the controllers of /agents/* share: who asks, and a place of theirs. */
abstract class AgentController extends Controller
{
    use ApiResponse;

    protected function agent(Request $request): Agent
    {
        $agent = $request->attributes->get(EnsureAgent::ATTRIBUTE);
        if (!$agent instanceof Agent) {
            throw new \LogicException('A route of /agents/* without the middleware agents.agent.');
        }

        return $agent;
    }

    /**
     * The caller's own place. Another agent's, and one that does not exist, are the same 404.
     *
     * @throws AgentRefusal
     */
    protected function ownPlace(Request $request, string $uuid): AgentPlace
    {
        $agent = $this->agent($request);

        return Agents::rows(fn () => AgentPlace::query()->with(PlacePresenter::WITH)->where('agent_id', $agent->id)->where('uuid', strtolower($uuid))->first()) ?? throw AgentRefusal::notFound();
    }

    /** AgentShapes::PLACE of a place as it is now: what every change of one is answered with. */
    protected function placeNow(AgentPlace $place, string $message = ''): JsonResponse
    {
        return $this->success(Agents::rows(fn () => PlacePresenter::place($place->fresh(PlacePresenter::WITH) ?? $place)), $message);
    }
}
