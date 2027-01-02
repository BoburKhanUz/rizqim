<?php

namespace App\Domain\Agents\Http\Controllers;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Http\AgentShapes;
use App\Domain\Agents\Opening\OpeningChecks;
use App\Domain\Agents\Opening\OpeningTest;
use App\Domain\Agents\Opening\PlaceOpening;
use App\Domain\Agents\Places\PlacePresenter;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The agents' app: an approved restaurant, from the four checks to its opening. */
#[Group('RIZQIM agent', 'RIZQIM agenti: joylar, rozilik, ochish.')]
class AgentOpeningController extends AgentController
{
    public function __construct(
        private readonly PlaceOpening $opening,
        private readonly OpeningTest $test,
    ) {}

    /** Mark that the staff are trained (the other three checks the server sees by itself) */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::CHECKS . '}')]
    #[ApiDocResponse(409, 'not_approved, already_open', type: AgentShapes::ERROR)]
    public function checks(Request $request, string $uuid): JsonResponse
    {
        $request->validate(['staff_trained' => 'required|boolean'], UzValidation::messages());
        $place = $this->opening->trained($this->ownPlace($request, $uuid), $request->boolean('staff_trained'));

        return $this->success(Agents::rows(fn () => OpeningChecks::of($place)));
    }

    /**
     * Send a test order
     *
     * A real order of the cheapest dish that the staff accept as any other; the server takes it back by itself. What became of it:
     * `checks.test_order` of the place. An Idempotency-Key is honoured.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::TEST . '}')]
    #[ApiDocResponse(409, 'not_approved, already_open, test_running, no_dish, store_closed_now', type: AgentShapes::ERROR)]
    public function testOrder(Request $request, string $uuid): JsonResponse
    {
        $place = $this->test->send($this->ownPlace($request, $uuid), $this->agent($request)->user);

        return $this->success(Agents::rows(fn () => $this->test->state($place)));
    }

    /**
     * Open the restaurant
     *
     * From now on customers see it. 422 `checks_missing` names what is left. An Idempotency-Key is honoured.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::PLACE . '}')]
    #[ApiDocResponse(409, 'not_approved, already_open', type: AgentShapes::ERROR)]
    #[ApiDocResponse(422, 'checks_missing', type: AgentShapes::ERROR_CHECKS)]
    public function open(Request $request, string $uuid): JsonResponse
    {
        $this->opening->open($this->ownPlace($request, $uuid), $this->agent($request)->user);
        $place = $this->ownPlace($request, $uuid);

        return $this->success(Agents::rows(fn () => PlacePresenter::place($place)));
    }
}
