<?php

namespace App\Http\Controllers\Api\V1\Management\Stock;

use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Stock\Control\CountVariance;
use App\Domain\Pos\Stock\Control\CountView;
use App\Domain\Pos\Stock\Control\StockCounts;
use App\Domain\Pos\Stock\StockView;
use App\Enums\Permission;
use App\Enums\RecipeUnit;
use App\Enums\StockCountStatus;
use App\Enums\UserRole;
use App\Models\StockCount;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A3 (nazorat, docs/STOCK.md): the stock count ("sanoq") of a branch. A count is a document: draft → submitted →
 * posted (or cancelled). Typing and submitting change nothing in the store room's books; only the approval (post)
 * does, as `adjust` movements. One open count per branch. The web panel and the Mini App login only.
 *
 * Who: opening, typing, submitting and cancelling one's own draft need stock.count (the owner may grant it to any
 * role), or the approver's stock.adjust. Sending back, cancelling somebody else's or a submitted count, the review,
 * the approval and the variance report are the APPROVER's: the owner or a manager holding stock.adjust (role and
 * permission both; stock.adjust on any other role counts for nothing, here and on the counters' pages). Lines are
 * typed by the count's opener and by the owner only: an approver who did not open the count corrects it by sending
 * it back with a reason (403 `not_own_draft`), and does not send somebody else's draft in. A manager does not approve a count they had a hand in (opened, sent
 * in, or typed a line of: 403 `own_count`); the owner does.
 *
 * The count is BLIND: somebody who only counts is given the header, the state and the typed quantities. No expected
 * quantity, no difference, no balance and no so'm is in any answer to them, an error or a retry included; the
 * `differing_lines` key of a header is absent for them. So'm figures (the variance report's `variance_amount` and
 * `totals`) are present only for the owner or a manager who holds costs.view or costs.manage.
 *
 * Quantities are decimal STRINGS in the ingredient's base unit (kg, l, piece) with six decimals.
 */
