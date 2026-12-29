<?php

namespace App\Domain\Pos\Stock;

use App\Domain\Pos\Billing\PosActionException;
use App\Enums\StockMovementKind;
use App\Models\StockMovement;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * A2 (ombor daftari, design 1): THE writer of the stock ledger. Nothing else inserts into stock_movements or writes
 * ingredient_stocks (stock:rebuild, StockBalances::rebuild(), rewrites the latter from the former). Wave A3: the
 * stock count (`adjust`) and the write-off (`waste`) post through it as everything else does.
 *
 * One writer per store at a time (decision D7): every posting runs inside locked(), a transaction that holds the
 * store's pg_advisory_xact_lock (transaction-scoped: released at commit or rollback, safe behind PgBouncer). So the
 * stock-in form, the sweeper and the qozon postings never race on a balance or an average, the ledger's ids are in
 * posting order within a store, and replaying them in id order reproduces every balance.
 *
 * post() reads the balances it touches, applies the postings in the order given (AverageCost::apply), and writes one
 * multi-row INSERT of the ledger rows and one upsert of the touched balances. It never reads or writes an order
 * table, and nothing on the sale path calls it.
 *
 * Idempotency: UNIQUE (source_type, source_id, kind, ingredient_id, seq). A second posting of the same event is
 * refused by the database (SQLSTATE 23505) and the caller's transaction rolls back as a whole: nothing is counted
 * twice, and nothing is half written.
 */
final class StockLedger
{
    /** How many ledger rows one INSERT holds (18 columns each: far below PostgreSQL's 65 535 parameters) */
    private const INSERT_CHUNK = 2000;

    /** @var array<int, int> store id => how deep inside locked() this process is */
    private static array $held = [];

    public static function lockKey(int $storeId): string
    {
        return 'stock_ledger:' . $storeId;
    }

    /**
     * Runs $work in a transaction that holds the store's ledger lock.
     *
     * `$waitMs` null: waits for the lock as long as it takes (the sweeper; the holder is a short transaction).
     * `$waitMs` given (a request: 3000): waits at most that long, then refuses with 409 `stock_busy` so that the
     * person can try again; nothing was written.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function locked(int $storeId, callable $work, ?int $waitMs = null): mixed
    {
        return DB::transaction(function () use ($storeId, $work, $waitMs) {
            if ((self::$held[$storeId] ?? 0) === 0) {
                $this->lock($storeId, $waitMs);
            }
            self::$held[$storeId] = (self::$held[$storeId] ?? 0) + 1;
            try {
                return $work();
            } finally {
                self::$held[$storeId]--;
            }
        });
    }

    /**
     * Writes the postings, in the order given, and returns the ledger rows as written (every column, the id,
     * quantity_after and avg_cost_after included), in the same order.
     *
     * Must run inside locked() of the same store. Every posting must be of a branch and an ingredient of that store
     * (the database refuses another store's: SQLSTATE 23514).
     *
     * @param  array<int, StockPosting>  $postings
     * @param  CarbonInterface|null  $postedAt  default: now (the average is in force from this second)
     * @return list<StockMovement>
     *
     * @throws QueryException 23505 when one of the postings was posted before
     */
    public function post(int $storeId, array $postings, ?CarbonInterface $postedAt = null): array
    {
        if ((self::$held[$storeId] ?? 0) === 0) {
            throw new LogicException('StockLedger::post() must run inside StockLedger::locked() of the same store.');
        }
        if ($postings === []) {
            return [];
        }
        $postings = array_values($postings);
        $posted = Carbon::instance($postedAt ?? now())->utc()->startOfSecond()->format('Y-m-d H:i:s');

        $balances = $this->balances($storeId, $postings);
        $ids = $this->reserveIds(count($postings));

        $rows = [];
        $touched = [];
        foreach ($postings as $i => $posting) {
            $key = $posting->branchId . ':' . $posting->ingredientId;
            $before = $balances[$key] ?? ['quantity' => '0', 'avg_cost' => null, 'last_in_at' => null];
            $isIn = $posting->kind === StockMovementKind::IN;
            // An `in` row without an amount carries the journal price only when the average starts at it
            $unitCost = $isIn && $posting->amount === null && $before['avg_cost'] !== null ? null : $posting->unitCost;
            $restored = $isIn && $posting->amount !== null && str_starts_with($posting->quantity, '-')
                && AverageCost::voidNeedsRestore($before['quantity'], $before['avg_cost'], ltrim($posting->quantity, '-'), ltrim($posting->amount, '-'))
                ? $this->averageBefore($storeId, $posting) : null;
            $after = AverageCost::apply($posting->kind, $before['quantity'], $before['avg_cost'], $posting->quantity, $posting->amount, $unitCost, $restored);
            if ($isIn && $posting->amount === null && $after['average'] === null) {
                $unitCost = null;
            }

            $rows[] = [
                'id' => $ids[$i],
                'store_id' => $storeId,
                'branch_id' => $posting->branchId,
                'ingredient_id' => $posting->ingredientId,
                'kind' => $posting->kind->value,
                'quantity' => AverageCost::quantity($posting->quantity),
                'unit_cost' => AverageCost::cost($unitCost),
                'amount' => $posting->amount === null ? null : BigDecimal::of($posting->amount)->toScale(2, RoundingMode::HalfUp)->__toString(),
                'quantity_after' => $after['quantity'],
                'avg_cost_after' => $after['priced'] ? $after['average'] : null,
                'source_type' => $posting->sourceType,
                'source_id' => $posting->sourceId,
                'seq' => $posting->seq,
                'source_quantity' => $posting->sourceQuantity === null ? null : BigDecimal::of($posting->sourceQuantity)->toScale(3, RoundingMode::HalfUp)->__toString(),
                'occurred_at' => Carbon::instance($posting->occurredAt)->utc()->format('Y-m-d H:i:s'),
                'posted_at' => $posted,
                'created_by' => $posting->createdBy,
                'note' => $posting->note === null || trim($posting->note) === '' ? null : mb_substr(trim($posting->note), 0, 255),
            ];
            $balances[$key] = [
                'quantity' => $after['quantity'],
                'avg_cost' => $after['average'],
                'last_in_at' => $isIn && !str_starts_with($posting->quantity, '-') ? $posted : $before['last_in_at'],
            ];
            $touched[$key] = [$posting->branchId, $posting->ingredientId, $ids[$i]];
        }

        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            DB::table('stock_movements')->insert($chunk);
        }

