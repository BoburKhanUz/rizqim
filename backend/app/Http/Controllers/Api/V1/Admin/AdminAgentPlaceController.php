<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Enums\AgentQueue;
use App\Domain\Agents\Http\AdminAgentShapes;
use App\Domain\Agents\Http\AgentStub;
use App\Http\Requests\Admin\AdminRules;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Agentlar → Yangi joylar: what the agents have sent, checked by the office before the restaurant is made (docs/AGENTS.md). Reads
 * need admin.agents.view, changes admin.agents.manage; approving makes a restaurant, so it needs admin.stores.manage and a step-up
 * as well. Refusing for good is POST /admin/store-applications/{uuid}/reject. Off (AGENTS_ENABLED): 404.
 */
#[Group('Admin')]
class AdminAgentPlaceController extends AdminController
{
    /**
     * Places to check
     *
     * `queue` check (default): sent by an agent, the oldest first. `unassigned`: not open yet, and the agent is blocked.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::QUEUE . '}')]
    public function index(Request $request): JsonResponse
    {
        $queue = $request->validate(['queue' => ['nullable', Rule::enum(AgentQueue::class)]], UzValidation::messages())['queue'] ?? AgentQueue::CHECK->value;

        return AgentStub::answer("admin.agent_places.{$queue}");
    }

    /**
     * One place with the facts to check
     *
     * A fact that is not `ok` is something to look at, not a refusal.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::REVIEW . '}')]
    public function show(Request $request, string $uuid): JsonResponse
    {
        return AgentStub::answer('admin.agent_place');
    }

    /**
     * A picture of the place
     *
     * `kind`: outside or stand.
     */
    #[ApiDocResponse(200, type: 'string', format: 'binary', mediaType: 'image/jpeg', description: 'The picture')]
    #[ApiDocResponse(404, 'not_found', type: AdminAgentShapes::ERROR)]
    public function photo(Request $request, string $uuid, string $kind): Response
    {
        throw AgentRefusal::notFound();
    }

    /**
     * Approve: make the restaurant
     *
     * After a call to its owner (`called`). Makes the store, its menu and its staff, hidden until the agent opens it; cash only, until a
     * bank account is given. `version`: of the place the office has looked at. `name`, `address`, `district_id` put the draft right.
     * Needs admin.stores.manage as well. Step-up required; an Idempotency-Key is honoured.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::APPROVED . '}')]
    #[ApiDocResponse(409, 'not_in_review, version_changed, duplicate (with the store), owner_phone_taken, owner_phone_employee', type: AdminAgentShapes::ERROR_DUPLICATE)]
    #[ApiDocResponse(422, 'not_called, tin_invalid', type: AdminAgentShapes::ERROR)]
    public function approve(Request $request, string $uuid): JsonResponse
    {
        $request->validate([
            'version' => 'required|integer|min:1',
            'called' => 'required|boolean',
            'tin' => 'required|string|max:20',
            'legal_name' => 'required|string|min:2|max:255',
            'owner_is_employee' => 'nullable|boolean',
            'name' => 'nullable|string|min:1|max:120',
            'address' => 'nullable|string|max:255',
            'district_id' => UzValidation::rowId(),
        ], UzValidation::messages());

        return AgentStub::answer('admin.agent_place_approved');
    }

    /**
     * Give a place back to its agent
     *
     * With the reason, which the agent reads. They put it right and send it again.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::RETURNED . '}')]
    #[ApiDocResponse(409, 'not_in_review', type: AdminAgentShapes::ERROR)]
    public function giveBack(Request $request, string $uuid): JsonResponse
    {
        $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());

        return AgentStub::answer('admin.agent_place_returned');
    }
}
