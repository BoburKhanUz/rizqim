<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Enums\AgentContractKind;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Http\AdminAgentShapes;
use App\Domain\Agents\Pay\AgentContracts;
use App\Domain\Agents\Pay\AgentPayPage;
use App\Enums\AdminPermission;
use App\Services\Admin\AdminPermissionService;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Agentlar: one agent's contracts, and their month as they see it. The month is read with admin.agents.view, admin.finance.view or
 * admin.payouts.approve; a contract is written with admin.agents.manage and a step-up. Off (AGENTS_ENABLED): 404.
 */
#[Group('Admin')]
class AdminAgentContractController extends AdminController
{
    public function __construct(private readonly AgentPayPage $page, private readonly AdminPermissionService $permissions) {}

    /**
     * An agent's month
     *
     * `pay`: what GET /agents/pay answers them, `month` YYYY-MM (this one when it is not sent); beside it their contracts and the openings,
     * floors and corrections of the month, with what is worth a look. Without admin.agents.view the `text` and the `answer` of each dispute are null.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::AGENT_PAY . '}')]
    #[ApiDocResponse(404, 'not_found', type: AdminAgentShapes::ERROR)]
    public function month(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['month' => ['nullable', 'regex:/^20\d{2}-(0[1-9]|1[0-2])$/']], UzValidation::messages());

        return $this->success($this->page->forOffice((int) $id, $data['month'] ?? null, $this->permissions->has($this->member($request), AdminPermission::AGENTS_VIEW)));
    }

    /**
     * Type an agent's contract
     *
     * From the signed paper: an agent earns on the days it covers, `starts_on` and `ends_on` with them, also on days gone by. `ends_on` null: no
     * end. Step-up required. Answers all their contracts, the newest first.
     */
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::CONTRACTS . '}')]
    #[ApiDocResponse(409, 'contract_overlap; blocked: days after the one the agent was blocked on', type: AdminAgentShapes::ERROR)]
    public function store(Request $request, string $id): JsonResponse
    {
        return $this->answer(fn () => AgentContracts::add((int) $id, $this->contract($request), $this->member($request)), "Shartnoma qo'shildi.", 201);
    }

    /**
     * Change a contract
     *
     * All of it is sent. `cancel` true: not one day of it counts, whatever `ends_on` says. Kind and number stay once something was paid by it,
     * and nothing may be left outside its days that was earned in them: 409 contract_earned. Step-up required.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::CONTRACTS . '}')]
    #[ApiDocResponse(409, 'contract_overlap, contract_earned, blocked', type: AdminAgentShapes::ERROR)]
    public function update(Request $request, string $id, string $contract): JsonResponse
    {
        return $this->answer(fn () => AgentContracts::change((int) $id, (int) $contract, $this->contract($request), $this->member($request)), 'Shartnoma saqlandi.');
    }

    /**
     * @param  \Closure(): list<array<string, mixed>>  $write
     */
    private function answer(\Closure $write, string $message, int $status = 200): JsonResponse
    {
        try {
            return $this->success(['contracts' => $write()], $message, $status);
        } catch (AgentRefusal $refusal) {
            // The sentence of this word is for the agent
            return $refusal->reason === AgentReason::BLOCKED ? $this->refuse("Agent bloklangan: shartnoma u bloklangan kundan keyingi kunlarni qamrab olmaydi.", $refusal->reason->value, 409) : throw $refusal;
        }
    }

    /**
     * @return array{kind: string, number: string, starts_on: string, ends_on?: string|null, cancel?: bool|null}
     */
    private function contract(Request $request): array
    {
        return $request->validate([
            'kind' => ['required', Rule::enum(AgentContractKind::class)],
            'number' => 'required|string|max:40',
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'cancel' => 'nullable|boolean',
        ], UzValidation::messages([
            'kind.*' => 'Shartnoma turini tanlang.', 'number.*' => 'Shartnoma raqamini yozing, 40 belgigacha.', 'starts_on.*' => "Shartnoma boshlangan kunni tanlang.",
            'ends_on.after_or_equal' => "Shartnoma tugaydigan kun boshlangan kundan oldin bo'lmaydi.",
        ]));
    }
}
