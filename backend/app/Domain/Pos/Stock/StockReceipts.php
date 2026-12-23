<?php

namespace App\Domain\Pos\Stock;

use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Costing\IngredientPrices;
use App\Enums\MenuUnit;
use App\Enums\RecipeUnit;
use App\Enums\StockMovementKind;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Ingredient;
use App\Models\IngredientPrice;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Wave A2 (ombor daftari, design 3): stock-in ("kirim"). A receipt is what was brought to a branch and what was paid
 * for each line; the person types the line's SUM, never a unit price (the server divides). Every line becomes an `in`
 * row of the ledger (StockLedger, the only writer), a priced line also a row of the price journal with source
 * `receipt` (owner decision 3, 23.12.2026). Nothing is ever edited: a wrong receipt is voided, which posts the
 * reversal rows, and typed again.
 *
 * - Stamped server-now: no backdating (the average is kept in posting order).
 * - Idempotent: the caller's key is stored on the receipt (UNIQUE with the store); the same key answers the first
 *   receipt and writes nothing.
 * - Serialized with the sweeper by the store's ledger lock, waited for at most LOCK_WAIT_MS (409 `stock_busy`).
 * - A form check only: nothing here is ever asked on the sale path.
 */
final class StockReceipts
{
    public const MAX_LINES = 50;

    /** The most base units (kg, l, pieces) one line may bring: a typing guard */
    public const MAX_QUANTITY = '100000';

    /** decimal(14,2) */
    public const MAX_AMOUNT = '999999999999.99';

    /** A unit price above JUMP x the known one, or below 1/JUMP of it, has to be confirmed */
    public const JUMP = 3;

    /** How long a stock-in waits for the store's ledger lock, in milliseconds */
    public const LOCK_WAIT_MS = 3000;

    /** How many of an ingredient's newest journal rows a void looks through for the price to put back */
    public const RESTORE_LOOKBACK = 200;