#[Group('Owner: stock', "Ombor daftari: qoldiq, harakatlar, kirim (A2).")]
class StockCountController extends StockController
{
    /**
     * Sanoqlar: the counts of a branch
     *
     * Newest first, cursor pages (`cursor` from `next_cursor`, `per_page` 1–200, default 50). `status`: draft |
     * submitted | posted | cancelled. Headers only: `uuid`, `branch_id`, `branch_name`, `status`, `status_label`,
     * `note`, `lines_count`, `created_at`, `created_by` ({id, name}), `submitted_at`, `submitted_by`, `counted_at`
     * (the instant the count refers to: the server's clock at the submit), `posted_at`, `posted_by`, `cancelled_at`,
     * `cancelled_by`, `cancel_reason`, `reopen_reason` (why the approver sent it back). For an approver also
     * `differing_lines` (of a posted count: the lines whose count differed from the books; null before).
     * `next_cursor` is also repeated at the top level as `meta.next_cursor`. Somebody who only counts (no
     * approver's stock.adjust) is listed the counts they opened themselves, nobody else's.
     */
    #[QueryParameter('branch_id', description: 'The branch (a branch-bound caller: their own).', type: 'int', required: false)]
    #[QueryParameter('status', description: 'draft | submitted | posted | cancelled.', type: 'string', required: false)]
    #[QueryParameter('cursor', description: 'next_cursor of the previous page.', type: 'string', required: false)]
    #[QueryParameter('per_page', description: '1–200, default 50.', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{branch_id: int, counts: list<' . StockShapes::COUNT . '>, next_cursor: string|null}, meta: array{next_cursor: string|null}}')]
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => 'nullable|integer|min:1',
            'status' => ['nullable', 'string', Rule::enum(StockCountStatus::class)],
            'cursor' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:200',
        ]);
        $branch = $this->branch($request, $this->countPermission($request));

        $approves = $this->approves($request, $branch);
        $page = app(CountView::class)->list($this->storeId($request), (int) $branch->id, $approves, [
            // Somebody who only counts is shown the counts they opened, nobody else's
            'opened_by' => $approves ? null : (int) $this->actor($request)->id,
            'status' => $data['status'] ?? null,
            'cursor' => isset($data['cursor']) ? (int) $data['cursor'] : null,
            'per_page' => isset($data['per_page']) ? (int) $data['per_page'] : null,
        ]);

        return response()->json([
            'success' => true,
            'message' => '',
            'data' => ['branch_id' => (int) $branch->id] + $page,
            'meta' => ['next_cursor' => $page['next_cursor']],
        ]);
    }

    /**
     * Yangi sanoq: open a count
     *
     * Opens a draft for the branch; `note` is optional. A branch has ONE open count: while it has a draft or a
     * submitted one the answer is 409 `count_open` with `data.uuid` (and `data.status`) of that count. For a caller
     * who does not approve and did not open that count the 409 carries the reason only (no `uuid`, no `status`); so
     * does a retry with the key of a count such a caller may not read.
     *
     * The key (`Idempotency-Key` header, or `idempotency_key` in the body) is a new UUID per count and the same one
     * on a retry: a retry answers the first count (200, `replayed` true) and writes nothing. Without one: 428. 409
     * `idempotency_key_reused`: the key opened another branch's count.
     */
    #[HeaderParameter('Idempotency-Key', description: 'A new UUID per count, the same one when retrying it (or `idempotency_key` in the body). 428 without either.', type: 'string', required: false)]
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: array{replayed: bool, count: ' . StockShapes::COUNT . '}}')]
    #[ApiDocResponse(200, description: 'A retry with a key already used: the first count, nothing written.', type: 'array{success: true, message: string, data: array{replayed: bool, count: ' . StockShapes::COUNT . '}}')]
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => 'nullable|integer|min:1',
            'idempotency_key' => 'nullable|uuid',
            'note' => 'nullable|string|max:255',
        ]);
        $key = $this->idempotencyKey($request, $data['idempotency_key'] ?? null, StockShapes::COUNT_KEY_REQUIRED);
        $branch = $this->branch($request, $this->countPermission($request));

        $actor = $this->actor($request);
        try {
            $result = app(StockCounts::class)->open($branch, $data['note'] ?? null, $key, $actor);
        } catch (PosActionException $e) {
            // Somebody else's open count is not named to a caller who could not open it (it is 404 for them)
            if ($e->reason !== 'count_open' || $this->approves($request, $branch) || $this->opened($e->context['uuid'] ?? null, $actor->id)) {
                throw $e;
            }
            throw self::openElsewhere();
        }
        // The key of a count the caller may not read (somebody else's, and they do not approve) answers no header
        if ($result['replayed'] && !$this->approves($request, $branch) && (int) $result['count']->created_by !== (int) $actor->id) {
            throw self::openElsewhere();
        }

        return $this->success(
            ['replayed' => $result['replayed'], 'count' => app(CountView::class)->header($result['count'], $this->approves($request, $branch))],
            $result['replayed'] ? 'Bu sanoq avval ochilgan.' : 'Sanoq ochildi.',
            $result['replayed'] ? 200 : 201,
        );
    }

    /**
     * One count
     *
     * `count` (the header of GET /owner/stock/counts), `lines[]` (what was typed, by name: `ingredient_id`, `name`,
     * `base_unit`, `quantity` in the base unit) and `ingredients[]` (the pick list: every active raw ingredient with
     * a base unit: `id`, `name`, `base_unit`). No balance and no expected quantity, for anybody: the entry page is
     * blind. Another store's count: 404; another branch's for a branch-bound caller: 403. For somebody who only
     * counts, a count somebody else opened is 404 as well, in any state (here and on lines, submit and cancel).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{count: ' . StockShapes::COUNT . ', lines: list<' . StockShapes::COUNT_LINE . '>, ingredients: list<' . StockShapes::COUNT_INGREDIENT . '>}}')]
    public function show(Request $request, string $uuid): JsonResponse
    {
        $count = $this->count($request, $uuid);

        return $this->success(app(CountView::class)->detail($count, $this->approves($request, $count)));
    }

    /**
     * Type lines into a draft
     *
     * `lines[]` (at most 500 a call): `ingredient_id` (a raw, active ingredient with a base unit), `quantity` (a
     * decimal string, 0 or above: a count of nothing is a count; null: take the line out) and `unit` (g | kg | ml |
     * l | piece, of the ingredient's family; converted to the base unit, at most 6 decimals and 100 000 base units).
     * Each line replaces the count's line of that ingredient; ingredients not named are left as they are, so the page
     * saves row by row. A draft only: 409 `count_changed` otherwise. 422: `lines`, `lines.N.ingredient_id`,
     * `lines.N.quantity`, `lines.N.unit`. Answers `count` and `lines` as GET /owner/stock/counts/{uuid}.
     *
     * Only whoever opened the count and the owner type its lines: 403 `not_own_draft` for an approver who did not
     * open it (they send it back with a reason: POST .../reopen). Every change is written to the audit log.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{count: ' . StockShapes::COUNT . ', lines: list<' . StockShapes::COUNT_LINE . '>}}')]
    public function lines(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate([
            'lines' => 'required|array|min:1|max:' . StockCounts::MAX_LINES,
            'lines.*.ingredient_id' => 'required|integer|min:1',
            'lines.*.quantity' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,6})?$/'],
            'lines.*.unit' => ['nullable', 'string', Rule::enum(RecipeUnit::class)],
        ], [
            'lines.required' => 'Kamida bitta masalliq kiriting.',
            'lines.max' => "Bir martada ko'pi bilan " . StockCounts::MAX_LINES . " ta qator yuboriladi.",
            'lines.*.quantity.regex' => "Miqdor 0 yoki undan katta son bo'lsin (ko'pi bilan 6 xona kasr).",
        ]);
        $count = $this->count($request, $uuid);

        $lines = [];
        foreach ($data['lines'] as $line) {
            $lines[] = [
                'ingredient_id' => (int) $line['ingredient_id'],
                'quantity' => isset($line['quantity']) && $line['quantity'] !== '' ? (string) $line['quantity'] : null,
                'unit' => isset($line['unit']) ? (string) $line['unit'] : null,
            ];
        }
        $count = app(StockCounts::class)->setLines($count, $lines, $this->actor($request));
        $view = app(CountView::class);

        return $this->success(['count' => $view->header($count, $this->approves($request, $count)), 'lines' => $view->lines($count)], 'Saqlandi.');
    }

    /**
     * Yuborish: submit a count for approval
     *
     * The count's instant (`counted_at`) becomes the server's clock now: the approval compares the typed quantities
     * with what the books held at that instant, so what is sold or received afterwards stays applied. Nothing is
     * posted. Needs at least one line (422 `lines`). A count already submitted is answered as it is; 409
     * `count_changed` for a posted or cancelled one.
     *
     * Only whoever opened the count and the owner send it in: 403 `not_own_draft` for an approver who did not open
     * it (somebody who only counts and did not open it: 404, as everywhere).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{count: ' . StockShapes::COUNT . '}}')]
    public function submit(Request $request, string $uuid): JsonResponse
    {
        $count = $this->count($request, $uuid);
        $count = app(StockCounts::class)->submit($count, $this->actor($request));

        return $this->success(['count' => app(CountView::class)->header($count, $this->approves($request, $count))], 'Sanoq tasdiqlashga yuborildi.');
    }

    /**
     * Qaytarish: send a submitted count back
     *
     * The approver sends the count back to its draft with a `reason` the counter is shown (`reopen_reason`); the
     * count's instant is forgotten and the next submit sets a new one. The owner or a manager with stock.adjust.
     * 409 `count_changed` unless the count is submitted.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{count: ' . StockShapes::COUNT . '}}')]
    public function reopen(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['reason' => 'required|string|min:2|max:255'], ['reason.required' => 'Qaytarish sababini yozing.']);
        $count = $this->approverCount($request, $uuid);
        $count = app(StockCounts::class)->reopen($count, (string) $data['reason'], $this->actor($request));

        return $this->success(['count' => app(CountView::class)->header($count, true)], 'Sanoq qaytarildi.');
    }

    /**
     * Bekor qilish: cancel a count
     *
     * `reason` is required. An approver (the owner or a manager with stock.adjust) cancels any draft or submitted
     * count of the branch. Somebody who only counts cancels a DRAFT they opened themselves; their own count in
     * another state is 403 `not_own_draft`, somebody else's is 404. A count already cancelled is answered as it is
     * (one's own too: a retry is safe); 409 `count_changed` for a posted one.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{count: ' . StockShapes::COUNT . '}}')]
    public function cancel(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['reason' => 'required|string|min:2|max:255'], ['reason.required' => 'Bekor qilish sababini yozing.']);
        $count = $this->count($request, $uuid);
        $user = $this->actor($request);
        $approves = $this->approves($request, $count);
        if (!$approves) {
            // Whoever reached the count (count() checked the permission and the branch) cancels a draft they opened
            // (or one already cancelled: the retry is answered the count as it is, nothing is written)
            $own = (int) $count->created_by === (int) $user->id && in_array($count->status, [StockCountStatus::DRAFT, StockCountStatus::CANCELLED], true);
            if (!$own) {
                throw new HttpResponseException($this->error("Faqat o'zingiz ochgan qoralama sanoqni bekor qila olasiz.", ['reason' => 'not_own_draft'], 403));
            }
        }
        $count = app(StockCounts::class)->cancel($count, (string) $data['reason'], $user);

        return $this->success(['count' => app(CountView::class)->header($count, $approves)], 'Sanoq bekor qilindi.');
    }

    /**
     * Tekshirish: what approving would do
     *
     * The approver's page of a submitted count: `lines[]` by name with `counted`, `expected` (what the books held at
     * `counted_at`: the balance now minus everything that happened after it; computed now, after the sales paid
     * since the last five-minute sweep are deducted, so it moves while late sales arrive), `difference` (counted − expected: what the approval will post) and `entered_by` ({id, name}:
     * who set the line's figure). `after_count`: the
     * `receipts[]` and `writeoffs[]` of the branch entered with a time after the count (`uuid`, `occurred_at`,
     * `lines[]`): goods that were already on the shelf when it was counted are counted twice, so send the count back
     * or void them. Of a posted count: the frozen figures. Quantities only. The owner or a manager with stock.adjust.
     * 409 `count_changed` for a draft or a cancelled count.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{count: ' . StockShapes::COUNT . ', lines: list<' . StockShapes::COUNT_REVIEW_LINE . '>, after_count: array{receipts: list<' . StockShapes::COUNT_AFTER_ENTRY . '>, writeoffs: list<' . StockShapes::COUNT_AFTER_ENTRY . '>}}}')]
    public function review(Request $request, string $uuid): JsonResponse
    {
        return $this->success(app(CountView::class)->review($this->approverCount($request, $uuid)));
    }

    /**
     * Tasdiqlash: approve (post) a count
     *
     * Posts an `adjust` movement for every line whose count differs from what the books held at `counted_at` and
     * freezes the count. The sales paid since the last five-minute sweep are deducted first, so a sale from just
     * before the count is not taken twice. The owner or a manager with stock.adjust; 403 `own_count`: a manager does not approve a
     * count they opened, sent in or typed a line of (the owner does). Safe to repeat: a count already posted answers 200 with
     * `already` true and writes nothing (an Idempotency-Key is accepted and not needed). 409 `count_changed`: the
     * count is not submitted (sent back or cancelled meanwhile); 409 `stock_busy`: the ledger is busy, try again.
     */
    #[HeaderParameter('Idempotency-Key', description: 'Optional: the approval is safe to repeat without it.', type: 'string', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{already: bool, count: ' . StockShapes::COUNT . '}}')]
    public function post(Request $request, string $uuid): JsonResponse
    {
        $count = $this->approverCount($request, $uuid);
        $result = app(StockCounts::class)->post($count, $this->actor($request));

        return $this->success(
            ['already' => $result['already'], 'count' => app(CountView::class)->header($result['count'], true)],
            $result['already'] ? 'Bu sanoq avval tasdiqlangan.' : 'Sanoq tasdiqlandi.',
        );
    }

    /**
     * Farq hisoboti: the variance of a posted count
     *
     * Per ingredient, between the previous posted count of that ingredient (C0) and this one (C1), over the
     * movements that happened in between: `opening` (the previous count), `receipts`, `theoretical` (what recipes
     * say was used: sales and qozons, less returns), `waste` (write-offs and cooked voids), `closing` (this count),
     * `actual_usage` = opening + receipts − closing, `variance` = actual_usage − theoretical − waste (above zero:
     * "kamomad", more left the shelf than is explained; below: "ortiqcha"), `variance_percent` (of theoretical, one
     * decimal; null unless theoretical is above zero). Also `expected`, `counted`, `difference` (the frozen figures
     * of the approval) and the flags `first_count` (no previous count: only those three figures, the rest null),
     * `negative_before` (the books were below zero: a stock-in was probably never entered), `no_receipts` (a surplus
     * without any receipt in the period) and `late_postings` (movements of the period posted after the approval: an
     * offline till). Computed when read. With a cost permission (`sees_money`) also `variance_amount` per row
     * (variance × the unit cost frozen at the approval; null without a price) and `totals`: `shortage_amount` and
     * `surplus_amount`, each on its own, both positive, with `shortage_amount_partial` / `surplus_amount_partial`
     * (true when that total lacks a row whose line had no price: show it as "≈ qisman"). The owner or a manager
     * with stock.adjust. 409 `count_changed` unless the count is posted.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{count: ' . StockShapes::COUNT . ', sees_money: bool, rows: list<' . StockShapes::VARIANCE_ROW . '>, totals?: ' . StockShapes::VARIANCE_TOTALS . '}}')]
    public function variance(Request $request, string $uuid): JsonResponse
    {
        $count = $this->approverCount($request, $uuid);
        $money = app(StockView::class)->seesMoney($request->user());
        $report = app(CountVariance::class)->of($count, $money);

        return $this->success(['count' => app(CountView::class)->header($count, true), 'sees_money' => $money] + $report);
    }

    /**
     * The permission the caller is on the count pages with. The route let them in with one of the two, but
     * stock.adjust counts only for an approver's role (the owner, a manager), as in approves(): a stray override
     * row on a floor role opens no count page, so such a caller is asked for stock.count like anybody of the floor.
     */
    private function countPermission(Request $request): Permission
    {
        $user = $this->actor($request);
        if ($this->permissions->has($user, Permission::STOCK_COUNT) || !in_array($user->role, [UserRole::OWNER, UserRole::MANAGER], true)) {
            return Permission::STOCK_COUNT;
        }

        return Permission::STOCK_ADJUST;
    }

    /** 409 `count_open` that names nothing of the open count: for a caller who may not read it. */
    private static function openElsewhere(): PosActionException
    {
        return PosActionException::conflict('count_open', "Bu filialda ochiq sanoq bor. Uni menejer ochib ko'ra oladi.");
    }

    /**
     * The store's count (another store's: 404) in a branch the caller may count in (403 otherwise). For a caller who
     * does not approve, only a count they opened themselves: anybody else's is 404, exactly like one that does not
     * exist (a posted count's typed quantity is the balance of that instant).
     */
    private function count(Request $request, string $uuid): StockCount
    {
        $count = StockCount::where('store_id', $this->storeId($request))->where('uuid', $uuid)->first();
        if (!$count instanceof StockCount) {
            throw new HttpResponseException($this->error('Sanoq topilmadi.', [], 404));
        }
        if (!$this->approves($request, $count) && (int) $count->created_by !== (int) $this->actor($request)->id) {
            throw new HttpResponseException($this->error('Sanoq topilmadi.', [], 404));
        }
        $this->authorizeFor($request, $this->countPermission($request), $count);

        return $count;
    }

    /** Whether the count named was opened by this user. */
    private function opened(mixed $uuid, int $userId): bool
    {
        return is_string($uuid) && StockCount::where('uuid', $uuid)->where('created_by', $userId)->exists();
    }

    /**
     * The same for an approver's action: stock.adjust on the count's branch, held by the owner or a manager.
     */
    private function approverCount(Request $request, string $uuid): StockCount
    {
        $count = StockCount::where('store_id', $this->storeId($request))->where('uuid', $uuid)->first();
        if (!$count instanceof StockCount) {
            throw new HttpResponseException($this->error('Sanoq topilmadi.', [], 404));
        }
        if (!$this->approves($request, $count)) {
            throw new HttpResponseException($this->error('Ruxsat etilmagan', [], 403));
        }

        return $count;
    }
}
