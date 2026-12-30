<?php

namespace App\Domain\Pos\Stock\Control;

use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Stock\AverageCost;
use App\Domain\Pos\Stock\StockBalances;
use App\Domain\Pos\Stock\StockLedger;
use App\Domain\Pos\Stock\StockPosting;
use App\Domain\Pos\Stock\Sweep\StockSweep;
use App\Enums\MenuUnit;
use App\Enums\StockCountStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Wave A3 (nazorat, design 3.1): the stock count ("sanoq") of a branch. A count is a document with three states:
 * draft → submitted → posted (or cancelled). Typing and submitting write nothing to the ledger; only post() does, as
 * `adjust` rows through StockLedger (the only writer).
 *
 * - The count refers to ONE instant: `counted_at`, the server's clock at the submit. No backdating by the client.
 * - post() adjusts by counted - expected, where expected is what the ledger held AT THAT INSTANT: the balance now
 *   minus everything that happened after it (by occurred_at). A sale or a receipt between the count and its
 *   approval stays applied on top of the counted quantity.
 * - Money review S1: stock leaves the ledger up to five minutes after a payment (the sweeper). A sale paid before
 *   the count that the ledger has not seen yet would be adjusted away by the approval and then deducted again by
 *   the sweep. So review() and post() of a submitted count run the store's sweep once first (sweepFirst()), outside
 *   the ledger lock; when it fails it is logged and the count goes on. An offline till that syncs after the approval
 *   is still the accepted limit (the variance report flags it as a late posting). Wave R: the cooked voids the
 *   sweeper still leaves to settle are posted there too (sweepFirst()).
 * - The difference moves at the branch's average, which does not change. An ingredient the branch never priced that
 *   is counted in adopts the journal price as its average (a first count is the opening balance).
 * - Who may do what is the caller's to check (stock.count: open, type, submit, cancel one's own draft; stock.adjust:
 *   reopen, cancel, post). Two rules live here because they need the count's own rows (security review B1):
 *   only the count's opener and the owner type or remove its lines (403 `not_own_draft`: an approver who did not
 *   open it corrects by sending it back with a reason), and nobody but the owner posts a count they had a hand in:
 *   opened, sent in, or typed a line of, a line removed since included (403 `own_count`).
 * - Every change of a line is audited (`stock.count_lines_changed`: ingredient, old and new quantity).
 * - A count whose state is not what the action needs answers 409 `count_changed`. A posted or cancelled count never
 *   changes (the database refuses it too).
 * - Serialized with the sweeper and the stock-in form by the store's ledger lock, waited for at most LOCK_WAIT_MS
 *   (409 `stock_busy`). Nothing here is ever asked on the sale path.
 */
final class StockCounts
{
    /** The most lines one count holds */
    public const MAX_LINES = 500;

    /** The most base units (kg, l, pieces) one line may count: a typing guard */
    public const MAX_QUANTITY = StockQuantity::MAX;

    /** How long a posting waits for the store's ledger lock, in milliseconds */
    public const LOCK_WAIT_MS = 3000;

    /** How many of the largest differences the audit line of a posting names */
    public const AUDIT_LARGEST = 3;

