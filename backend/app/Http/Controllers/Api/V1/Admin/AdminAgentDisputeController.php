<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Agents\Enums\AgentDisputeState;
use App\Domain\Agents\Http\AdminAgentShapes;
use App\Domain\Agents\Pay\AgentDisputes;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Agentlar → To'lov, "E'tirozlar": what agents say is wrong with their pay. Read with admin.agents.view, answered with admin.agents.manage. */
#[Group('Admin')]
class AdminAgentDisputeController extends AdminController
{
    public function __construct(private readonly AgentDisputes $disputes) {}

    /**
     * Agents' disputes
     *
     * `state` open (the oldest first) or answered (the newest first); without it the open ones and then the others. 50 a page, `cursor`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::DISPUTES . '}')]
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['state' => ['nullable', Rule::enum(AgentDisputeState::class)], 'cursor' => 'nullable|string|max:500'], UzValidation::messages());

        return $this->success($this->disputes->page(AgentDisputeState::tryFrom((string) ($data['state'] ?? ''))));
    }

    /**
     * Answer a dispute
     *
     * The agent reads `answer` and is told of it by their bot. Once: 409 dispute_answered, the same answer again from the same person but for that.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::DISPUTE . '}')]
    #[ApiDocResponse(404, 'not_found', type: AdminAgentShapes::ERROR)]
    #[ApiDocResponse(409, 'dispute_answered', type: AdminAgentShapes::ERROR)]
    public function answer(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['answer' => 'required|string|min:3|max:1000'], UzValidation::messages(['answer.*' => 'Javobni yozing, 1000 belgigacha.']));

        return $this->success($this->disputes->answer($uuid, trim($data['answer']), $this->member($request)), 'Javob yuborildi.');
    }
}
