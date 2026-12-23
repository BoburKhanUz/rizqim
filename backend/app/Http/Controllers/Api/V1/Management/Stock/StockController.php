<?php

namespace App\Http\Controllers\Api\V1\Management\Stock;

use App\Domain\Pos\Stock\StockView;
use App\Enums\Permission;
use App\Enums\StockMovementKind;
use App\Http\Controllers\Api\V1\Management\ManagementController;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A2 (ombor daftari, docs/STOCK.md): what a branch has of each raw ingredient and the movements behind it. On every
 * plan and in every format (no module). Reading: stock.view or stock.manage, which the owner may grant to any role
 * (a cook, a cashier); the web panel and the Mini App login only, never a PIN session of a till. Always one branch:
 * `branch_id` (a caller bound to a branch: their own; another branch of the store: 403; another store's: 404).
 *
 * Quantities are in the ingredient's base unit (kg, l, piece) as decimal STRINGS with six decimals, signed; a balance
 * may be negative (sold without stock-in), which is shown and never blocks anything. So'm figures are present only
 * for the owner or a manager who holds costs.view or costs.manage: for anybody else those keys are absent.
 */
#[Group('Owner: stock', "Ombor daftari: qoldiq, harakatlar, kirim (A2).")]
class StockController extends ManagementController
{
    /**
     * Qoldiq: balances of a branch
     *
     * `balances[]`: every active raw ingredient with a base unit, and any other one the branch's ledger holds, by
     * name: `ingredient_id`, `name`, `base_unit` (kg | l | piece), `archived`, `quantity` (6 decimals, may be
     * negative), `negative`, `moved` (false: never moved here, quantity 0), `last_in_at`, `last_movement_at`. With a
     * cost permission also `avg_cost` (so'm per base unit, 4 decimals; null: not priced yet) and `value` (quantity x
     * average, 2 decimals; a minus is worth 0; null without an average). `summary`: `count`, `negative`, and with a
     * cost permission `value` (the sum) and `unpriced` (ingredients on the shelf without an average).
     *
     * A3 ("kam qoldi"): each row also has `min_quantity` (the branch's threshold in the base unit, null: none set;
     * PUT /owner/stock/thresholds), `low` (a threshold is set and quantity <= it; no balance counts as 0) and
     * `days_left` (a hint: for how many days what is held lasts at the last 7 days' use, one decimal; null when
     * nothing is held or nothing was used). `low` 1: the low ones only. `meta.low_count`: how many of the listed
     * ingredients are low, whatever the `low` filter. Evaluated when read: stock leaves the ledger a few
     * minutes after the payment, so this is never real time.
     */
    #[QueryParameter('branch_id', description: 'The branch (a branch-bound caller: their own).', type: 'int', required: false)]
    #[QueryParameter('only', description: 'negative: below zero only; moved: only those the ledger holds.', type: 'string', required: false)]
    #[QueryParameter('search', description: 'Part of the name.', type: 'string', required: false)]
    #[QueryParameter('low', description: '1: only the ingredients at or below their threshold.', type: 'bool', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{branch_id: int, sees_money: bool, balances: list<' . StockShapes::BALANCE . '>, summary: ' . StockShapes::BALANCE_SUMMARY . '}, meta: array{low_count: int}}')]
    public function balances(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => 'nullable|integer|min:1',
            'only' => 'nullable|string|in:negative,moved',
            'search' => 'nullable|string|max:120',
            'low' => 'nullable|boolean',
        ]);
        $branch = $this->stockBranch($request);
        $view = app(StockView::class);
        $money = $view->seesMoney($request->user());
        $page = $view->balances($this->storeId($request), (int) $branch->id, $money, [
            'only' => $data['only'] ?? null,
            'search' => $data['search'] ?? null,
            'low' => filter_var($data['low'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ]);

        return response()->json([
            'success' => true,
            'message' => '',
            'data' => ['branch_id' => (int) $branch->id, 'sees_money' => $money, 'balances' => $page['balances'], 'summary' => $page['summary']],
            'meta' => ['low_count' => $page['low_count']],
        ]);
    }

    /**
     * Harakatlar: the ledger of a branch
     *
     * Newest first, cursor pages (`cursor` from `next_cursor`, `per_page` 1–200, default 50). `ingredient_id`: one
     * ingredient's history; `kind`: in | sale | batch_open | return | adjust | waste; `from` / `to`: days of the
     * store's time zone by the posting time, at most 93 days apart. Each row: `id`, `ingredient_id`,
     * `ingredient_name`, `base_unit`, `kind`, `kind_label`, `quantity` (signed: + in, − out), `quantity_after` (the
     * balance after it), `occurred_at` (the sale, the qozon's start, the receipt), `posted_at`, `source_type`
     * (order_item | menu_batch | receipt | count | writeoff), `source_id`, `source_uuid` (the order's, batch's,
     * receipt's, count's or write-off's), `source_label` ("Sanoq", "Chiqit: Buzildi", ...),
     * `created_by_name`, `note`. With a cost permission also `unit_cost`, `amount`, `avg_cost_after`.
     * `next_cursor` is also repeated at the top level as `meta.next_cursor`.
     */
    #[QueryParameter('branch_id', description: 'The branch (a branch-bound caller: their own).', type: 'int', required: false)]
    #[QueryParameter('ingredient_id', description: 'One ingredient only.', type: 'int', required: false)]
    #[QueryParameter('kind', description: 'in | sale | batch_open | return | adjust | waste.', type: 'string', required: false)]
    #[QueryParameter('from', description: 'First day (YYYY-MM-DD).', type: 'string', required: false)]
    #[QueryParameter('to', description: 'Last day (YYYY-MM-DD), included.', type: 'string', required: false)]
    #[QueryParameter('cursor', description: 'next_cursor of the previous page.', type: 'string', required: false)]
    #[QueryParameter('per_page', description: '1–200, default 50.', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{branch_id: int, sees_money: bool, movements: list<' . StockShapes::MOVEMENT . '>, next_cursor: string|null}, meta: array{next_cursor: string|null}}')]
    public function movements(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => 'nullable|integer|min:1',
            'ingredient_id' => 'nullable|integer|min:1',
            'kind' => ['nullable', 'string', Rule::enum(StockMovementKind::class)],
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
            'cursor' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:200',
        ]);
        self::assertPeriod($data['from'] ?? null, $data['to'] ?? null);
        $branch = $this->stockBranch($request);
        $view = app(StockView::class);
        $money = $view->seesMoney($request->user());

        $page = $view->movements($this->storeId($request), (int) $branch->id, $money, StoreTimezone::of($this->currentStore($request)), [
            'ingredient_id' => isset($data['ingredient_id']) ? (int) $data['ingredient_id'] : null,
            'kind' => $data['kind'] ?? null,
            'from' => $data['from'] ?? null,
            'to' => $data['to'] ?? null,
            'cursor' => isset($data['cursor']) ? (int) $data['cursor'] : null,
            'per_page' => isset($data['per_page']) ? (int) $data['per_page'] : null,
        ]);

        return response()->json([
            'success' => true,
            'message' => '',
            'data' => ['branch_id' => (int) $branch->id, 'sees_money' => $money] + $page,
            'meta' => ['next_cursor' => $page['next_cursor']],
        ]);
    }

    /**
     * The branch a stock read is about, on the stock permission the caller holds.
     */
    protected function stockBranch(Request $request): Branch
    {
        return $this->branch($request, $this->permissions->has($request->user(), Permission::STOCK_MANAGE) ? Permission::STOCK_MANAGE : Permission::STOCK_VIEW);
    }

    protected function actor(Request $request): User
    {
        $user = $request->user();
        if (!$user instanceof User) {
            throw new HttpResponseException($this->error('Ruxsat etilmagan', [], 401));
        }

        return $user;
    }

    /**
     * A3: whether the caller is an APPROVER for this record's branch: the owner or a manager who holds stock.adjust
     * there. The role is asked on top of the permission (as the routes' role:owner,manager): a stray override row
     * never makes a cook or a cashier one. Everybody else on the count pages only counts, blind.
     */
    protected function approves(Request $request, mixed $subject): bool
    {
        $user = $request->user();

        return $user instanceof User
            && in_array($user->role, [UserRole::OWNER, UserRole::MANAGER], true)
            && $this->permissions->allows($user, Permission::STOCK_ADJUST, $subject);
    }

    /**
     * The key of a write that must not happen twice: the Idempotency-Key header, or `idempotency_key` of the body.
     * Missing: 428; not a UUID: 422.
     */
    protected function idempotencyKey(Request $request, ?string $fromBody, string $required = StockShapes::IDEMPOTENCY_REQUIRED): string
    {
        $key = $request->headers->get('Idempotency-Key');
        $key = is_string($key) && trim($key) !== '' ? trim($key) : $fromBody;
        if ($key === null || $key === '') {
            throw new HttpResponseException($this->error($required, ['reason' => 'idempotency_key_required'], 428));
        }
        if (!Str::isUuid($key)) {
            throw new HttpResponseException($this->error("Idempotency-Key UUID bo'lsin.", ['reason' => 'idempotency_key_invalid', 'errors' => ['idempotency_key' => ["Idempotency-Key UUID bo'lsin."]]], 422));
        }

        return strtolower($key);
    }

    /**
     * `from` not after `to`, and at most StockView::MAX_DAYS days apart.
     */
    protected static function assertPeriod(?string $from, ?string $to): void
    {
        if ($from === null || $to === null) {
            return;
        }
        $first = CarbonImmutable::parse($from, 'UTC');
        $last = CarbonImmutable::parse($to, 'UTC');
        if ($first->greaterThan($last)) {
            throw ValidationException::withMessages(['to' => 'Davr oxiri boshidan oldin bo\'lmasin.']);
        }
        if ($first->diffInDays($last) > StockView::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => 'Davr ko\'pi bilan ' . StockView::MAX_DAYS . ' kun bo\'lsin.']);
        }
    }
}