    /** The most line changes one audit row holds: a larger change is written as several rows (`part` of `parts`) */
    public const AUDIT_LINES = 200;

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly StockBalances $balances,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Opens a draft count of $branch. The same key answers the count it made (`replayed`) and writes nothing.
     *
     * 409 `count_open` (context `uuid`: the open count) while the branch has a draft or a submitted count; 409
     * `idempotency_key_reused` for a key that made another branch's count.
     *
     * @return array{count: StockCount, replayed: bool}
     */
    public function open(Branch $branch, ?string $note, string $idempotencyKey, User $actor): array
    {
        $storeId = (int) $branch->store_id;
        $idempotencyKey = strtolower($idempotencyKey);
        if (($replay = $this->replay($storeId, (int) $branch->id, $idempotencyKey)) !== null) {
            return ['count' => $replay, 'replayed' => true];
        }

        try {
            return DB::transaction(function () use ($storeId, $branch, $note, $idempotencyKey, $actor) {
                $this->refuseOpen($storeId, (int) $branch->id);
                $count = StockCount::create([
                    'store_id' => $storeId,
                    'branch_id' => $branch->id,
                    'status' => StockCountStatus::DRAFT,
                    'note' => self::text($note),
                    'idempotency_key' => $idempotencyKey,
                    'created_by' => $actor->id,
                    'lines_count' => 0,
                ]);
                $this->record('stock.count_opened', $count, $actor, [], ['status' => StockCountStatus::DRAFT->value], ['note' => $count->note]);

                return ['count' => $count, 'replayed' => false];
            });
        } catch (UniqueConstraintViolationException $e) {
            // The backstops: UNIQUE (store_id, idempotency_key), and the one open count of a branch
            if (($replay = $this->replay($storeId, (int) $branch->id, $idempotencyKey)) !== null) {
                return ['count' => $replay, 'replayed' => true];
            }
            $this->refuseOpen($storeId, (int) $branch->id);

            throw $e;
        }
    }

