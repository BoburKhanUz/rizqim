<?php

namespace App\Http\Controllers\Api\V1\Management\Stock;

use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Stock\Control\StockWriteoffs;
use App\Domain\Pos\Stock\Control\WasteReport;
use App\Domain\Pos\Stock\StockView;
use App\Enums\Permission;
use App\Enums\RecipeUnit;
use App\Enums\StockWasteReason;
use App\Models\Ingredient;
use App\Models\StockWriteoff;
use App\Support\StoreTimezone;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A3 (nazorat, docs/STOCK.md): the manual write-off ("hisobdan chiqarish") of raw ingredients: spoiled, expired,
 * spilled, eaten by the staff. The person names a reason and types QUANTITIES only, never a sum; it takes effect at
 * once (the balance may go below zero: shown, never refused). Nothing is edited: a wrong write-off is voided.
 *
 * Who (owner decision 3, 23.12.2026): listing: stock.view or stock.manage; writing off: stock.manage (the people who
 * enter stock-in); voiding: the owner or a manager holding stock.adjust (role and permission both). The web panel
 * and the Mini App login only. So'm figures (`amount`, `total_amount`) come back only to the owner or a manager who
 * holds costs.view or costs.manage. Every write is audited (`stock.written_off`, `stock.writeoff_voided`).
 */
