<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Fleet\Enums\FleetPayoutState;
use App\Domain\Fleet\Models\FleetPayoutList;
use App\Domain\Fleet\Payouts\FleetPayoutPresenter;
use App\Domain\Fleet\Payouts\FleetPayouts;
use App\Http\Requests\Admin\AdminRules;
use App\Services\Admin\AdminAudit;
use App\Services\Finance\Payouts\PayoutException;
use App\Support\Money;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * PHASE8 2D: Yetkazish → To'lovlar: what RIZQIM's couriers earned, paid once a week (App\Domain\Fleet\Payouts\FleetPayouts). Reads
 * need admin.finance.view or admin.payouts.approve; every step admin.payouts.approve, a step-up and an Idempotency-Key. Reachable
 * with FLEET_ENABLED off while anything was ever earned.
 */
#[Group('Admin')]
class AdminDeliveryPayoutController extends AdminController
{
    private const ERROR = 'array{success: false, message: string, code: string, data: array{reason: string}}';

    /** @var array{state: string} what a list is before it is decided */
    private const WAITING = ['state' => FleetPayoutState::PENDING->value];

    public function __construct(
        private readonly FleetPayouts $payouts,
        private readonly FleetPayoutPresenter $presenter,
    ) {}

    /**
     * Courier payouts: the lists
     *
     * Newest first, 20 a page (`cursor`). `next`: what the list of the week before would hold now; `made`: that week has its list.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{next: array{period_from: string, period_to: string, couriers: int, amount: string, made: bool}, data: list<' . FleetPayoutPresenter::ROW . '>, next_cursor: string|null}}')]
    public function index(Request $request): JsonResponse
    {
        $request->validate(['cursor' => 'nullable|string|max:500'], UzValidation::messages());
        $page = FleetPayoutList::query()->with(['maker:id,name', 'payouts:id,list_id,amount,paid_at'])->orderByDesc('id')->cursorPaginate(20);

        return $this->success([
            'next' => $this->payouts->next(),
            'data' => $this->presenter->rows($page->getCollection()),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    /**
     * Courier payouts: one list
     *
     * A row a courier. `can_approve`: false for whoever made it.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . FleetPayoutPresenter::CARD . '}')]
    #[ApiDocResponse(404, 'No such list (not_found)', type: self::ERROR)]
    public function show(Request $request, int $id): JsonResponse
    {
        $list = FleetPayoutList::query()->find($id);

        return $list === null ? $this->refuse("Ro'yxat topilmadi.", 'not_found', 404) : $this->answer($request, $list);
    }

    /**
     * Make the week's list
     *
     * Of the week before (Monday to Sunday, Tashkent), with what older weeks left unpaid. A courier who is owed nothing is not on it.
     * One list a week: 409 `list_exists` with `list_id`; 422 `nothing_to_pay`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . FleetPayoutPresenter::CARD . '}')]
    #[ApiDocResponse(409, 'The week has its list (list_exists)', type: 'array{success: false, message: string, code: string, data: array{reason: string, list_id: int}}')]
    #[ApiDocResponse(422, 'Nobody is owed anything (nothing_to_pay)', type: self::ERROR)]
    public function store(Request $request): JsonResponse
    {
        return $this->step($request, fn () => ['list' => $this->payouts->make($this->member($request)), 'replayed' => false], [], "Ro'yxat tuzildi. Endi uni boshqa xodim tasdiqlashi kerak.");
    }

    /**
     * Approve a list
     *
     * Another person than the one who made it, always (403 `four_eyes`, a superadmin too). A decided list: 409 `list_decided`; the same
     * person repeating it gets the same answer.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . FleetPayoutPresenter::CARD . '}')]
    #[ApiDocResponse(403, 'Made by the same person (four_eyes) or step-up needed (reauth_required)', type: self::ERROR)]
    #[ApiDocResponse(409, 'Decided already (list_decided)', type: self::ERROR)]
    public function approve(Request $request, int $id): JsonResponse
    {
        return $this->step($request, fn () => $this->payouts->approve($id, $this->member($request)), self::WAITING, "Ro'yxat tasdiqlandi.");
    }

    /**
     * Reject a list
     *
     * `reason` required. Its earnings are free for the next list. Whoever made it may take it back this way.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . FleetPayoutPresenter::CARD . '}')]
    #[ApiDocResponse(409, 'Decided already (list_decided)', type: self::ERROR)]
    public function reject(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());

        return $this->step($request, fn () => $this->payouts->reject($id, $this->member($request), $data['reason']), self::WAITING, "Ro'yxat rad etildi.");
    }

    /**
     * Mark a courier as paid
     *
     * After the transfer was made by hand in the bank: `way` card or bank, `ref` the number of the transfer (never a card number).
     * 409 `not_approved`, 409 `already_paid`: a mark is not changed.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . FleetPayoutPresenter::CARD . '}')]
    #[ApiDocResponse(409, 'The list is not approved (not_approved), or paid already (already_paid)', type: self::ERROR)]
    public function paid(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'courier_id' => 'required|integer|min:1|max:999999999999999999',
            'way' => ['required', Rule::in(FleetPayouts::WAYS)],
            // 16 digits in a row, with or without blanks: a card, which has no business here
            'ref' => ['required', 'string', 'max:40', 'not_regex:/(?:\d[ -]?){16}/'],
        ], UzValidation::messages(['ref.required' => "To'lov raqamini yozing.", 'ref.not_regex' => "Karta raqamini emas, to'lov raqamini yozing.", 'ref.max' => "To'lov raqami 40 belgigacha bo'lsin."]));

        return $this->step($request, function () use ($request, $id, $data) {
            $result = $this->payouts->pay($id, (int) $data['courier_id'], $this->member($request), $data['way'], trim($data['ref']));
            AdminAudit::for($request)->changes(['paid' => false], ['paid' => true])
                ->meta(['courier_id' => $result['payout']->courier_id, 'amount' => $result['payout']->amount, 'way' => $data['way'], 'ref' => trim($data['ref'])]);

            return $result;
        }, null, "To'langan deb belgilandi.");
    }

    /**
     * @param  \Closure(): array{list: FleetPayoutList, replayed: bool}  $step
     * @param  array{state?: string}|null  $before  of the list; null: the step has recorded its own change
     */
    private function step(Request $request, \Closure $step, ?array $before, string $message): JsonResponse
    {
        try {
            ['list' => $list, 'replayed' => $replayed] = $step();
        } catch (PayoutException $e) {
            return $this->refuse($e->getMessage(), $e->reason, $e->status, $e->data);
        }
        $audit = AdminAudit::for($request)->subject($list);
        if ($replayed) {
            $audit->skip();
        } else {
            $audit->meta(['period_from' => $list->period_from, 'period_to' => $list->period_to]);
            if ($before !== null) {
                $audit->changes($before, ['state' => $list->state->value])->meta(['amount' => Money::sum(...$list->payouts->pluck('amount'))->toString(), 'couriers' => $list->payouts->count()]);
            }
        }

        return $this->answer($request, $list, $message);
    }

    private function answer(Request $request, FleetPayoutList $list, string $message = ''): JsonResponse
    {
        return $this->success($this->presenter->card($list, $this->member($request)), $message);
    }
}
