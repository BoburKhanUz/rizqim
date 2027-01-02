<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Agents\Http\AdminAgentShapes;
use App\Domain\Agents\Http\AgentStub;
use App\Http\Requests\Admin\AdminRules;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Agentlar → Umumiy: RIZQIM's field agents (docs/AGENTS.md). Reads need admin.agents.view, changes admin.agents.manage and, but for
 * giving an application, a step-up. Phones are masked unless admin.pii.view. Off (AGENTS_ENABLED): 404.
 */
#[Group('Admin')]
class AdminAgentController extends AdminController
{
    /**
     * The agents
     *
     * All of them: those who work first, then the invited, then the blocked. `totals.waiting`: places to be checked; `totals.unassigned`:
     * places not open yet whose agent is blocked. `areas`: the regions and districts an agent may be given.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::AGENTS . '}')]
    public function index(Request $request): JsonResponse
    {
        return AgentStub::answer('admin.agents');
    }

    /**
     * Invite an agent
     *
     * By name, phone and area. The one-time link goes to the phone by SMS and is shown in this answer only. Step-up required.
     */
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::INVITED . '}')]
    #[ApiDocResponse(409, 'agent_exists', type: AdminAgentShapes::ERROR)]
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'name' => 'required|string|min:2|max:100',
            'phone' => 'required|string|max:20',
            'region_id' => UzValidation::rowId(true),
            // Null: the whole region
            'district_id' => UzValidation::rowId(),
        ], UzValidation::messages());

        return AgentStub::answer('admin.agents_invited');
    }

    /**
     * A new invitation
     *
     * The old link stops working. Step-up required.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::INVITED . '}')]
    #[ApiDocResponse(409, 'already_joined, blocked', type: AdminAgentShapes::ERROR)]
    public function invite(Request $request, string $id): JsonResponse
    {
        return AgentStub::answer('admin.agents_invited_again');
    }

    /**
     * Block an agent
     *
     * They are signed out everywhere at once; their places stay theirs until moved. Step-up required.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::AGENT . '}')]
    public function block(Request $request, string $id): JsonResponse
    {
        $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());

        return AgentStub::answer('admin.agents_blocked');
    }

    /**
     * Let a blocked agent back
     *
     * With a new invitation: their old Telegram account opens nothing until the link is used. Step-up required.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::INVITED . '}')]
    #[ApiDocResponse(409, 'agent_exists: the phone is another agent\'s now', type: AdminAgentShapes::ERROR)]
    public function unblock(Request $request, string $id): JsonResponse
    {
        $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());

        return AgentStub::answer('admin.agents_unblocked');
    }

    /**
     * Move an agent's places to another agent
     *
     * `place_uuids`, or `all`: every place that is not open or given up. Step-up required; an Idempotency-Key is honoured.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::MOVED . '}')]
    #[ApiDocResponse(409, 'target_not_active', type: AdminAgentShapes::ERROR)]
    public function movePlaces(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'to_agent_id' => UzValidation::rowId(true),
            'all' => 'nullable|boolean',
            'place_uuids' => 'required_unless:all,true|array|min:1|max:500',
            'place_uuids.*' => 'uuid',
        ], UzValidation::messages(['place_uuids.required_unless' => 'Kamida bitta joy tanlang.']));

        return AgentStub::answer('admin.agents_moved');
    }

    /**
     * Give an application from the site to an agent
     *
     * It appears on the agent's "Bugun" page. The answer is also the key `agent` of the application's card.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::APPLICATION_AGENT . '}')]
    #[ApiDocResponse(409, 'has_agent, application_closed, target_not_active', type: AdminAgentShapes::ERROR)]
    public function giveApplication(Request $request, string $uuid): JsonResponse
    {
        $request->validate(['agent_id' => UzValidation::rowId(true)], UzValidation::messages());

        return AgentStub::answer('admin.application_given');
    }
}