#[Group('Owner: stock', "Ombor daftari: qoldiq, harakatlar, kirim (A2).")]
class StockWriteoffController extends StockController
{
    /**
     * Hisobdan chiqarilganlar: the write-offs of a branch
     *
     * Newest first, cursor pages (`cursor` from `next_cursor`, `per_page` 1–200, default 50); `from` / `to`: days of
     * the store's time zone, at most 93 apart; `voided`: 1 only voided, 0 only live. Each: `uuid`, `branch_id`,
     * `reason` (spoiled | expired | dropped | staff_meal | other), `reason_label`, `note`, `written_at`,
     * `created_by_name`, `voided_at`, `voided_by_name`, `void_reason`, `lines[]` (`ingredient_id`, `name`,
     * `base_unit`, `quantity` written off, in the base unit, above zero). With a cost permission also per line
     * `amount` (quantity × what a unit was worth then: the branch's average, else the typed price; null without
     * either), `total_amount` (the priced lines; null when none is) and `total_amount_partial` (true when some
     * line had no price, so `total_amount` is the priced part only). `next_cursor` is also repeated at the top
     * level as `meta.next_cursor`.
     */
    #[QueryParameter('branch_id', description: 'The branch (a branch-bound caller: their own).', type: 'int', required: false)]
    #[QueryParameter('from', description: 'First day (YYYY-MM-DD).', type: 'string', required: false)]
    #[QueryParameter('to', description: 'Last day (YYYY-MM-DD), included.', type: 'string', required: false)]
    #[QueryParameter('voided', description: '1: voided only; 0: live only.', type: 'bool', required: false)]
    #[QueryParameter('cursor', description: 'next_cursor of the previous page.', type: 'string', required: false)]
    #[QueryParameter('per_page', description: '1–200, default 50.', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{branch_id: int, sees_money: bool, writeoffs: list<' . StockShapes::WRITEOFF . '>, next_cursor: string|null}, meta: array{next_cursor: string|null}}')]
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => 'nullable|integer|min:1',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
            'voided' => 'nullable|boolean',
            'cursor' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:200',
        ]);
        self::assertPeriod($data['from'] ?? null, $data['to'] ?? null);
        $branch = $this->stockBranch($request);
        $money = app(StockView::class)->seesMoney($request->user());

        $page = app(WasteReport::class)->writeoffs($this->storeId($request), (int) $branch->id, $money, StoreTimezone::of($this->currentStore($request)), [
            'from' => $data['from'] ?? null,
            'to' => $data['to'] ?? null,
            'voided' => isset($data['voided']) ? filter_var($data['voided'], FILTER_VALIDATE_BOOLEAN) : null,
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
     * Hisobdan chiqarish: write ingredients off
     *
     * `reason` (required): spoiled | expired | dropped | staff_meal | other; `note` (optional; required with
     * `other`). `lines[]` (1–50): `ingredient_id` (a raw, active ingredient with a base unit), `quantity` (a decimal
     * string above zero) and `unit` (g | kg | ml | l | piece, of the ingredient's family; converted to the base unit,
     * at most 6 decimals and 100 000 base units). No sum is typed: the server values each line at the branch's
     * average (else the typed price). The average itself does not change.
     *
     * The key (`Idempotency-Key` header, or `idempotency_key` in the body) is a new UUID per write-off and the same
     * one on a retry: a retry answers the first write-off (200, `replayed` true) and writes nothing. Without: 428.
     *
     * 422 `large_writeoff`: the lines take more of an ingredient than the branch holds (while it holds any): the
     * unit was probably slipped. `data.lines[]`: `index` (the line's place in what was sent) and `name`; send the
     * same body again with `confirm` true. Other 422: field errors (`reason`, `note`, `lines`,
     * `lines.N.ingredient_id`, `lines.N.quantity`, `lines.N.unit`, `idempotency_key`). 409 `stock_busy`: the ledger
     * is busy, try again; 409 `idempotency_key_reused`.
     *
     * Answers the write-off (as GET /owner/stock/writeoffs) with `replayed`.
     */
    #[HeaderParameter('Idempotency-Key', description: 'A new UUID per write-off, the same one when retrying it (or `idempotency_key` in the body). 428 without either.', type: 'string', required: false)]
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: array{replayed: bool, writeoff: ' . StockShapes::WRITEOFF . '}}')]
    #[ApiDocResponse(200, description: 'A retry with a key already used: the first write-off, nothing written.', type: 'array{success: true, message: string, data: array{replayed: bool, writeoff: ' . StockShapes::WRITEOFF . '}}')]
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => 'nullable|integer|min:1',
            'idempotency_key' => 'nullable|uuid',
            'reason' => ['required', 'string', Rule::in(StockWasteReason::manualValues())],
            'note' => 'nullable|string|max:255',
            'confirm' => 'nullable|boolean',
            'lines' => 'required|array|min:1|max:' . StockWriteoffs::MAX_LINES,
            'lines.*.ingredient_id' => 'required|integer|min:1',
            'lines.*.quantity' => ['required', 'regex:/^\d{1,9}(\.\d{1,6})?$/'],
            'lines.*.unit' => ['required', 'string', Rule::enum(RecipeUnit::class)],
        ], [
            'reason.required' => 'Hisobdan chiqarish sababini tanlang.',
            'reason.in' => 'Hisobdan chiqarish sababini tanlang.',
            'lines.required' => 'Kamida bitta masalliq kiriting.',
            'lines.max' => "Bitta yozuvda ko'pi bilan " . StockWriteoffs::MAX_LINES . " ta qator bo'ladi.",
            'lines.*.quantity.regex' => "Miqdor 0 dan katta son bo'lsin (ko'pi bilan 6 xona kasr).",
        ]);
        $key = $this->idempotencyKey($request, $data['idempotency_key'] ?? null, StockShapes::WRITEOFF_KEY_REQUIRED);
        $branch = $this->branch($request, Permission::STOCK_MANAGE);
        $user = $this->actor($request);

        $lines = [];
        foreach ($data['lines'] as $line) {
            $lines[] = ['ingredient_id' => (int) $line['ingredient_id'], 'quantity' => (string) $line['quantity'], 'unit' => (string) $line['unit']];
        }

        try {
            $result = app(StockWriteoffs::class)->create($branch, [
                'reason' => (string) $data['reason'],
                'note' => $data['note'] ?? null,
                'confirm' => filter_var($data['confirm'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'lines' => $lines,
            ], $key, $user);
        } catch (PosActionException $e) {
            throw $e->reason === 'large_writeoff' ? $this->largeWriteoff($e, $lines, (int) $branch->store_id) : $e;
        }
        $view = app(StockView::class);

        return $this->success(
            ['replayed' => $result['replayed'], 'writeoff' => app(WasteReport::class)->writeoff($result['writeoff'], $view->seesMoney($user))],
            $result['replayed'] ? 'Bu yozuv avval saqlangan.' : 'Hisobdan chiqarildi.',
            $result['replayed'] ? 200 : 201,
        );
    }

    /**
     * Void a write-off
     *
     * `reason` is required. Posts the exact reversal of every line (the stock comes back; the average is not
     * touched) and marks the write-off voided. The owner or a manager with stock.adjust. Safe to repeat: a write-off
     * already voided answers 200 with `already` true and writes nothing (an Idempotency-Key is accepted and not
     * needed). 409 `stock_busy`: try again.
     */
    #[HeaderParameter('Idempotency-Key', description: 'Optional: the void is safe to repeat without it.', type: 'string', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{already: bool, writeoff: ' . StockShapes::WRITEOFF . '}}')]
    public function void(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['reason' => 'required|string|min:2|max:255'], ['reason.required' => 'Bekor qilish sababini yozing.']);
        $writeoff = StockWriteoff::where('store_id', $this->storeId($request))->where('uuid', $uuid)->first();
        if (!$writeoff instanceof StockWriteoff) {
            throw new HttpResponseException($this->error('Yozuv topilmadi.', [], 404));
        }
        if (!$this->approves($request, $writeoff)) {
            throw new HttpResponseException($this->error('Ruxsat etilmagan', [], 403));
        }
        $user = $this->actor($request);

        $result = app(StockWriteoffs::class)->void($writeoff, (string) $data['reason'], $user);

        return $this->success(
            ['already' => $result['already'], 'writeoff' => app(WasteReport::class)->writeoff($result['writeoff'], app(StockView::class)->seesMoney($user))],
            $result['already'] ? 'Bu yozuv avval bekor qilingan.' : 'Hisobdan chiqarish bekor qilindi.',
        );
    }

    /**
     * The refusal with the lines NAMED for the form: [{index, name}] in place of the bare indexes. Every caller here
     * holds stock.manage, which reads balances; the refusal still names the lines only, never what the branch holds.
     *
     * @param  list<array{ingredient_id: int, quantity: string, unit: string}>  $lines
     */
    private function largeWriteoff(PosActionException $refusal, array $lines, int $storeId): PosActionException
    {
        $indexes = array_values(array_filter((array) ($refusal->context['lines'] ?? []), 'is_int'));
        $ids = array_map(fn (int $index) => $lines[$index]['ingredient_id'] ?? 0, $indexes);
        $names = Ingredient::where('store_id', $storeId)->whereIn('id', $ids)->pluck('name', 'id');

        return PosActionException::invalid('large_writeoff', $refusal->getMessage(), [
            'lines' => array_map(fn (int $index) => ['index' => $index, 'name' => isset($lines[$index]) ? (string) ($names[$lines[$index]['ingredient_id']] ?? '') : ''], $indexes),
        ]);
    }
}
