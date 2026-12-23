<?php

namespace Tests\Feature\Stock\Control;

use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Stock\Control\LowStock;
use App\Domain\Pos\Stock\Control\StockCounts;
use App\Domain\Pos\Stock\Control\StockThresholds;
use App\Domain\Pos\Stock\Control\StockWriteoffs;
use App\Domain\Pos\Stock\StockLedger;
use App\Domain\Pos\Stock\StockPosting;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Costing\Domain\CostingFixtures;

/**
 * A3: the lifecycle store with helpers for what the stock control writers stand on: a stock-in and a sold line
 * posted straight to the ledger (StockLedger, as the stock-in form and the sweeper do), a count taken through its
 * states, and the balance a branch holds.
 */
trait StockControlFixtures
{
    use CostingFixtures;

    private int $soldLines = 900_000;

    protected function counts(): StockCounts
    {
        return app(StockCounts::class);
    }

    protected function writeoffs(): StockWriteoffs
    {
        return app(StockWriteoffs::class);
    }

    protected function thresholds(): StockThresholds
    {
        return app(StockThresholds::class);
    }

    protected function lowStock(): LowStock
    {
        return app(LowStock::class);
    }

    /**
     * @param  list<StockPosting>  $postings
     * @return list<StockMovement>
     */
    protected function ledgerPost(array $postings, ?CarbonInterface $postedAt = null): array
    {
        $ledger = app(StockLedger::class);

        return $ledger->locked($this->store->id, fn () => $ledger->post($this->store->id, $postings, $postedAt));
    }

    /** A stock-in of $quantity for $amount (null: unpriced), happening and posted now. */
    protected function stockIn(Ingredient $ingredient, string $quantity, ?string $amount = null, ?Branch $branch = null): StockReceipt
    {
        $branch ??= $this->branch;
        $receipt = StockReceipt::create([
            'store_id' => $this->store->id, 'branch_id' => $branch->id, 'idempotency_key' => (string) Str::uuid(),
            'received_at' => now(), 'created_by' => $this->owner->id, 'total_amount' => $amount ?? '0',
        ]);
        $this->ledgerPost([StockPosting::in($branch->id, $ingredient->id, $quantity, $amount, $receipt->id, now(), 0, $this->owner->id)]);

        return $receipt;
    }

    /** A sold line that took $quantity at $occurredAt, posted now (the sweeper comes later than the sale). */
    protected function sell(Ingredient $ingredient, string $quantity, ?CarbonInterface $occurredAt = null, ?Branch $branch = null): StockMovement
    {
        return $this->ledgerPost([StockPosting::sale(($branch ?? $this->branch)->id, $ingredient->id, $quantity, ++$this->soldLines, $occurredAt ?? now())])[0];
    }

    /**
     * @return array{0: string|null, 1: string|null} quantity and average the branch holds
     */
    protected function held(Ingredient $ingredient, ?Branch $branch = null): array
    {
        $row = DB::table('ingredient_stocks')->where('branch_id', ($branch ?? $this->branch)->id)->where('ingredient_id', $ingredient->id)->first();

        return [$row?->quantity === null ? null : (string) $row->quantity, $row?->avg_cost === null ? null : (string) $row->avg_cost];
    }

    /**
     * A draft count of the branch with these lines: [ingredient, quantity, unit?].
     *
     * @param  list<array{0: Ingredient, 1: string|null, 2?: string}>  $lines
     */
    protected function draft(array $lines, ?User $by = null, ?Branch $branch = null): StockCount
    {
        $by ??= $this->manager;
        $count = $this->counts()->open($branch ?? $this->branch, null, (string) Str::uuid(), $by)['count'];

        return $lines === [] ? $count : $this->counts()->setLines($count, $this->countLines($lines), $by);
    }

    /**
     * A submitted count: counted by $by (default: the manager) at this instant.
     *
     * @param  list<array{0: Ingredient, 1: string|null, 2?: string}>  $lines
     */
    protected function submitted(array $lines, ?User $by = null, ?Branch $branch = null): StockCount
    {
        return $this->counts()->submit($this->draft($lines, $by, $branch), $by ?? $this->manager);
    }

    /**
     * @param  list<array{0: Ingredient, 1: string|null, 2?: string}>  $lines
     * @return list<array{ingredient_id: int, quantity: string|null, unit: string}>
     */
    protected function countLines(array $lines): array
    {
        return array_map(fn (array $line) => ['ingredient_id' => $line[0]->id, 'quantity' => $line[1], 'unit' => $line[2] ?? 'kg'], $lines);
    }

    protected function line(StockCount $count, Ingredient $ingredient): StockCountLine
    {
        return StockCountLine::where('count_id', $count->id)->where('ingredient_id', $ingredient->id)->firstOrFail();
    }

    /**
     * The `adjust` rows a count wrote, by ingredient id.
     *
     * @return array<int, string> signed quantity
     */
    protected function adjusted(StockCount $count): array
    {
        return StockMovement::where('source_type', StockMovement::SOURCE_COUNT)->where('source_id', $count->id)->orderBy('id')
            ->pluck('quantity', 'ingredient_id')->map(fn ($quantity) => (string) $quantity)->all();
    }

    protected function assertRefusal(string $reason, int $status, callable $call): PosActionException
    {
        try {
            // A savepoint: a refusal thrown from inside a transaction leaves the test's own transaction usable
            DB::transaction($call);
        } catch (PosActionException $e) {
            $this->assertSame([$reason, $status], [$e->reason, $e->status], $e->getMessage());

            return $e;
        }
        $this->fail("Not refused with {$reason}.");
    }

    protected function assertReplays(): void
    {
        $this->artisan('stock:rebuild', ['--store' => $this->store->id, '--check' => true])->assertExitCode(0);
    }
}
