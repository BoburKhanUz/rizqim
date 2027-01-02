<?php

namespace App\Domain\Agents\Http\Controllers;

use App\Domain\Agents\Http\AgentShapes;
use App\Domain\Agents\Http\AgentStub;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The agents' app: an approved restaurant, from the four checks to its opening. */
#[Group('RIZQIM agent', 'RIZQIM agenti: joylar, rozilik, ochish.')]
class AgentOpeningController extends AgentController
{
    /** Mark that the staff are trained (the other three checks the server sees by itself) */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::CHECKS . '}')]
    #[ApiDocResponse(409, 'not_approved, already_open', type: AgentShapes::ERROR)]
    public function checks(Request $request, string $uuid): JsonResponse
    {
        $request->validate(['staff_trained' => 'required|boolean'], UzValidation::messages());

        return AgentStub::answer('agents.checks');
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
        return AgentStub::answer('agents.test_order');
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
        return AgentStub::answer('agents.open');
    }
}
