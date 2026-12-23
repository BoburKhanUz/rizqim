<?php

namespace App\Http\Controllers\Api\V1\Management\Stock;

use App\Domain\Pos\Stock\StockView;
use App\Enums\Permission;
use App\Enums\StockMovementKind;
use App\Http\Controllers\Api\V1\Management\ManagementController;
use App\Models\Branch;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
     */
    #[QueryParameter('branch_id', description: 'The branch (a branch-bound caller: their own).', type: 'int', required: false)]
    #[QueryParameter('only', description: 'negative: below zero only; moved: only those the ledger holds.', type: 'string', required: false)]
    #[QueryParameter('search', description: 'Part of the name.', type: 'string', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{branch_id: int, sees_money: bool, balances: list<' . StockShapes::BALANCE . '>, summary: ' . StockShapes::BALANCE_SUMMARY . '}}')]
    public function balances(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => 'nullable|integer|min:1',
            'only' => 'nullable|string|in:negative,moved',
            'search' => 'nullable|string|max:120',
        ]);
        $branch = $this->stockBranch($request);
        $view = app(StockView::class);
        $money = $view->seesMoney($request->user());

        return $this->success(
            ['branch_id' => (int) $branch->id, 'sees_money' => $money]
            + $view->balances($this->storeId($request), (int) $branch->id, $money, ['only' => $data['only'] ?? null, 'search' => $data['search'] ?? null]),
        );
    }

    /**
     * Harakatlar: the ledger of a branch
     *
     * Newest first, cursor pages (`cursor` from `next_cursor`, `per_page` 1–200, default 50). `ingredient_id`: one
     * ingredient's history; `kind`: in | sale | batch_open | return | adjust | waste; `from` / `to`: days of the
     * store's time zone by the posting time, at most 93 days apart. Each row: `id`, `ingredient_id`,
     * `ingredient_name`, `base_unit`, `kind`, `kind_label`, `quantity` (signed: + in, − out), `quantity_after` (the
     * balance after it), `occurred_at` (the sale, the qozon's start, the receipt), `posted_at`, `source_type`
     * (order_item | menu_batch | receipt), `source_id`, `source_uuid` (the order's, batch's or receipt's), `source_label`,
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
