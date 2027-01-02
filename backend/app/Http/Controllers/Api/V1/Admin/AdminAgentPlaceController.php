<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Agents\Enums\AgentPhoto;
use App\Domain\Agents\Enums\AgentQueue;
use App\Domain\Agents\Http\AdminAgentShapes;
use App\Domain\Agents\Review\PlaceApproval;
use App\Domain\Agents\Review\PlaceReview;
use App\Http\Requests\Admin\AdminRules;
use App\Services\Admin\AdminAudit;
use App\Services\Admin\Stores\StoreAdminException;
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
    public function __construct(
        private readonly PlaceReview $review,
        private readonly PlaceApproval $approval,
    ) {}

    /**
     * Places to check
     *
     * `queue` check (default): sent by an agent, the oldest first. `unassigned`: not open yet, and the agent is blocked.
     * At most 200 places; `counts` are of all.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::QUEUE . '}')]
    public function index(Request $request): JsonResponse
    {
        $queue = $request->validate(['queue' => ['nullable', Rule::enum(AgentQueue::class)]], UzValidation::messages())['queue'] ?? AgentQueue::CHECK->value;

        return $this->success($this->review->queue(AgentQueue::from($queue)));
    }

    /**
     * One place with the facts to check
     *
     * A fact that is not `ok` is something to look at, not a refusal.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::REVIEW . '}')]
    public function show(Request $request, string $uuid): JsonResponse
    {
        return $this->success($this->review->show($uuid, $this->member($request)));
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
        return response($this->review->photo($uuid, AgentPhoto::from($kind)), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Approve: make the restaurant
     *
     * After a call to its owner (`called`). Makes the store, its menu and its staff, hidden until the agent opens it; cash only, until a
     * bank account is given. `version`: of the place the office has looked at. `name`, `address`, `district_id` put the draft right.
     * Needs admin.stores.manage as well. Step-up required; an Idempotency-Key is honoured.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::APPROVED . '}')]
    #[ApiDocResponse(409, 'not_in_review, version_changed, duplicate (with the store), owner_phone_taken, owner_phone_employee, agent_phone', type: AdminAgentShapes::ERROR_DUPLICATE)]
    #[ApiDocResponse(422, 'not_called, tin_invalid, incomplete', type: AdminAgentShapes::ERROR)]
    public function approve(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'version' => 'required|integer|min:1',
            'called' => 'required|boolean',
            'tin' => 'required|string|max:20',
            'legal_name' => 'required|string|min:2|max:255',
            'owner_is_employee' => 'nullable|boolean',
            'name' => 'nullable|string|min:1|max:120',
            'address' => 'nullable|string|max:255',
            'district_id' => [...UzValidation::rowId(), Rule::exists('districts', 'id')],
        ], UzValidation::messages());

        try {
            ['place' => $place, 'store' => $store, 'link_sent' => $sent] = $this->approval->approve($uuid, [...$data, 'version' => (int) $data['version'], 'called' => (bool) $data['called']], $this->member($request));
        } catch (StoreAdminException $e) {
            return $this->refuse($e->getMessage(), $e->reason, $e->status, $e->data);
        }
        AdminAudit::for($request)->subject($place->application)->store((int) $store->id)->changes(['store_id' => null], ['store_id' => (int) $store->id])->meta(['store_name' => $store->name]);

        return $this->success(['store_id' => (int) $store->id, 'step' => $place->step()->value], 'Joy tasdiqlandi. Agent endi uni ochishi mumkin.'
            . ($sent ? '' : " Restoran egasiga havola SMS bilan ketmadi: uni restoran sahifasidan qayta yuboring."));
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
        $data = $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());

        try {
            $place = $this->approval->giveBack($uuid, $data['reason'], $this->member($request));
        } catch (StoreAdminException $e) {
            return $this->refuse($e->getMessage(), $e->reason, $e->status, $e->data);
        }
        AdminAudit::for($request)->subject($place->application);

        return $this->success(['step' => $place->step()->value], 'Joy agentga qaytarildi.');
    }
}