        $stocks = [];
        foreach ($touched as $key => [$branchId, $ingredientId, $lastId]) {
            $stocks[] = [
                'branch_id' => $branchId,
                'ingredient_id' => $ingredientId,
                'store_id' => $storeId,
                'quantity' => $balances[$key]['quantity'],
                'avg_cost' => $balances[$key]['avg_cost'],
                'last_in_at' => $balances[$key]['last_in_at'],
                'last_movement_id' => $lastId,
                'updated_at' => $posted,
            ];
        }
        foreach (array_chunk($stocks, self::INSERT_CHUNK) as $chunk) {
            DB::table('ingredient_stocks')->upsert($chunk, ['branch_id', 'ingredient_id'], ['quantity', 'avg_cost', 'last_in_at', 'last_movement_id', 'updated_at']);
        }

        return array_values(StockMovement::hydrate($rows)->all());
    }

    /**
     * The `sale` rows of sold lines, by order item id (a line that was not deducted is absent).
     *
     * @param  array<int, int>  $orderItemIds
     * @return Collection<int|string, EloquentCollection<int, StockMovement>>
     */
    public function saleRows(int $storeId, array $orderItemIds): Collection
    {
        if ($orderItemIds === []) {
            return new Collection();
        }

        return $this->rows($storeId, StockMovement::SOURCE_ORDER_ITEM, $orderItemIds)->where('kind', StockMovementKind::SALE->value)
            ->orderBy('id')->get()->groupBy('source_id')->toBase();
    }

    /**
     * Which of these order items already have a `return` row.
     *
     * @param  array<int, int>  $orderItemIds
     * @return list<int>
     */
    public function returnedIds(int $storeId, array $orderItemIds): array
    {
        if ($orderItemIds === []) {
            return [];
        }

        return array_values($this->rows($storeId, StockMovement::SOURCE_ORDER_ITEM, $orderItemIds)->where('kind', StockMovementKind::RETURN->value)
            ->distinct()->pluck('source_id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * Wave S: which of these order items the ledger holds as `waste` (a cooked void: CookedVoids). The cost sweeper
     * asks under the store's lock before it posts a `sale`, so one plate never leaves as both. K2: $seq 0 is that plate; a higher one
     * is food that was lost before it and cooked again (WastedDeliveries), which hinders no sale.
     *
     * @param  array<int, int>  $orderItemIds
     * @return list<int>
     */
    public function wastedIds(int $storeId, array $orderItemIds, int $seq = 0): array
    {
        if ($orderItemIds === []) {
            return [];
        }

        return array_values($this->rows($storeId, StockMovement::SOURCE_ORDER_ITEM, $orderItemIds)->where('kind', StockMovementKind::WASTE->value)->where('seq', $seq)
            ->distinct()->pluck('source_id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * What the ledger already holds of these qozons: the highest source_quantity posted (the quantity_produced the
     * ledger is up to) and the number of postings (= the seq of the next one). A batch with no row is absent.
     *
     * @param  array<int, int>  $batchIds
     * @return array<int, array{quantity: numeric-string, postings: int}>
     */
    public function batchPosted(int $storeId, array $batchIds): array
    {
        if ($batchIds === []) {
            return [];
        }
        $found = [];
        $rows = $this->rows($storeId, StockMovement::SOURCE_MENU_BATCH, $batchIds)->toBase()->where('kind', StockMovementKind::BATCH_OPEN->value)
            ->groupBy('source_id')
            ->selectRaw('source_id, max(source_quantity) AS quantity, max(seq) AS last_seq')
            ->get();
        foreach ($rows as $row) {
            /** @var numeric-string $quantity */
            $quantity = (string) ($row->quantity ?? '0');
            $found[(int) $row->source_id] = ['quantity' => $quantity, 'postings' => (int) $row->last_seq + 1];
        }

        return $found;
    }

    /**
     * Every ledger row of a receipt, the reversal rows of a void included, in posting order.
     *
     * @return EloquentCollection<int, StockMovement>
     */
    public function receiptRows(int $storeId, int $receiptId): EloquentCollection
    {
        return $this->rows($storeId, StockMovement::SOURCE_RECEIPT, [$receiptId])->orderBy('id')->get();
    }

    /**
     * A3: every ledger row of a manual write-off, the reversal rows of a void included, in posting order.
     *
     * @return EloquentCollection<int, StockMovement>
     */
    public function writeoffRows(int $storeId, int $writeoffId): EloquentCollection
    {
        return $this->rows($storeId, StockMovement::SOURCE_WRITEOFF, [$writeoffId])->orderBy('id')->get();
    }

    /**
     * A3: the `adjust` rows of a posted stock count, in posting order (a line whose count matched has none).
     *
     * @return EloquentCollection<int, StockMovement>
     */
    public function countRows(int $storeId, int $countId): EloquentCollection
    {
        return $this->rows($storeId, StockMovement::SOURCE_COUNT, [$countId])->orderBy('id')->get();
    }

    /**
     * A3: what moved of these ingredients in a branch AFTER an instant, by when it happened (occurred_at), whenever
     * it was posted: the signed sum per ingredient id. An ingredient that did not move is absent. A stock count
     * takes this off the balance to know what the ledger held at the instant it refers to.
     *
     * @param  array<int, int>  $ingredientIds
     * @return array<int, numeric-string>
     */
    public function movedAfter(int $storeId, int $branchId, array $ingredientIds, CarbonInterface $instant): array
    {
        if ($ingredientIds === []) {
            return [];
        }
        $moved = [];
        foreach (array_chunk(array_values(array_unique($ingredientIds)), 5000) as $ids) {
            $rows = DB::table('stock_movements')->where('store_id', $storeId)->where('branch_id', $branchId)->whereIn('ingredient_id', $ids)
                ->where('occurred_at', '>', Carbon::instance($instant)->utc()->format('Y-m-d H:i:s'))
                ->groupBy('ingredient_id')
                ->selectRaw('ingredient_id, sum(quantity) AS moved')
                ->get();
            foreach ($rows as $row) {
                /** @var numeric-string $sum */
                $sum = (string) $row->moved;
                $moved[(int) $row->ingredient_id] = $sum;
            }
        }

        return $moved;
    }

    /**
     * @param  array<int, int>  $sourceIds
     * @return Builder<StockMovement>
     */
    private function rows(int $storeId, string $sourceType, array $sourceIds): Builder
    {
        return StockMovement::query()->where('store_id', $storeId)->where('source_type', $sourceType)->whereIn('source_id', array_values(array_unique($sourceIds)));
    }

    private function lock(int $storeId, ?int $waitMs): void
    {
        if ($waitMs === null) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [self::lockKey($storeId)]);

            return;
        }

        // SET LOCAL: a pooled connection keeps nothing of it; the earlier value is put back for the rest of the work
        $previous = (string) DB::selectOne("SELECT current_setting('lock_timeout') AS v")->v;
        DB::statement('SET LOCAL lock_timeout = ' . max(1, $waitMs));
        try {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [self::lockKey($storeId)]);
        } catch (QueryException $e) {
            if ($e->getCode() === '55P03') {
                // The transaction is aborted: thrown out of it, it rolls back (nothing was written yet)
                throw PosActionException::conflict('stock_busy', "Ombor hozir band: bir necha soniyadan keyin qayta urinib ko'ring.");
            }

            throw $e;
        }
        DB::statement("SET LOCAL lock_timeout = '" . (preg_match('/^\d+\s*(us|ms|s|min|h|d)?\z/', $previous) === 1 ? $previous : '0') . "'");
    }

    /**
     * Money review B1: what the average goes back to when a priced receipt line is voided and nothing is left to
     * take its money out of: the last average of the branch and ingredient that this receipt did not set (the one in
     * force before it, or what a later receipt made of it), else the posting's fallback (the journal price). Null:
     * neither exists, the average stays. Read under the store's lock, on the partial index of the rows that set an
     * average; the answer is stored as the row's avg_cost_after, which is what the replay reads.
     */
    private function averageBefore(int $storeId, StockPosting $posting): ?string
    {
        $earlier = DB::table('stock_movements')
            ->where('store_id', $storeId)->where('branch_id', $posting->branchId)->where('ingredient_id', $posting->ingredientId)
            ->whereNotNull('avg_cost_after')
            ->whereNot(fn ($own) => $own->where('source_type', $posting->sourceType)->where('source_id', $posting->sourceId))
            ->orderByDesc('posted_at')->orderByDesc('id')
            ->value('avg_cost_after');

        return $earlier !== null ? (string) $earlier : $posting->fallbackAverage;
    }

    /**
     * The balances the postings touch, by "branch:ingredient".
     *
     * @param  list<StockPosting>  $postings
     * @return array<string, array{quantity: string, avg_cost: string|null, last_in_at: string|null}>
     */
    private function balances(int $storeId, array $postings): array
    {
        $byBranch = [];
        foreach ($postings as $posting) {
            $byBranch[$posting->branchId][$posting->ingredientId] = true;
        }

        $balances = [];
        foreach ($byBranch as $branchId => $ingredients) {
            foreach (array_chunk(array_keys($ingredients), 5000) as $ids) {
                $rows = DB::table('ingredient_stocks')->where('store_id', $storeId)->where('branch_id', $branchId)->whereIn('ingredient_id', $ids)
                    ->get(['ingredient_id', 'quantity', 'avg_cost', 'last_in_at']);
                foreach ($rows as $row) {
                    $balances[$branchId . ':' . $row->ingredient_id] = [
                        'quantity' => (string) $row->quantity,
                        'avg_cost' => $row->avg_cost === null ? null : (string) $row->avg_cost,
                        'last_in_at' => $row->last_in_at === null ? null : (string) $row->last_in_at,
                    ];
                }
            }
        }

        return $balances;
    }

    /**
     * The next $count ids of the ledger, taken from its sequence at once: the rows are inserted with them, so each
     * balance knows its last row without reading the insert back (no RETURNING).
     *
     * @return list<int>
     */
    private function reserveIds(int $count): array
    {
        $rows = DB::select("SELECT nextval(pg_get_serial_sequence('stock_movements', 'id')) AS id FROM generate_series(1, ?)", [$count]);
        $ids = array_map(fn (object $row) => (int) $row->id, $rows);
        sort($ids);

        return $ids;
    }
}