    /** stock_movements.seq of a void's reversal row = this + the seq of the line it reverses */
    public const VOID_SEQ = 100;

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly IngredientPrices $prices,
        private readonly PurchaseExpenses $expenses,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Enters a receipt for $branch.
     *
     * $data: {note?, cash_movement_uuid?, confirm?, lines: [{ingredient_id, quantity, unit, amount?}]}. `quantity` and
     * `amount` are the strings the client sent. `$seesMoney`: whether the actor may be shown so'm figures (StockView::
     * seesMoney): it decides what a `price_jump` refusal compares with and says, and whether a line's unit price may
     * replace the ingredient's journal price whatever it is (holdsPrice()). The ledger rows and the answer are the same
     * for everybody.
     *
     * 422 (ValidationException): `lines`, `lines.N.ingredient_id | quantity | unit | amount`, `cash_movement_uuid`.
     * 422 `price_jump` (PosActionException) until `confirm` is true. 409 `idempotency_key_reused`, 409 `stock_busy`.
     *
     * @param  array<string, mixed>  $data
     * @return array{receipt: StockReceipt, replayed: bool}
     */
    public function create(Branch $branch, array $data, string $idempotencyKey, User $actor, bool $seesMoney): array
    {
        $storeId = (int) $branch->store_id;
        $idempotencyKey = strtolower($idempotencyKey);

        if (($replay = $this->replay($storeId, (int) $branch->id, $idempotencyKey)) !== null) {
            return ['receipt' => $replay, 'replayed' => true];
        }

        $lines = $this->lines($storeId, array_values((array) ($data['lines'] ?? [])));
        $expense = $this->expense($branch, $data['cash_movement_uuid'] ?? null);
        if (($data['confirm'] ?? false) !== true) {
            $this->refuseJumps($branch, $lines, $actor, $seesMoney);
        }
        $note = self::text($data['note'] ?? null);

        try {
            return $this->ledger->locked($storeId, function () use ($storeId, $branch, $lines, $expense, $note, $idempotencyKey, $actor, $seesMoney) {
                // The same key sent twice at once: the second request waited for the lock and finds the first one's receipt
                if (($replay = $this->replay($storeId, (int) $branch->id, $idempotencyKey)) !== null) {
                    return ['receipt' => $replay, 'replayed' => true];
                }
                $now = now();
                $total = BigDecimal::zero();
                foreach ($lines as $line) {
                    $total = $total->plus($line['amount'] ?? '0');
                }

                $receipt = StockReceipt::create([
                    'store_id' => $storeId,
                    'branch_id' => $branch->id,
                    'cash_movement_id' => $expense?->id,
                    'total_amount' => (string) $total->toScale(2, RoundingMode::HalfUp),
                    'note' => $note,
                    'idempotency_key' => $idempotencyKey,
                    'received_at' => $now,
                    'created_by' => $actor->id,
                ]);

                $postings = [];
                foreach ($lines as $seq => $line) {
                    $postings[] = StockPosting::in(
                        (int) $branch->id,
                        (int) $line['ingredient']->id,
                        $line['quantity'],
                        $line['amount'],
                        (int) $receipt->id,
                        $now,
                        $seq,
                        (int) $actor->id,
                        null,
                        // An unpriced line (opening balance, a gift) adopts the journal price only where the branch has no average
                        $line['amount'] === null ? $this->journalPrice($line['ingredient']) : null,
                    );
                }
                $this->ledger->post($storeId, $postings, $now);

                // Owner decision 3: what was paid per base unit becomes the ingredient's price (the menu table, what-if
                // and the other branches read the last purchase price). An unchanged price writes nothing.
                // The ingredient rows are locked in id order, as IngredientPrices::setMany: two writers never wait for
                // each other in a circle
                $held = [];
                $order = array_keys($lines);
                usort($order, fn (int $a, int $b) => [(int) $lines[$a]['ingredient']->id, $a] <=> [(int) $lines[$b]['ingredient']->id, $b]);
                foreach ($order as $index) {
                    $line = $lines[$index];
                    if ($line['unit_price'] === null) {
                        continue;
                    }
                    if (!$seesMoney && $this->holdsPrice($line['ingredient'], $line['unit_price'])) {
                        $held[$index] = true;

                        continue;
                    }
                    $this->prices->set($line['ingredient'], $line['unit_price'], self::priceNote($receipt), $actor, "lines.{$index}.amount", IngredientPrice::SOURCE_RECEIPT, $now);
                }

                $this->audit->record(
                    'stock.received',
                    $receipt,
                    [],
                    ['total_amount' => (string) $receipt->total_amount, 'lines' => count($lines)],
                    [
                        'receipt' => (string) $receipt->uuid,
                        'cash_movement' => $expense?->uuid,
                        'note' => $note,
                        'lines' => array_map(fn (array $line, int $index) => [
                            'ingredient' => (string) $line['ingredient']->name,
                            'quantity' => $line['quantity'],
                            'unit' => $line['ingredient']->base_unit instanceof MenuUnit ? $line['ingredient']->base_unit->value : null,
                            'amount' => $line['amount'],
                        ] + (isset($held[$index]) ? ['price_held' => true] : []), $lines, array_keys($lines)),
                        // `price_held`, for the owner: a line's unit price was NOT taken as the ingredient's price (holdsPrice())
                    ] + ($held === [] ? [] : ['price_held' => true]),
                    ['actor' => $actor, 'store_id' => $storeId, 'branch_id' => (int) $branch->id],
                );

                return ['receipt' => $receipt, 'replayed' => false];
            }, self::LOCK_WAIT_MS);
        } catch (UniqueConstraintViolationException $e) {
            // The backstop (UNIQUE store_id + idempotency_key): the other request's receipt is this one's answer
            if (($replay = $this->replay($storeId, (int) $branch->id, $idempotencyKey)) !== null) {
                return ['receipt' => $replay, 'replayed' => true];
            }
            throw $e;
        }
    }

    /**
     * Voids a receipt: posts the reversal of each of its lines (`in`, negative), marks the header, and where the
     * ingredient's price is this receipt's (or another voided receipt's) puts the newest legitimate price back
     * (restorePrices()). A receipt already voided is answered as it is (`already` true): nothing is written twice. The
     * balance may go below zero: shown, never refused.
     *
     * @return array{receipt: StockReceipt, already: bool}
     */
    public function void(StockReceipt $receipt, string $reason, User $actor): array
    {
        $storeId = (int) $receipt->store_id;
        $reason = mb_substr(trim($reason), 0, 255);

        return $this->ledger->locked($storeId, function () use ($storeId, $receipt, $reason, $actor) {
            $receipt = StockReceipt::where('store_id', $storeId)->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if ($receipt->isVoided()) {
                return ['receipt' => $receipt, 'already' => true];
            }

            $lines = $this->ledger->receiptRows($storeId, (int) $receipt->id)
                ->filter(fn (StockMovement $row) => $row->kind === StockMovementKind::IN && BigDecimal::of((string) $row->quantity)->isPositive())
                ->values();
            $now = now();
            // The journal first (money review B1): where the void leaves nothing to take the line's money out of and
            // the branch had no average before this receipt, the average goes back to the price put back here
            $restored = $this->restorePrices($receipt, $lines->sortBy(fn (StockMovement $row) => (int) $row->ingredient_id)->values()->all(), $actor, $now);
            $postings = [];
            foreach ($lines as $line) {
                $journal = $line->amount === null ? null : IngredientPrice::where('store_id', $storeId)->where('ingredient_id', $line->ingredient_id)
                    ->orderByDesc('effective_from')->orderByDesc('id')->value('price');
                $postings[] = StockPosting::voidIn($line, self::VOID_SEQ + (int) $line->seq, (int) $actor->id, $reason, $journal === null ? null : (string) $journal, $now);
            }
            if ($postings !== []) {
                $this->ledger->post($storeId, $postings, $now);
            }

            $receipt->forceFill(['voided_at' => $now, 'voided_by' => $actor->id, 'void_reason' => $reason])->save();

            $this->audit->record(
                'stock.receipt_voided',
                $receipt,
                ['voided' => false],
                ['voided' => true],
                ['receipt' => (string) $receipt->uuid, 'reason' => $reason, 'total_amount' => (string) $receipt->total_amount, 'lines' => count($postings), 'prices_restored' => $restored],
                ['actor' => $actor, 'store_id' => $storeId, 'branch_id' => (int) $receipt->branch_id],
            );

            return ['receipt' => $receipt, 'already' => false];
        }, self::LOCK_WAIT_MS);
    }

    /**
     * The receipt this key already made in the store; another branch's key is a client bug, not a replay.
     */
    private function replay(int $storeId, int $branchId, string $key): ?StockReceipt
    {
        $receipt = StockReceipt::where('store_id', $storeId)->where('idempotency_key', $key)->first();
        if ($receipt instanceof StockReceipt && (int) $receipt->branch_id !== $branchId) {
            throw PosActionException::conflict('idempotency_key_reused', "Bu kalit boshqa kirim uchun ishlatilgan. Sahifani yangilab, qaytadan kiriting.");
        }

        return $receipt;
    }

    /**
     * The lines as they will be posted: the ingredient, the quantity in its base unit (6 decimals), the amount (2
     * decimals; null: none) and the unit price (4 decimals; null: none).
     *
     * @param  list<mixed>  $rows
     * @return list<array{ingredient: Ingredient, quantity: string, amount: string|null, unit_price: string|null}>
     */
    private function lines(int $storeId, array $rows): array
    {
        if ($rows === []) {
            throw ValidationException::withMessages(['lines' => 'Kamida bitta masalliq kiriting.']);
        }
        if (count($rows) > self::MAX_LINES) {
            throw ValidationException::withMessages(['lines' => 'Bitta kirimda ko\'pi bilan ' . self::MAX_LINES . ' ta qator bo\'ladi.']);
        }
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = is_array($row) ? (int) ($row['ingredient_id'] ?? 0) : 0;
        }
        $ingredients = Ingredient::where('store_id', $storeId)->whereIn('id', array_unique($ids))->get()->keyBy('id');

        $lines = [];
        $total = BigDecimal::zero();
        foreach ($rows as $i => $row) {
            $row = is_array($row) ? $row : [];
            $ingredient = $ingredients->get((int) ($row['ingredient_id'] ?? 0));
            if (!$ingredient instanceof Ingredient) {
                throw ValidationException::withMessages(["lines.{$i}.ingredient_id" => 'Masalliq topilmadi.']);
            }
            if ($ingredient->isArchived()) {
                throw ValidationException::withMessages(["lines.{$i}.ingredient_id" => "{$ingredient->name}: arxivdagi masalliq kirim qilinmaydi."]);
            }
            if ($ingredient->isPrepared()) {
                throw ValidationException::withMessages(["lines.{$i}.ingredient_id" => "{$ingredient->name}: yarim tayyor mahsulot kirim qilinmaydi, uning masalliqlarini kiriting."]);
            }
            $base = $ingredient->base_unit;
            if (!$base instanceof MenuUnit) {
                throw ValidationException::withMessages(["lines.{$i}.ingredient_id" => "{$ingredient->name}: avval o'lchov birligini tanlang (Tannarx → Masalliqlar)."]);
            }
            $unit = RecipeUnit::tryFrom((string) ($row['unit'] ?? ''));
            if ($unit === null || !$unit->fits($base)) {
                $allowed = implode(', ', array_map(fn (RecipeUnit $unit) => $unit->label(), RecipeUnit::forBase($base)));
                throw ValidationException::withMessages(["lines.{$i}.unit" => "{$ingredient->name}: birlik mos emas ({$allowed})."]);
            }

            $quantity = self::baseQuantity($row['quantity'] ?? null, $unit, "lines.{$i}.quantity");
            $amount = self::amount($row['amount'] ?? null, "lines.{$i}.amount");
            $unitPrice = null;
            if ($amount !== null) {
                $unitPrice = AverageCost::unitPrice($amount, $quantity);
                if (!BigDecimal::of($unitPrice)->isPositive() || BigDecimal::of($unitPrice)->isGreaterThan(IngredientPrices::MAX)) {
                    throw ValidationException::withMessages(["lines.{$i}.amount" => "{$ingredient->name}: summa va miqdor bir-biriga mos emas."]);
                }
            }
            $lines[] = ['ingredient' => $ingredient, 'quantity' => $quantity, 'amount' => $amount, 'unit_price' => $unitPrice];
            $total = $total->plus($amount ?? '0');
        }
        // stock_receipts.total_amount is decimal(14,2) like a line's amount: a sum it cannot hold is a typing slip
        if ($total->isGreaterThan(self::MAX_AMOUNT)) {
            throw ValidationException::withMessages(['lines' => "Kirimning jami summasi juda katta. Summalarni tekshiring."]);
        }

        return $lines;
    }

    /**
     * "500" g → "0.500000" kg. Above zero, exact to six decimals of the base unit, at most MAX_QUANTITY base units.
     */
    private static function baseQuantity(mixed $value, RecipeUnit $unit, string $field): string
    {
        $text = is_int($value) ? (string) $value : (is_string($value) ? trim($value) : '');
        if (preg_match('/^\d{1,9}(\.\d{1,6})?\z/', $text) !== 1) {
            throw ValidationException::withMessages([$field => "Miqdor 0 dan katta son bo'lsin."]);
        }
        try {
            $quantity = BigRational::of($text)->multipliedBy($unit->toBase())->toScale(AverageCost::QUANTITY_SCALE, RoundingMode::Unnecessary);
        } catch (MathException) {
            throw ValidationException::withMessages([$field => 'Miqdor juda mayda: ' . $unit->label() . ' uchun kasr xonalarini kamaytiring.']);
        }
        if (!$quantity->isPositive()) {
            throw ValidationException::withMessages([$field => "Miqdor 0 dan katta son bo'lsin."]);
        }
        if ($quantity->isGreaterThan(self::MAX_QUANTITY)) {
            throw ValidationException::withMessages([$field => 'Miqdor juda katta: bitta qatorda ko\'pi bilan ' . self::MAX_QUANTITY . ' birlik. Birlikni tekshiring.']);
        }

        return (string) $quantity;
    }

    /**
     * What was paid for the line: null when left empty (an opening balance, a gift), otherwise above zero with at
     * most two decimals. A typed zero is refused: "bepul" is an empty field, and a zero is usually a slip.
     */
    private static function amount(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $text = is_int($value) ? (string) $value : (is_string($value) ? trim($value) : '');
        if (preg_match('/^\d{1,12}(\.\d{1,2})?\z/', $text) !== 1) {
            throw ValidationException::withMessages([$field => "Summa so'mda, 0 dan katta son bo'lsin (ko'pi bilan 2 xona kasr)."]);
        }
        $amount = BigDecimal::of($text);
        if ($amount->isGreaterThan(self::MAX_AMOUNT)) {
            throw ValidationException::withMessages([$field => 'Summa juda katta. Summani tekshiring.']);
        }
        if (!$amount->isPositive()) {
            throw ValidationException::withMessages([$field => "Summa 0 dan katta bo'lsin; to'lanmagan bo'lsa bo'sh qoldiring."]);
        }

        return (string) $amount->toScale(2, RoundingMode::Unnecessary);
    }

    private function expense(Branch $branch, mixed $uuid): ?CashMovement
    {
        if ($uuid === null || $uuid === '') {
            return null;
        }
        $expense = is_string($uuid) ? $this->expenses->find((int) $branch->store_id, (int) $branch->id, $uuid) : null;
        if (!$expense instanceof CashMovement) {
            throw ValidationException::withMessages(['cash_movement_uuid' => 'Bozorlik chiqimi bu filialda topilmadi.']);
        }

        return $expense;
    }

    /**
     * The typing guard: a line whose unit price is more than JUMP times, or less than 1/JUMP of, the price it is
     * compared with is refused (422 `price_jump`) until the form sends `confirm`.
     *
     * Compared with what: for somebody who may see costs, the ingredient's price now (the journal). For anybody else
     * (a cook with stock.manage), ONLY the last sum they typed themselves in this branch: comparing their typing
     * with the owner's price would let them find that price by trying sums. "Typed themselves" is a line with an
     * amount: the unit cost of an unpriced line is adopted from the journal, so comparing with it would be the same
     * leak (security review B1). A voided receipt was a mistake and is not compared with either. The refusal names
     * the lines; the figures are added only for a caller who may see costs.
     *
     * @param  list<array{ingredient: Ingredient, quantity: string, amount: string|null, unit_price: string|null}>  $lines
     */
    private function refuseJumps(Branch $branch, array $lines, User $actor, bool $seesMoney): void
    {
        $priced = array_filter($lines, fn (array $line) => $line['unit_price'] !== null);
        if ($priced === []) {
            return;
        }
        $ids = array_values(array_unique(array_map(fn (array $line) => (int) $line['ingredient']->id, $priced)));

        $known = [];
        if ($seesMoney) {
            foreach ($priced as $line) {
                $known[(int) $line['ingredient']->id] ??= $this->journalPrice($line['ingredient']);
            }
        } else {
            $own = StockMovement::query()
                ->where('store_id', $branch->store_id)
                ->where('branch_id', $branch->id)
                ->whereIn('ingredient_id', $ids)
                ->where('kind', StockMovementKind::IN->value)
                ->where('created_by', $actor->id)
                ->where('quantity', '>', 0)
                ->whereNotNull('amount')
                ->whereNotNull('unit_cost')
                ->where('source_type', StockMovement::SOURCE_RECEIPT)
                ->whereIn('source_id', StockReceipt::query()->select('id')->where('store_id', $branch->store_id)->where('branch_id', $branch->id)->whereNull('voided_at'))
                ->orderByDesc('id')
                ->limit(500)
                ->get(['ingredient_id', 'unit_cost']);
            foreach ($own as $row) {
                $known[(int) $row->ingredient_id] ??= (string) $row->unit_cost;
            }
        }

        $jumps = [];
        foreach ($lines as $index => $line) {
            $current = $line['unit_price'] === null ? null : ($known[(int) $line['ingredient']->id] ?? null);
            if ($current === null || !BigDecimal::of($current)->isPositive()) {
                continue;
            }
            if (self::jumps($line['unit_price'], $current)) {
                $jump = ['index' => $index, 'ingredient_id' => (int) $line['ingredient']->id, 'name' => (string) $line['ingredient']->name];
                if ($seesMoney) {
                    $jump += ['current_price' => StockView::cost($current), 'new_price' => StockView::cost($line['unit_price'])];
                }
                $jumps[] = $jump;
            }
        }
        if ($jumps !== []) {
            $names = implode(', ', array_unique(array_column($jumps, 'name')));
            throw PosActionException::invalid('price_jump', "{$names}: narx odatdagidan keskin farq qilyapti. Miqdor, birlik va summani tekshiring; to'g'ri bo'lsa tasdiqlang.", ['lines' => $jumps]);
        }
    }

    /** Whether $price is more than JUMP times, or less than 1/JUMP of, $known. */
    private static function jumps(string $price, string $known): bool
    {
        $price = BigDecimal::of($price);

        return $price->isGreaterThan(BigDecimal::of($known)->multipliedBy(self::JUMP)) || $price->multipliedBy(self::JUMP)->isLessThan($known);
    }

    /**
     * Security review S1, for a receipt of somebody who may not see costs (a cook with stock.manage): whether the
     * line's unit price is kept OUT of the price journal. The journal prices the whole store (the menu table, the
     * what-if, every other branch), so a sum typed by somebody who is shown no price replaces it only when it is
     * within JUMP times of the price in force, either way. An ingredient that has no price yet takes theirs (owner
     * decision 3). The ledger rows and the branch's average are posted either way, and so is the same answer: the
     * caller cannot tell a held price from a taken one. The owner reads `price_held` in the audit row.
     */
    private function holdsPrice(Ingredient $ingredient, string $unitPrice): bool
    {
        // The row lock IngredientPrices::set() takes: the price compared with is the one in force when this line is decided
        Ingredient::where('store_id', $ingredient->store_id)->whereKey($ingredient->id)->lockForUpdate()->first();
        $journal = $this->journalPrice($ingredient);

        return $journal !== null && self::jumps($unitPrice, $journal);
    }

    /**
     * After a void: the journal is append-only, so a price is "taken back" by a new row. For each ingredient the
     * receipt priced: when the price in force is the owner's own (a manual row) or a live receipt's, it is left alone.
     * Otherwise it is this receipt's price, or what an earlier void left behind, and the newest LEGITIMATE price is
     * put back: the newest journal row that is manual or was written by a receipt that is not voided (security review
     * S1: "the row before mine" could be another voided receipt's, which then stayed the price for good). An
     * ingredient with no such row keeps its price.
     *
     * @param  array<int, StockMovement>  $lines  in ingredient id order (the order the ingredient rows are locked in)
     * @return list<string> names of the ingredients whose price was put back
     */
    private function restorePrices(StockReceipt $receipt, array $lines, User $actor, CarbonInterface $now): array
    {
        $restored = [];
        $seen = [];
        foreach ($lines as $line) {
            if ($line->amount === null || isset($seen[(int) $line->ingredient_id])) {
                continue;
            }
            $seen[(int) $line->ingredient_id] = true;
            $ingredient = Ingredient::where('store_id', $receipt->store_id)->find($line->ingredient_id);
            if (!$ingredient instanceof Ingredient) {
                continue;
            }
            $journal = IngredientPrice::where('store_id', $receipt->store_id)->where('ingredient_id', $ingredient->id)
                ->orderByDesc('effective_from')->orderByDesc('id')->limit(self::RESTORE_LOOKBACK)->get();
            $live = $this->liveReceiptIds($receipt, $journal->all());
            $legitimate = fn (IngredientPrice $row): bool => $row->source === IngredientPrice::SOURCE_MANUAL || isset($live[self::receiptOf($row)]);

            $current = $journal->first();
            if (!$current instanceof IngredientPrice || $legitimate($current)) {
                continue;
            }
            $before = $journal->first($legitimate);
            if (!$before instanceof IngredientPrice) {
                continue;
            }
            try {
                if ($this->prices->set($ingredient, (string) $before->price, self::priceNote($receipt) . ' bekor qilindi', $actor, 'price', IngredientPrice::SOURCE_RECEIPT, $now) !== null) {
                    $restored[] = (string) $ingredient->name;
                }
            } catch (ValidationException) {
                // Archived or turned into a prepared ingredient since: its price is no longer set, the void goes on
            }
        }

        return $restored;
    }

    /**
     * The receipts, among those that wrote $rows, that are not voided; the one being voided now is not live.
     *
     * @param  array<int, IngredientPrice>  $rows
     * @return array<int, true> by receipt id
     */
    private function liveReceiptIds(StockReceipt $voiding, array $rows): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn (IngredientPrice $row) => self::receiptOf($row), $rows))));
        if ($ids === []) {
            return [];
        }

        $live = [];
        foreach (StockReceipt::where('store_id', $voiding->store_id)->whereIn('id', $ids)->where('id', '!=', $voiding->id)->whereNull('voided_at')->pluck('id') as $id) {
            $live[(int) $id] = true;
        }

        return $live;
    }

    /**
     * The receipt whose line wrote this journal row (priceNote()); 0: none (a manual row, or the row a void wrote).
     * `source` is set by the server only, so a note typed by a person on a manual price is never read as a receipt.
     */
    private static function receiptOf(IngredientPrice $row): int
    {
        return $row->source === IngredientPrice::SOURCE_RECEIPT && preg_match('/^Kirim №(\d{1,18})\z/u', (string) $row->note, $match) === 1 ? (int) $match[1] : 0;
    }

    private function journalPrice(Ingredient $ingredient): ?string
    {
        $row = $this->prices->current($ingredient);

        return $row instanceof IngredientPrice ? (string) $row->price : null;
    }

    /** The journal note that ties a price row to the receipt that wrote it. */
    private static function priceNote(StockReceipt $receipt): string
    {
        return "Kirim №{$receipt->id}";
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 255) : null;
    }
}