    /**
     * Types lines into a draft: each {ingredient_id, quantity, unit} replaces the count's line of that ingredient;
     * `quantity` null takes the line out; ingredients not named are left alone. `quantity` is the string the client
     * sent, in `unit`; 0 is a count. Only active raw ingredients with a base unit can be counted.
     *
     * Only the count's opener and the owner type: 403 `not_own_draft` for anybody else, an approver included (they
     * send the count back with a reason instead). A line is written only when its quantity changes, so `entered_by`
     * is whoever set the figure the line holds; whoever changed anything is kept in the count's `editors` (also when
     * their line is removed later), and the change is audited with old and new (`stock.count_lines_changed`; a call
     * that changes more than AUDIT_LINES lines writes several rows, `part` of `parts`, and drops nothing).
     *
     * 422 (ValidationException): `lines`, `lines.N.ingredient_id | quantity | unit`. 409 `count_changed` when the
     * count is not a draft.
     *
     * @param  array<array-key, mixed>  $lines
     */
    public function setLines(StockCount $count, array $lines, User $actor): StockCount
    {
        $rows = array_values($lines);
        if (count($rows) > self::MAX_LINES) {
            throw ValidationException::withMessages(['lines' => 'Bitta sanoqda ko\'pi bilan ' . self::MAX_LINES . ' ta masalliq bo\'ladi.']);
        }

        return $this->changing($count, function (StockCount $count) use ($rows, $actor) {
            if ((int) $count->created_by !== (int) $actor->id && !self::isOwner($actor)) {
                throw PosActionException::forbidden('not_own_draft', "Sanoq qatorlarini faqat uni ochgan odam yoki restoran egasi o'zgartiradi. Tuzatish kerak bo'lsa, sanoqni sababi bilan qaytaring.");
            }
            $this->needs($count, StockCountStatus::DRAFT);
            $storeId = (int) $count->store_id;

            $ids = [];
            foreach ($rows as $row) {
                $ids[] = is_array($row) ? (int) ($row['ingredient_id'] ?? 0) : 0;
            }
            $ingredients = Ingredient::where('store_id', $storeId)->whereIn('id', array_unique($ids))->get()->keyBy('id');
            $held = StockCountLine::where('store_id', $storeId)->where('count_id', $count->id)->whereIn('ingredient_id', array_unique($ids))
                ->pluck('counted_quantity', 'ingredient_id')->all();

            $now = now();
            $seen = [];
            $typed = [];
            $removed = [];
            $changes = [];
            $change = fn (Ingredient $ingredient, ?string $old, ?string $new) => [
                'ingredient_id' => (int) $ingredient->id,
                'ingredient' => (string) $ingredient->name,
                'unit' => $ingredient->base_unit instanceof MenuUnit ? $ingredient->base_unit->value : null,
                'old' => $old === null ? null : AverageCost::quantity($old),
                'new' => $new === null ? null : AverageCost::quantity($new),
            ];
            foreach ($rows as $i => $row) {
                $row = is_array($row) ? $row : [];
                $ingredient = $ingredients->get((int) ($row['ingredient_id'] ?? 0));
                if (!$ingredient instanceof Ingredient) {
                    throw ValidationException::withMessages(["lines.{$i}.ingredient_id" => 'Masalliq topilmadi.']);
                }
                if (isset($seen[$ingredient->id])) {
                    throw ValidationException::withMessages(["lines.{$i}.ingredient_id" => "{$ingredient->name}: ikki marta kiritilgan."]);
                }
                $seen[$ingredient->id] = true;
                $old = isset($held[$ingredient->id]) ? (string) $held[$ingredient->id] : null;
                if (($row['quantity'] ?? null) === null) {
                    // Taking a line out needs nothing of the ingredient (it may have been archived meanwhile)
                    if ($old !== null) {
                        $removed[] = (int) $ingredient->id;
                        $changes[] = $change($ingredient, $old, null);
                    }

                    continue;
                }
                $quantity = StockQuantity::line($ingredient, $row, "lines.{$i}", 'sanalmaydi', true, self::MAX_QUANTITY);
                if ($old !== null && BigDecimal::of($old)->isEqualTo($quantity)) {
                    // The figure the line already holds: it stays whoever's it is
                    continue;
                }
                $changes[] = $change($ingredient, $old, $quantity);
                $typed[] = [
                    'count_id' => $count->id,
                    'store_id' => $storeId,
                    'branch_id' => $count->branch_id,
                    'ingredient_id' => $ingredient->id,
                    'counted_quantity' => $quantity,
                    'entered_by' => $actor->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($removed !== []) {
                StockCountLine::where('store_id', $storeId)->where('count_id', $count->id)->whereIn('ingredient_id', $removed)->delete();
            }
            if ($typed !== []) {
                DB::table('stock_count_lines')->upsert($typed, ['count_id', 'ingredient_id'], ['counted_quantity', 'entered_by', 'updated_at']);
            }
            $held = StockCountLine::where('store_id', $storeId)->where('count_id', $count->id)->count();
            if ($held > self::MAX_LINES) {
                throw ValidationException::withMessages(['lines' => 'Bitta sanoqda ko\'pi bilan ' . self::MAX_LINES . ' ta masalliq bo\'ladi.']);
            }
            $fill = ['lines_count' => $held];
            if ($changes !== []) {
                $fill['editors'] = array_values(array_unique([...self::editors($count), (int) $actor->id]));
            }
            $count->forceFill($fill)->save();
            // Every change is kept. A call may change 500 lines: above AUDIT_LINES the entries go into several rows of
            // the same action, each saying which part of how many it is (`changed` is the whole call's number)
            $parts = array_chunk($changes, self::AUDIT_LINES);
            foreach ($parts as $i => $part) {
                $this->record('stock.count_lines_changed', $count, $actor, [], [], ['changed' => count($changes), 'lines' => $part]
                    + (count($parts) > 1 ? ['part' => $i + 1, 'parts' => count($parts)] : []));
            }

            return $count;
        });
    }

    /**
     * Sends a draft in for approval: `counted_at` becomes the server's clock, the instant the count refers to.
     * Nothing is posted. A count already submitted is answered as it is (its instant is not moved).
     *
     * Only the count's opener and the owner send it in, as with its lines: 403 `not_own_draft` for anybody else, an
     * approver included. They could not approve it afterwards (`own_count`), and sending it in would freeze the
     * counter's work in progress.
     *
     * 422 `lines` when nothing was counted; 409 `count_changed` when the count is posted or cancelled, for the opener
     * and for anybody else alike (checked before the opener rule).
     */
    public function submit(StockCount $count, User $actor): StockCount
    {
        return $this->changing($count, function (StockCount $count) use ($actor) {
            if ($count->status === StockCountStatus::SUBMITTED) {
                return $count;
            }
            // The state before the person: a posted or cancelled count is 409 `count_changed` to whoever reaches it;
            // the opener rule is about a draft only
            $this->needs($count, StockCountStatus::DRAFT);
            if ((int) $count->created_by !== (int) $actor->id && !self::isOwner($actor)) {
                throw PosActionException::forbidden('not_own_draft', "Sanoqni faqat uni ochgan odam yoki restoran egasi tasdiqlashga yuboradi.");
            }
            $lines = StockCountLine::where('store_id', $count->store_id)->where('count_id', $count->id)->count();
            if ($lines === 0) {
                throw ValidationException::withMessages(['lines' => 'Kamida bitta masalliqni sanab kiriting.']);
            }

            $now = now()->startOfSecond();
            $count->forceFill([
                'status' => StockCountStatus::SUBMITTED, 'submitted_at' => $now, 'submitted_by' => $actor->id, 'counted_at' => $now,
                'lines_count' => $lines, 'reopen_reason' => null,
            ])->save();
            $this->record('stock.count_submitted', $count, $actor, ['status' => StockCountStatus::DRAFT->value], ['status' => StockCountStatus::SUBMITTED->value], ['lines' => $lines]);

            return $count;
        });
    }

    /**
     * The approver sends a submitted count back to its draft, with a reason the counter is shown; the instant is
     * forgotten (the next submit sets a new one).
     *
     * 422 `reason`; 409 `count_changed` when the count is not submitted.
     */
    public function reopen(StockCount $count, string $reason, User $actor): StockCount
    {
        $reason = self::reason($reason);

        return $this->changing($count, function (StockCount $count) use ($reason, $actor) {
            $this->needs($count, StockCountStatus::SUBMITTED);
            $count->forceFill([
                'status' => StockCountStatus::DRAFT, 'submitted_at' => null, 'submitted_by' => null, 'counted_at' => null, 'reopen_reason' => $reason,
            ])->save();
            $this->record('stock.count_reopened', $count, $actor, ['status' => StockCountStatus::SUBMITTED->value], ['status' => StockCountStatus::DRAFT->value], ['reason' => $reason]);

            return $count;
        });
    }

    /**
     * Gives a draft or a submitted count up. A count already cancelled is answered as it is.
     *
     * 422 `reason`; 409 `count_changed` when the count is posted.
     */
    public function cancel(StockCount $count, string $reason, User $actor): StockCount
    {
        $reason = self::reason($reason);

        return $this->changing($count, function (StockCount $count) use ($reason, $actor) {
            if ($count->status === StockCountStatus::CANCELLED) {
                return $count;
            }
            if (!$count->isOpen()) {
                throw self::changed($count);
            }
            $before = $count->status;
            $count->forceFill([
                'status' => StockCountStatus::CANCELLED, 'cancelled_at' => now()->startOfSecond(), 'cancelled_by' => $actor->id, 'cancel_reason' => $reason,
            ])->save();
            $this->record('stock.count_cancelled', $count, $actor, ['status' => $before->value], ['status' => StockCountStatus::CANCELLED->value], ['reason' => $reason, 'lines' => (int) $count->lines_count]);

            return $count;
        });
    }

    /**
     * Posts a submitted count: an `adjust` row for every line whose count differs from what the ledger held at
     * `counted_at`, the lines' frozen figures, then the header. A count already posted is answered as it is
     * (`already` true): nothing is written twice.
     *
     * 403 `own_count`: the actor is not the owner and had a hand in this count: opened it, sent it in, or typed a
     * line of it (a line replaced or removed since included). 409 `count_changed`: the count is not submitted (sent
     * back or cancelled meanwhile). 409 `stock_busy`: the ledger lock was not free in time.
     *
     * @return array{count: StockCount, already: bool}
     */
    public function post(StockCount $count, User $actor): array
    {
        $storeId = (int) $count->store_id;
        // Not for a count that is posted already, nor for somebody the approval is refused to below
        if ($count->status === StockCountStatus::SUBMITTED && (self::isOwner($actor) || !$this->hadHandIn($count, $actor))) {
            $this->sweepFirst($storeId);
        }

        return $this->ledger->locked($storeId, function () use ($storeId, $count, $actor) {
            $count = StockCount::where('store_id', $storeId)->whereKey($count->id)->lockForUpdate()->firstOrFail();
            if ($count->status === StockCountStatus::POSTED) {
                return ['count' => $count, 'already' => true];
            }
            $this->needs($count, StockCountStatus::SUBMITTED);
            if (!self::isOwner($actor) && $this->hadHandIn($count, $actor)) {
                throw PosActionException::forbidden('own_count', "O'zingiz sanagan yoki yuborgan sanoqni boshqa odam tasdiqlashi kerak.");
            }
            $countedAt = $count->counted_at ?? throw self::changed($count);

            $lines = StockCountLine::where('store_id', $storeId)->where('count_id', $count->id)->orderBy('id')->get();
            $figures = $this->figures($count, $lines);
            $now = now()->startOfSecond();

            $postings = [];
            foreach ($lines as $line) {
                $figure = $figures[(int) $line->ingredient_id];
                if (!BigDecimal::of($figure['difference'])->isZero()) {
                    $postings[] = StockPosting::adjust((int) $count->branch_id, (int) $line->ingredient_id, $figure['difference'], (int) $count->id, $countedAt, $figure['unit_cost'], (int) $actor->id);
                }
            }
            $movements = [];
            foreach ($this->ledger->post($storeId, $postings, $now) as $row) {
                $movements[(int) $row->ingredient_id] = (int) $row->id;
            }

            // The figures of every line first, the header last: from then on the triggers refuse any change
            $previous = $this->previousLines($count, $lines);
            $frozen = [];
            foreach ($lines as $line) {
                $ingredientId = (int) $line->ingredient_id;
                $frozen[] = [
                    'count_id' => $count->id,
                    'store_id' => $storeId,
                    'branch_id' => $count->branch_id,
                    'ingredient_id' => $ingredientId,
                    'counted_quantity' => (string) $line->counted_quantity,
                    'expected_quantity' => $figures[$ingredientId]['expected'],
                    'difference' => $figures[$ingredientId]['difference'],
                    'unit_cost' => $figures[$ingredientId]['unit_cost'],
                    'counted_at' => $countedAt,
                    'previous_line_id' => $previous[$ingredientId] ?? null,
                    'movement_id' => $movements[$ingredientId] ?? null,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($frozen, 1000) as $chunk) {
                DB::table('stock_count_lines')->upsert($chunk, ['count_id', 'ingredient_id'], ['expected_quantity', 'difference', 'unit_cost', 'counted_at', 'previous_line_id', 'movement_id', 'updated_at']);
            }
            $count->forceFill(['status' => StockCountStatus::POSTED, 'posted_at' => $now, 'posted_by' => $actor->id, 'lines_count' => $lines->count()])->save();

            $this->record(
                'stock.count_posted', $count, $actor,
                ['status' => StockCountStatus::SUBMITTED->value], ['status' => StockCountStatus::POSTED->value],
                ['lines' => $lines->count(), 'differing' => count($postings), 'counted_at' => $countedAt->toIso8601String()] + $this->summary($storeId, $figures),
            );

            return ['count' => $count, 'already' => false];
        }, self::LOCK_WAIT_MS);
    }

    /**
     * What approving the count would do, line by line, in line order. For a submitted count the figures are computed
     * NOW as post() would (the store is swept first, then the balance, minus what happened after counted_at): they
     * move while late sales arrive. For
     * a posted count they are the frozen ones. `expected`, `difference` and `unit_cost` are not for somebody who
     * only counts (stock.count without stock.adjust); `unit_cost` is money (StockView::seesMoney).
     *
     * 409 `count_changed` for a draft or a cancelled count (there is no instant to compare with).
     *
     * `entered_by`: the user who set the figure the line holds.
     *
     * @return list<array{line_id: int, ingredient_id: int, entered_by: int|null, counted: numeric-string, expected: numeric-string, difference: numeric-string, unit_cost: numeric-string|null}>
     */
    public function review(StockCount $count): array
    {
        $lines = StockCountLine::where('store_id', $count->store_id)->where('count_id', $count->id)->orderBy('id')->get();
        $rows = [];
        if ($count->status === StockCountStatus::POSTED) {
            foreach ($lines as $line) {
                $rows[] = [
                    'line_id' => (int) $line->id, 'ingredient_id' => (int) $line->ingredient_id, 'entered_by' => $line->entered_by === null ? null : (int) $line->entered_by,
                    'counted' => $line->counted_quantity,
                    'expected' => $line->expected_quantity ?? AverageCost::quantity('0'), 'difference' => $line->difference ?? AverageCost::quantity('0'), 'unit_cost' => $line->unit_cost,
                ];
            }

            return $rows;
        }
        $this->needs($count, StockCountStatus::SUBMITTED);
        $this->sweepFirst((int) $count->store_id);
        $figures = $this->figures($count, $lines);
        foreach ($lines as $line) {
            $rows[] = [
                'line_id' => (int) $line->id, 'ingredient_id' => (int) $line->ingredient_id, 'entered_by' => $line->entered_by === null ? null : (int) $line->entered_by,
                'counted' => $line->counted_quantity,
            ] + $figures[(int) $line->ingredient_id];
        }

        return $rows;
    }

    /**
     * Money review S1: deducts the store's sold lines that the five-minute sweeper has not reached yet (and its
     * qozons, returns and cooked voids), so that the figures of a submitted count are taken from a ledger that knows
     * every sale paid before the count. The sweeper's own short transactions, under the ledger lock it takes itself:
     * never called from inside locked(). Idempotent. A failure only leaves the ledger as late as it was: logged, and
     * the count goes on (an approval is never held up by the sweeper).
     *
     * Wave R: the sweeper's cooked-void walk looks at a void only CookedVoids::SETTLE_SECONDS after it happened. A
     * count approved inside that window would adjust the cooked food away and the walk would then post it as waste
     * stamped before the count: deducted twice. So the voids the walk has not reached are posted here too, up to now
     * (StockSweep::unsettledCookedVoids), for the review and the approval alike.
     */
    private function sweepFirst(int $storeId): void
    {
        try {
            // Resolved when needed: opening, typing and submitting a count never build the sweeper
            app(CostSweeper::class)->sweep($storeId);
        } catch (\Throwable $e) {
            Log::warning('Cost sweep before a stock count is reviewed or posted failed', ['store_id' => $storeId, 'error' => mb_substr($e->getMessage(), 0, 300)]);
        }
        try {
            // After the sweep's own walk (it makes the store's cursor row): what that walk leaves to settle
            app(StockSweep::class)->unsettledCookedVoids($storeId);
        } catch (\Throwable $e) {
            Log::warning('Posting the unsettled cooked voids before a stock count is reviewed or posted failed', ['store_id' => $storeId, 'error' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }

    /** How many counts of the branch are submitted and wait for an approval (0 or 1: a branch has one open count). */
    public function awaiting(int $storeId, int $branchId): int
    {
        return StockCount::where('store_id', $storeId)->where('branch_id', $branchId)->where('status', StockCountStatus::SUBMITTED->value)->count();
    }

    /**
     * Design 3.1, steps 1 to 4: per ingredient id, what the ledger held at counted_at (the balance now minus every
     * movement that happened after it), counted minus that, and what a unit is worth (the average, else the journal
     * price, else null).
     *
     * @param  EloquentCollection<int, StockCountLine>  $lines
     * @return array<int, array{expected: numeric-string, difference: numeric-string, unit_cost: numeric-string|null}>
     */
    private function figures(StockCount $count, EloquentCollection $lines): array
    {
        $countedAt = $count->counted_at ?? throw self::changed($count);
        $storeId = (int) $count->store_id;
        $branchId = (int) $count->branch_id;
        $ids = $lines->map(fn (StockCountLine $line) => (int) $line->ingredient_id)->all();

        $balances = $this->balances->of($storeId, $branchId, $ids);
        $after = $this->ledger->movedAfter($storeId, $branchId, $ids, $countedAt);
        $costs = $this->balances->unitCosts($storeId, $branchId, $ids);

        $figures = [];
        foreach ($lines as $line) {
            $id = (int) $line->ingredient_id;
            $expected = BigDecimal::of($balances[$id]['quantity'] ?? '0')->minus($after[$id] ?? '0');
            /** @var numeric-string $held */
            $held = AverageCost::quantity($expected);
            /** @var numeric-string $difference */
            $difference = AverageCost::quantity(BigDecimal::of((string) $line->counted_quantity)->minus($expected));
            $figures[$id] = ['expected' => $held, 'difference' => $difference, 'unit_cost' => $costs[$id] ?? null];
        }

        return $figures;
    }

    /**
     * The previous posted line of the branch and each ingredient, by ingredient id (absent: a first count).
     *
     * @param  EloquentCollection<int, StockCountLine>  $lines
     * @return array<int, int>
     */
    private function previousLines(StockCount $count, EloquentCollection $lines): array
    {
        $previous = [];
        foreach ($lines->map(fn (StockCountLine $line) => (int) $line->ingredient_id)->chunk(5000) as $ids) {
            $rows = DB::table('stock_count_lines')->where('store_id', $count->store_id)->where('branch_id', $count->branch_id)
                ->whereIn('ingredient_id', $ids->all())->whereNotNull('counted_at')->where('count_id', '<>', $count->id)
                ->orderBy('ingredient_id')->orderByDesc('counted_at')->orderByDesc('id')
                ->selectRaw('DISTINCT ON (ingredient_id) ingredient_id, id')
                ->get();
            foreach ($rows as $row) {
                $previous[(int) $row->ingredient_id] = (int) $row->id;
            }
        }

        return $previous;
    }

    /**
     * For the audit line of a posting (an owner's page): the largest differences by quantity, and what the shortages
     * and the surpluses are worth, each on its own (never netted). A sum that lacks a difference whose ingredient had
     * no price says so (`shortage_amount_partial`, `surplus_amount_partial`).
     *
     * @param  array<int, array{expected: numeric-string, difference: numeric-string, unit_cost: numeric-string|null}>  $figures
     * @return array{largest: list<array{ingredient: string, difference: string, unit: string|null}>, shortage_amount: string, surplus_amount: string, shortage_amount_partial: bool, surplus_amount_partial: bool}
     */
    private function summary(int $storeId, array $figures): array
    {
        $shortage = BigDecimal::zero();
        $surplus = BigDecimal::zero();
        $shortagePartial = false;
        $surplusPartial = false;
        $differing = [];
        foreach ($figures as $id => $figure) {
            $difference = BigDecimal::of($figure['difference']);
            if ($difference->isZero()) {
                continue;
            }
            $differing[$id] = $difference;
            if ($figure['unit_cost'] === null) {
                $difference->isNegative() ? $shortagePartial = true : $surplusPartial = true;

                continue;
            }
            $worth = $difference->abs()->multipliedBy($figure['unit_cost']);
            $difference->isNegative() ? $shortage = $shortage->plus($worth) : $surplus = $surplus->plus($worth);
        }
        uasort($differing, fn (BigDecimal $a, BigDecimal $b) => $b->abs()->compareTo($a->abs()));
        $top = array_slice($differing, 0, self::AUDIT_LARGEST, true);
        $names = Ingredient::where('store_id', $storeId)->whereIn('id', array_keys($top))->get()->keyBy('id');

        $largest = [];
        foreach ($top as $id => $difference) {
            $ingredient = $names->get($id);
            $largest[] = [
                'ingredient' => (string) ($ingredient->name ?? $id),
                'difference' => AverageCost::quantity($difference),
                'unit' => $ingredient?->base_unit instanceof MenuUnit ? $ingredient->base_unit->value : null,
            ];
        }

        return [
            'largest' => $largest,
            'shortage_amount' => (string) $shortage->toScale(2, RoundingMode::HalfUp),
            'surplus_amount' => (string) $surplus->toScale(2, RoundingMode::HalfUp),
            'shortage_amount_partial' => $shortagePartial,
            'surplus_amount_partial' => $surplusPartial,
        ];
    }

    /**
     * $work on the count's row, read again and locked: two people acting on one count take turns.
     *
     * @template T
     *
     * @param  callable(StockCount): T  $work
     * @return T
     */
    private function changing(StockCount $count, callable $work): mixed
    {
        return DB::transaction(fn () => $work(StockCount::where('store_id', $count->store_id)->whereKey($count->id)->lockForUpdate()->firstOrFail()));
    }

    private function needs(StockCount $count, StockCountStatus $status): void
    {
        if ($count->status !== $status) {
            throw self::changed($count);
        }
    }

    private static function changed(StockCount $count): PosActionException
    {
        return PosActionException::conflict('count_changed', 'Sanoq holati o\'zgargan (' . mb_strtolower($count->status->label()) . '). Sahifani yangilang.', ['status' => $count->status->value]);
    }

    /** The count this key already made in the store; another branch's key is a client bug, not a replay. */
    private function replay(int $storeId, int $branchId, string $key): ?StockCount
    {
        $count = StockCount::where('store_id', $storeId)->where('idempotency_key', $key)->first();
        if ($count instanceof StockCount && (int) $count->branch_id !== $branchId) {
            throw PosActionException::conflict('idempotency_key_reused', 'Bu kalit boshqa sanoq uchun ishlatilgan. Sahifani yangilab, qaytadan urinib ko\'ring.');
        }

        return $count;
    }

    private function refuseOpen(int $storeId, int $branchId): void
    {
        $open = StockCount::where('store_id', $storeId)->where('branch_id', $branchId)
            ->whereIn('status', [StockCountStatus::DRAFT->value, StockCountStatus::SUBMITTED->value])->first();
        if ($open instanceof StockCount) {
            throw PosActionException::conflict('count_open', 'Bu filialda tugallanmagan sanoq bor. Avval uni yakunlang yoki bekor qiling.', ['uuid' => (string) $open->uuid, 'status' => $open->status->value]);
        }
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>  $meta
     */
    private function record(string $action, StockCount $count, User $actor, array $before, array $after, array $meta): void
    {
        $this->audit->record($action, $count, $before, $after, ['count' => (string) $count->uuid] + $meta, ['actor' => $actor, 'store_id' => (int) $count->store_id, 'branch_id' => (int) $count->branch_id]);
    }

    /**
     * Whether $actor had a hand in the count: opened it, sent it in, typed a line it holds, or changed a line at any
     * time (`editors`: a line replaced or removed since is remembered there).
     */
    private function hadHandIn(StockCount $count, User $actor): bool
    {
        $id = (int) $actor->id;
        if (in_array($id, [(int) $count->created_by, (int) $count->submitted_by], true) || in_array($id, self::editors($count), true)) {
            return true;
        }

        return StockCountLine::where('store_id', $count->store_id)->where('count_id', $count->id)->where('entered_by', $id)->exists();
    }

    /**
     * @return list<int>
     */
    private static function editors(StockCount $count): array
    {
        $editors = [];
        foreach ((array) $count->getAttribute('editors') as $id) {
            $editors[] = (int) $id;
        }

        return $editors;
    }

    /** The store's owner approves alone (owner decision 1, 23.12.2026); so does the platform's super admin. */
    private static function isOwner(User $actor): bool
    {
        return in_array($actor->role, [UserRole::OWNER, UserRole::SUPER_ADMIN], true);
    }

    private static function reason(string $reason): string
    {
        $reason = mb_substr(trim($reason), 0, 255);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Sababini yozing.']);
        }

        return $reason;
    }

    private static function text(?string $text): ?string
    {
        $text = $text === null ? '' : trim($text);

        return $text === '' ? null : mb_substr($text, 0, 255);
    }
}
