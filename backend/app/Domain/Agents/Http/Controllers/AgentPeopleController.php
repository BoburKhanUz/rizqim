<?php

namespace App\Domain\Agents\Http\Controllers;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Http\AgentShapes;
use App\Domain\Agents\People\AgentPages;
use App\Domain\Agents\People\AgentSignIn;
use App\Domain\Agents\Places\PlacePresenter;
use App\Http\Controllers\Api\V1\GeocodeController;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The agents' app: signing in, and what an agent reads of their own. Every /agents/* route: 404 `not_found` while the agents are
 * switched off, 401 for an agent who is blocked or has not joined, 403 `not_agent` for any other account.
 */
#[Group('RIZQIM agent', 'RIZQIM agenti: joylar, rozilik, ochish.')]
class AgentPeopleController extends AgentController
{
    /**
     * Sign in
     *
     * At every launch of the Mini App: `init_data` is Telegram.WebApp.initData, signed by the agents' bot; an invitation comes inside it
     * (start_param). The first time `needs_consent` holds the agreement to the use of the agent's own data, and nobody is let in
     * until the request comes again with its version in `accept`. The token lives 12 hours and is kept in memory only.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::SESSION . '}')]
    #[ApiDocResponse(403, 'not_invited, invite_used, invite_expired, blocked', type: AgentShapes::ERROR)]
    #[ApiDocResponse(422, 'launch_invalid', type: AgentShapes::ERROR)]
    public function session(Request $request, AgentSignIn $signIn): JsonResponse
    {
        $data = $request->validate([
            'init_data' => 'required|string|max:8192',
            'accept' => 'nullable|string|max:32',
        ], UzValidation::messages());

        return $this->success($signIn->enter($data['init_data'], $data['accept'] ?? null));
    }

    /**
     * Men: the agent, their area and what the app needs to know
     *
     * `districts`: of the agent's region. `texts`: what RIZQIM has typed in the control centre; null is not said at all.
     * `commission`: per cent, as a new restaurant pays today.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::ME . '}')]
    public function me(Request $request, AgentPages $pages): JsonResponse
    {
        return $this->success($pages->me($this->agent($request)));
    }

    /**
     * Bugun: where to go, and what is done today
     *
     * `go`: approved, returned, given by the office (`lead`), begun (`draft`), in this order, then by `due_on`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::TODAY . '}')]
    public function today(Request $request, AgentPages $pages): JsonResponse
    {
        return $this->success($pages->today($this->agent($request)));
    }

    /**
     * Joylarim: the agent's own places
     *
     * Newest first, 50 per page. `q`: a part of the name. `counts` are of all the places, whatever is asked.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::PLACES . '}')]
    public function places(Request $request, AgentPages $pages): JsonResponse
    {
        $data = $request->validate([
            'step' => ['nullable', Rule::enum(AgentPlaceStep::class)],
            'q' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1|max:1000',
        ], UzValidation::messages());

        return $this->success($pages->places($this->agent($request), AgentPlaceStep::tryFrom((string) ($data['step'] ?? '')), (string) ($data['q'] ?? ''), (int) ($data['page'] ?? 1)));
    }

    /**
     * One place, whole
     *
     * Asked every 3 seconds while a test order waits (`checks.test_order.state` is `waiting`).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::PLACE . '}')]
    #[ApiDocResponse(404, "not_found: another agent's place as well", type: AgentShapes::ERROR)]
    public function place(Request $request, string $uuid): JsonResponse
    {
        $place = $this->ownPlace($request, $uuid);

        return $this->success(Agents::rows(fn () => PlacePresenter::place($place)));
    }

    /**
     * Address of a map point
     *
     * As GET /geocode/reverse of the customers' app, which an agent's token does not open.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{address: string, lat: float, lng: float, district: string|null, region: string|null}}')]
    #[ApiDocResponse(404, 'The point has no address', type: 'array{success: false, message: string}')]
    #[ApiDocResponse(503, 'The map service does not answer: the address is typed', type: 'array{success: false, message: string}')]
    public function address(Request $request): JsonResponse
    {
        $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ], UzValidation::messages());

        return app(GeocodeController::class)->reverse($request);
    }
}
