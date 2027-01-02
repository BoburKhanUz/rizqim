<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Agents\Enums\AgentPayWay;
use App\Domain\Agents\Http\AdminAgentShapes;
use App\Domain\Agents\Pay\AgentEntryPresenter;
use App\Domain\Agents\Pay\AgentPayCorrections;
use App\Domain\Agents\Pay\AgentPayoutPresenter;
use App\Domain\Agents\Pay\AgentPayouts;
use App\Domain\Agents\Pay\Models\AgentPayoutList;
use App\Http\Requests\Admin\AdminRules;
use App\Services\Idempotency\IdempotencyService;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Agentlar → To'lov: what RIZQIM's field agents earned, paid once or twice a month (docs/AGENTS.md). One person makes the list, a
 * superadmin who is another one approves it, the money is sent by hand in the bank and marked here. Reads need
 * admin.finance.view or admin.payouts.approve; every step admin.payouts.approve, a step-up and an Idempotency-Key. Off
 * (AGENTS_ENABLED): 404.
 */
#[Group('Admin')]
class AdminAgentPayController extends AdminController
{
    public function __construct(
        private readonly AgentPayouts $payouts,
        private readonly AgentPayoutPresenter $presenter,
        private readonly AgentPayCorrections $corrections,
    ) {}

    /**
     * Agents' pay
     *
     * What the next list would hold and why it cannot be made yet, the lists (newest first, 20 a page, `cursor`), and what the office has still
     * to do before everybody can be paid.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::PAY . '}')]
    public function index(Request $request): JsonResponse
    {
        $request->validate(['cursor' => 'nullable|string|max:500'], UzValidation::messages());

        return $this->success($this->presenter->tab());
    }

    /**
     * Agents' pay: one list
     *
     * With what each payout is made of: openings, floors and corrections line by line, shares by place. `approve_why_not`: why whoever asks
     * cannot approve it.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::PAY_LIST . '}')]
    #[ApiDocResponse(404, 'not_found', type: AdminAgentShapes::ERROR)]
    public function show(Request $request, string $id): JsonResponse
    {
        return $this->list($request, (int) $id);
    }

    /**
     * Make the list
     *
     * Of the last period that is over, with what earlier ones left unpaid. An agent who is owed nothing is not on it. What was earned is
     * worked out once more first, which may take minutes: list_being_made is said to whoever asks meanwhile.
     */
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::PAY_LIST . '}')]
    #[ApiDocResponse(409, 'list_exists, with its `list_id`; list_being_made', type: AdminAgentShapes::ERROR_LIST)]
    #[ApiDocResponse(422, 'payday_unset, period_open, nothing_to_pay, tax_unset', type: AdminAgentShapes::ERROR)]
    public function store(Request $request): JsonResponse
    {
        // 0: no limit
        if ((int) ini_get('max_execution_time') > 0) {
            set_time_limit(AgentPayouts::TIME_LIMIT_SECONDS);
        }

        return $this->list($request, $this->payouts->make($this->member($request)), "Ro'yxat tuzildi. Endi uni boshqa odam tasdiqlaydi.", 201);
    }

    /**
     * Approve a list
     *
     * A superadmin who neither made it nor wrote a correction in it, and whose own pay is not in it. The same person repeating it gets the same answer.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::PAY_LIST . '}')]
    #[ApiDocResponse(403, 'superadmin_only, four_eyes, own_correction, own_pay', type: AdminAgentShapes::ERROR)]
    #[ApiDocResponse(409, 'list_decided', type: AdminAgentShapes::ERROR)]
    public function approve(Request $request, string $id): JsonResponse
    {
        return $this->list($request, $this->payouts->approve((int) $id, $this->member($request)), "Ro'yxat tasdiqlandi.");
    }

    /**
     * Reject a list
     *
     * `reason` required. What is in it is free for the next list. Whoever made it may take it back this way.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::PAY_LIST . '}')]
    #[ApiDocResponse(409, 'list_decided', type: AdminAgentShapes::ERROR)]
    public function reject(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());

        return $this->list($request, $this->payouts->reject((int) $id, $this->member($request), trim($data['reason'])), "Ro'yxat rad etildi.");
    }

    /**
     * Mark an agent as paid
     *
     * After the transfer was made by hand in the bank: `payout_id` of the list, `ref` the number of the transfer (never a card number). A mark is
     * not changed; the same one again from the same person is answered the same.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::PAY_LIST . '}')]
    #[ApiDocResponse(409, 'list_not_approved, already_paid', type: AdminAgentShapes::ERROR)]
    public function paid(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'payout_id' => UzValidation::rowId(true),
            'way' => ['required', Rule::enum(AgentPayWay::class)],
            'ref' => AdminRules::transferRef(),
        ], UzValidation::messages(['way.*' => "To'lov yo'lini tanlang.", 'ref.required' => "To'lov raqamini yozing.", 'ref.not_regex' => "Karta raqamini emas, to'lov raqamini yozing.", 'ref.max' => "To'lov raqami 40 belgigacha bo'lsin."]));

        return $this->list($request, $this->payouts->pay((int) $id, (int) $data['payout_id'], $this->member($request), AgentPayWay::from($data['way']), trim($data['ref'])), "To'landi deb belgilandi.");
    }

    /**
     * Correct an agent's pay
     *
     * `amount`: whole so'm, below zero to take away. The agent reads `reason`. `place_uuid`: a place of theirs it is about; `dispute_uuid`: a
     * dispute of theirs it answers. Goes into the next list. Step-up required.
     */
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: ' . AdminAgentShapes::CORRECTED . '}')]
    #[ApiDocResponse(403, 'only_superadmin: with no other superadmin nobody could approve a list with it', type: AdminAgentShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found: the agent, a place they never held, a dispute of another', type: AdminAgentShapes::ERROR)]
    #[ApiDocResponse(409, 'no_contract', type: AdminAgentShapes::ERROR)]
    public function correct(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'regex:/^-?[1-9]\d{0,8}$/'],
            'place_uuid' => 'nullable|uuid',
            'dispute_uuid' => 'nullable|uuid',
            'reason' => 'required|string|min:3|max:300',
        ], UzValidation::messages(['amount.*' => "Summani tiyinsiz yozing. Ayirish uchun oldiga minus qo'ying.", 'reason.*' => "Sababini yozing, 300 belgigacha. Uni agent o'qiydi."]));

        $entry = $this->corrections->write((int) $id, $data, $this->member($request), $request->header(IdempotencyService::HEADER));

        return $this->success(['entry' => AgentEntryPresenter::entry($entry)], 'Tuzatish yozildi.', 201);
    }

    private function list(Request $request, AgentPayoutList|int $list, string $message = '', int $status = 200): JsonResponse
    {
        return $this->success($this->presenter->list($list, $this->member($request)), $message, $status);
    }
}
