<?php

namespace Tests\Feature\Stock\Sweep;

use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Stock\StockBalances;
use App\Models\Category;
use App\Models\IdempotencyKey;
use App\Models\OrderItemCost;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A2 (F2, decisions D2 and D7) under real concurrency: forked processes, each with its own connection, sweep the same
 * store at the same moment (a retried job beside its first run, the scheduled job beside a repair). They take turns
 * at the store's ledger lock; the one that comes second finds the lines costed. Every line has one cost row and its
 * movements exactly once, and the ledger replays to the stored balances. The fixtures are committed (the children
 * must see them) and removed in tearDown.
 */
class StockSweepConcurrencyTest extends TestCase
{
    use \Tests\Support\PurgesStores;
    use StockSweepFixtures;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }

        $this->artisan('migrate', ['--force' => true]);
        $this->setUpCostedMenu();
        $this->dir = sys_get_temp_dir() . '/rizqim-stock-sweep-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $storeIds = [$this->store->id];
            $userIds = User::whereIn('store_id', $storeIds)->pluck('id')->push($this->customer->id)->unique()->all();
            IdempotencyKey::where('actor_type', 'user')->whereIn('actor_id', $userIds)->delete();
            $categoryId = $this->product->category_id;
            // The journals (the ledger with them), then the costing settings they name, then the store
            $this->purgeStoreJournals($storeIds, $userIds);
            foreach (['recipe_lines', 'recipes', 'ingredient_prices', 'ingredients'] as $table) {
                DB::table($table)->whereIn('store_id', $storeIds)->delete();
            }
            $this->purgeStores($storeIds, $userIds);
            Category::whereKey($categoryId)->forceDelete();
        }

        if (isset($this->dir) && is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }

        parent::tearDown();
    }

    public function test_sweeps_of_one_store_at_once_cost_and_deduct_every_line_exactly_once(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        $lines = [];
        for ($bill = 0; $bill < 6; $bill++) {
            [, $sold] = $this->sold($shift, array_fill(0, 5, ['Cheeseburger', '2', '100000', $this->variant->id]), '2026-12-14 08:00:00');
            $lines = [...$lines, ...array_map(fn ($line) => (int) $line->id, $sold)];
        }
        $storeId = (int) $this->store->id;

        $results = $this->race(5, function () use ($storeId) {
            $sweeper = app(CostSweeper::class);
            $done = $sweeper->sweep($storeId);

            return $done['lines'] . ':' . $sweeper->stock()['movements'];
        });

        // Whoever came first wrote the 60 ledger rows; the others found the 30 lines costed (or nothing left at all)
        $this->assertSame(60, array_sum(array_map(fn (string $result) => (int) (explode(':', $result)[1] ?? -1000), $results)), implode(' ', $results));
        foreach ($results as $result) {
            $this->assertMatchesRegularExpression('/^(30|0):(60|0)$/', $result);
        }
        $this->assertSame(30, OrderItemCost::whereIn('order_item_id', $lines)->where('status', 'costed')->count());
        $perLine = DB::table('stock_movements')->where('source_type', 'order_item')->whereIn('source_id', $lines)->selectRaw('source_id, count(*) AS n')->groupBy('source_id')->pluck('n', 'source_id');
        $this->assertSame([30, [2]], [$perLine->count(), $perLine->unique()->values()->all()]);
        // 30 lines x 2 burgers x (150 g, 1 bun)
        $this->assertSame(['-9.000000', '-60.000000'], [$this->onHand($this->meat), $this->onHand($this->bun)]);
        $this->assertSame(['rows' => 2, 'changed' => 0], app(StockBalances::class)->rebuild($storeId, false));
    }

    /**
     * Forks $workers children; each opens its own connection, waits for the same instant and runs $work. Returns what
     * each wrote ('error: ...' when it threw).
     *
     * @param  callable(int): string  $work
     * @return list<string>
     */
    private function race(int $workers, callable $work): array
    {
        $at = microtime(true) + 0.6;
        $pids = [];
        for ($i = 0; $i < $workers; $i++) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork failed');
            if ($pid === 0) {
                $this->runChild($i, $at, $work);
            }
            $pids[] = $pid;
        }
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        return array_map(fn (int $i) => (string) @file_get_contents("{$this->dir}/result-{$i}"), range(0, $workers - 1));
    }

    /**
     * In the child: a connection of its own (the parent's socket is kept alive but never used or closed here), the
     * work, the result written to a file, and an exit that skips PHPUnit's shutdown.
     */
    private function runChild(int $i, float $at, callable $work): never
    {
        static $inherited = [];

        try {
            $inherited[] = DB::connection()->getPdo();
            DB::purge();
            DB::connection()->getPdo();
            time_sleep_until(max($at, microtime(true) + 0.001));

            file_put_contents("{$this->dir}/result-{$i}", $work($i));
        } catch (\Throwable $e) {
            file_put_contents("{$this->dir}/result-{$i}", 'error: ' . $e->getMessage());
        }

        DB::disconnect();
        posix_kill(getmypid(), SIGKILL);
        exit(0);
    }
}
