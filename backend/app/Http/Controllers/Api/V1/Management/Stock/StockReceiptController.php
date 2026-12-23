<?php

namespace App\Http\Controllers\Api\V1\Management\Stock;

use App\Domain\Pos\Stock\PurchaseExpenses;
use App\Domain\Pos\Stock\StockReceipts;
use App\Domain\Pos\Stock\StockView;
use App\Enums\Permission;
use App\Enums\RecipeUnit;
use App\Models\StockReceipt;
use App\Models\User;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\HeaderParameter;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A2 (ombor daftari, docs/STOCK.md): stock-in ("kirim"). A receipt is what was brought to a branch and what was paid
 * for each line (the line's SUM, not a unit price). Listing: stock.view or stock.manage; entering and voiding:
 * stock.manage (the owner and a manager by default; the owner may grant it to any role). The web panel and the Mini
 * App login only. Nothing is edited: a wrong receipt is voided and typed again. Stamped with the server's time.
 *
 * So'm figures come back only to the owner or a manager who holds costs.view or costs.manage. A cook with
 * stock.manage types the sum and gets quantities back. Every write is audited (`stock.received`,
 * `stock.receipt_voided`) and idempotent.
 */
#[Group('Owner: stock', "Ombor daftari: qoldiq, harakatlar, kirim (A2).")]
class StockReceiptController extends StockController
{
    /**
     * Kirimlar: the receipts of a branch
     *
     * Newest first, cursor pages (`cursor` from `next_cursor`, `per_page` 1–200, default 50); `from` / `to`: days of
     * the store's time zone, at most 93 apart; `voided`: 1 only voided, 0 only live. Each: `uuid`, `branch_id`,
     * `received_at`, `note`, `created_by_name`, `cash_movement_uuid` and `cash_movement_category` (the bozorlik expense
     * it was entered from), `voided_at`, `voided_by_name`, `void_reason`, `lines[]` (`ingredient_id`, `name`,
     * `base_unit`, `quantity` in the base unit). With a cost permission also `total_amount` and per line `amount`,
     * `unit_cost`. `next_cursor` is also repeated at the top level as `meta.next_cursor`.
     */
    #[QueryParameter('branch_id', description: 'The branch (a branch-bound caller: their own).', type: 'int', required: false)]
    #[QueryParameter('from', description: 'First day (YYYY-MM-DD).', type: 'string', required: false)]
    #[QueryParameter('to', description: 'Last day (YYYY-MM-DD), included.', type: 'string', required: false)]
    #[QueryParameter('voided', description: '1: voided only; 0: live only.', type: 'bool', required: false)]
    #[QueryParameter('cursor', description: 'next_cursor of the previous page.', type: 'string', required: false)]
    #[QueryParameter('per_page', description: '1–200, default 50.', type: 'int', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{branch_id: int, sees_money: bool, receipts: list<' . StockShapes::RECEIPT . '>, next_cursor: string|null}, meta: array{next_cursor: string|null}}')]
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
        $view = app(StockView::class);
        $money = $view->seesMoney($request->user());

        $page = $view->receipts($this->storeId($request), (int) $branch->id, $money, StoreTimezone::of($this->currentStore($request)), [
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
     * One receipt
     *
     * The row of GET /owner/stock/receipts. Another store's receipt: 404; another branch's for a branch-bound caller: 403.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . StockShapes::RECEIPT . '}')]
    public function show(Request $request, string $uuid): JsonResponse
    {
        $receipt = $this->receipt($request, $uuid, $this->permissions->has($request->user(), Permission::STOCK_MANAGE) ? Permission::STOCK_MANAGE : Permission::STOCK_VIEW);
        $view = app(StockView::class);

        return $this->success($view->receipt($receipt, $view->seesMoney($request->user())));
    }

    /**
     * Kirim qilish: enter a receipt
     *
     * `lines[]` (1–50): `ingredient_id` (a raw, active ingredient with a base unit), `quantity` (a decimal string
     * above zero), `unit` (g | kg | ml | l | piece, of the ingredient's family; converted to the base unit, which
     * must come out with at most 6 decimals and at most 100 000 base units), `amount` (optional: what was PAID for
     * the line in so'm, above zero, at most 2 decimals; empty: an opening balance or a gift, the average is not
     * changed). The server computes the unit price; a priced line also sets the ingredient's price (journal source
     * `receipt`). From a caller without a cost permission the price is taken only when the ingredient has none yet
     * or the new one is within 3 times of it; otherwise it is held (the stock and the branch's average still move,
     * the answer is the same, the audit row says `price_held`). `cash_movement_uuid` (optional): the branch's bozorlik expense (GET /owner/stock/purchases) the
     * goods were bought with; the sum of the lines may be below or above it. `note` (optional).
     *
     * The key (`Idempotency-Key` header, or `idempotency_key` in the body) is a new UUID per receipt and the same one
     * on a retry: a retry answers the first receipt (200, `replayed` true) and writes nothing. Without one: 428.
     *
     * 422 `price_jump`: a line's unit price is more than 3 times, or less than a third of, the known one
     * (`data.lines[]`: `index`, `ingredient_id`, `name`, and with a cost permission `current_price`, `new_price`;
     * without one, "known" is only the last sum the caller typed themselves in a receipt that is not voided);
     * send the same body again with `confirm` true. Other 422: field errors (`lines`, `lines.N.ingredient_id`,
     * `lines.N.quantity`, `lines.N.unit`, `lines.N.amount`, `cash_movement_uuid`, `idempotency_key`). 409
     * `stock_busy`: the ledger is busy, try again; 409 `idempotency_key_reused`.
     *
     * Answers the receipt (as GET /owner/stock/receipts/{uuid}) with `replayed`.
     */
    #[HeaderParameter('Idempotency-Key', description: 'A new UUID per receipt, the same one when retrying it (or `idempotency_key` in the body). 428 without either.', type: 'string', required: false)]
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: array{replayed: bool, receipt: ' . StockShapes::RECEIPT . '}}')]
    #[ApiDocResponse(200, description: 'A retry with a key already used: the first receipt, nothing written.', type: 'array{success: true, message: string, data: array{replayed: bool, receipt: ' . StockShapes::RECEIPT . '}}')]
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => 'nullable|integer|min:1',
            'idempotency_key' => 'nullable|uuid',
            'note' => 'nullable|string|max:255',
            'cash_movement_uuid' => 'nullable|uuid',
            'confirm' => 'nullable|boolean',
            'lines' => 'required|array|min:1|max:50',
            'lines.*.ingredient_id' => 'required|integer|min:1',
            'lines.*.quantity' => ['required', 'regex:/^\d{1,9}(\.\d{1,6})?$/'],
            'lines.*.unit' => ['required', 'string', Rule::enum(RecipeUnit::class)],
            'lines.*.amount' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
        ], [
            'lines.required' => 'Kamida bitta masalliq kiriting.',
            'lines.max' => "Bitta kirimda ko'pi bilan 50 ta qator bo'ladi.",
            'lines.*.quantity.regex' => "Miqdor 0 dan katta son bo'lsin (ko'pi bilan 6 xona kasr).",
            'lines.*.amount.regex' => "Summa so'mda, 0 dan katta son bo'lsin (ko'pi bilan 2 xona kasr).",
        ]);
        $key = $this->idempotencyKey($request, $data['idempotency_key'] ?? null);
        $branch = $this->branch($request, Permission::STOCK_MANAGE);
        $user = $this->actor($request);
        $view = app(StockView::class);
        $money = $view->seesMoney($user);

        $lines = [];
        foreach ($data['lines'] as $line) {
            $lines[] = [
                'ingredient_id' => (int) $line['ingredient_id'],
                'quantity' => (string) $line['quantity'],
                'unit' => (string) $line['unit'],
                'amount' => isset($line['amount']) && $line['amount'] !== '' ? (string) $line['amount'] : null,
            ];
        }

        $result = app(StockReceipts::class)->create($branch, [
            'note' => $data['note'] ?? null,
            'cash_movement_uuid' => $data['cash_movement_uuid'] ?? null,
            'confirm' => filter_var($data['confirm'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'lines' => $lines,
        ], $key, $user, $money);

        return $this->success(
            ['replayed' => $result['replayed'], 'receipt' => $view->receipt($result['receipt'], $money)],
            $result['replayed'] ? 'Bu kirim avval saqlangan.' : 'Kirim saqlandi.',
            $result['replayed'] ? 200 : 201,
        );
    }

    /**
     * Void a receipt
     *
     * `reason` is required. Posts the reversal of every line (the balance may go below zero: shown, never refused),
     * marks the receipt voided, and where the ingredient's price is this receipt's puts back the newest price that
     * was typed by hand or written by a receipt that is not voided. Safe to repeat: a receipt already voided answers 200 with `already` true and writes nothing (an
     * Idempotency-Key is accepted and not needed). 409 `stock_busy`: try again.
     */
    #[HeaderParameter('Idempotency-Key', description: 'Optional: the void is safe to repeat without it.', type: 'string', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{already: bool, receipt: ' . StockShapes::RECEIPT . '}}')]
    public function void(Request $request, string $uuid): JsonResponse
    {
        $data = $request->validate(['reason' => 'required|string|min:2|max:255'], ['reason.required' => 'Bekor qilish sababini yozing.']);
        $receipt = $this->receipt($request, $uuid, Permission::STOCK_MANAGE);
        $user = $this->actor($request);

        $result = app(StockReceipts::class)->void($receipt, (string) $data['reason'], $user);
        $view = app(StockView::class);

        return $this->success(
            ['already' => $result['already'], 'receipt' => $view->receipt($result['receipt'], $view->seesMoney($user))],
            $result['already'] ? 'Bu kirim avval bekor qilingan.' : 'Kirim bekor qilindi.',
        );
    }

    /**
     * Bozorlik chiqimlari: the shopping expenses of a branch
     *
     * The cash the cashiers took from the drawer for shopping (shift cash movements of type purchase, categories
     * bazaar, meat, bread, other; not supplies), those nothing was received for first, then the newest first, at most
     * 300. `from` / `to`: days of the store's time zone, at most 93 apart (default: the last 7 days). Each: `uuid`
     * (pass it as `cash_movement_uuid` of a receipt), `category`, `note`, `created_at`, `user_name`, `receipts` (its
     * live receipts), `received`, `suggested_ingredient_id` (meat, bread: the ingredient last received under such an
     * expense). With a cost permission also `amount`, `received_amount` (the sum of its live receipts) and
     * `remaining_amount` (may be negative). The expense itself is never changed.
     */
    #[QueryParameter('branch_id', description: 'The branch (a branch-bound caller: their own).', type: 'int', required: false)]
    #[QueryParameter('from', description: 'First day (YYYY-MM-DD).', type: 'string', required: false)]
    #[QueryParameter('to', description: 'Last day (YYYY-MM-DD), included.', type: 'string', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{branch_id: int, sees_money: bool, from: string, to: string, purchases: list<' . StockShapes::PURCHASE . '>}}')]
    public function purchases(Request $request): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => 'nullable|integer|min:1',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
        ]);
        $branch = $this->branch($request, Permission::STOCK_MANAGE);
        $timezone = StoreTimezone::of($this->currentStore($request));
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $to = $data['to'] ?? $today->toDateString();
        $from = $data['from'] ?? CarbonImmutable::parse($to, $timezone)->subDays(6)->toDateString();
        self::assertPeriod($from, $to);
        $money = app(StockView::class)->seesMoney($request->user());

        return $this->success([
            'branch_id' => (int) $branch->id,
            'sees_money' => $money,
            'from' => $from,
            'to' => $to,
            'purchases' => app(PurchaseExpenses::class)->list($this->storeId($request), (int) $branch->id, $from, $to, $timezone, $money),
        ]);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        if (!$user instanceof User) {
            throw new HttpResponseException($this->error('Ruxsat etilmagan', [], 401));
        }

        return $user;
    }

    private function receipt(Request $request, string $uuid, Permission $permission): StockReceipt
    {
        $receipt = StockReceipt::where('store_id', $this->storeId($request))->where('uuid', $uuid)->first();
        if (!$receipt instanceof StockReceipt) {
            throw new HttpResponseException($this->error('Kirim topilmadi.', [], 404));
        }
        $this->authorizeFor($request, $permission, $receipt);

        return $receipt;
    }

    /**
     * The receipt's key: the Idempotency-Key header, or `idempotency_key` of the body. Missing: 428; not a UUID: 422.
     */
    private function idempotencyKey(Request $request, ?string $fromBody): string
    {
        $key = $request->headers->get('Idempotency-Key');
        $key = is_string($key) && trim($key) !== '' ? trim($key) : $fromBody;
        if ($key === null || $key === '') {
            throw new HttpResponseException($this->error(StockShapes::IDEMPOTENCY_REQUIRED, ['reason' => 'idempotency_key_required'], 428));
        }
        if (!Str::isUuid($key)) {
            throw new HttpResponseException($this->error("Idempotency-Key UUID bo'lsin.", ['reason' => 'idempotency_key_invalid', 'errors' => ['idempotency_key' => ["Idempotency-Key UUID bo'lsin."]]], 422));
        }

        return strtolower($key);
    }
}
