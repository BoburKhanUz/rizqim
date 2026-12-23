<?php

namespace Tests\Feature\Stock\Domain;

use App\Domain\Pos\Stock\StockBalances;
use App\Domain\Pos\Stock\StockLedger;
use App\Domain\Pos\Stock\StockPosting;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\StockReceipt;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\MenuFixtures;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\TestCase;

/**
 * A2 (decision D7) under real concurrency: forked processes, each with its own database connection, post to one
 * store's ledger at the same moment. The store's advisory lock makes them take turns, so no balance update is lost
 * and the ledger replays to exactly what is stored; the same event posted by several processes is written once.
 * The fixtures are committed (no RefreshDatabase: the children must see them) and removed again in tearDown.
 */
class StockLedgerConcurrencyTest extends TestCase
{
    use \Tests\Support\PurgesStores;
    use OrderLifecycleFixtures;
    use MenuFixtures;

    private string $dir;

    private Ingredient $meat;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }

        $this->artisan('migrate', ['--force' => true]);
        $this->setUpLifecycleStore();
        $this->meat = Ingredient::create(['store_id' => $this->store->id, 'name' => "Go'sht", 'base_unit' => 'kg', 'kind' => 'raw']);
        $this->dir = sys_get_temp_dir() . '/rizqim-stock-concurrency-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $userIds = User::where('store_id', $this->store->id)->pluck('id')->push($this->customer->id)->unique()->all();
            $categoryId = $this->product->category_id;
            $this->purgeStores([$this->store->id], $userIds);
            Category::whereKey($categoryId)->forceDelete();
        }

        if (isset($this->dir) && is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }

        parent::tearDown();
    }

    public function test_concurrent_postings_take_turns_and_no_balance_update_is_lost(): void
    {
        $workers = 8;
        $receipts = [];
        for ($i = 0; $i < $workers; $i++) {
            $receipts[] = StockReceipt::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(), 'received_at' => now()])->id;
        }

        // Each process: three rounds of "receive (i + 1) kg at its own price, sell 0.25 kg", every round its own transaction
        $results = $this->race($workers, function (int $i) use ($receipts) {
            $ledger = app(StockLedger::class);
            for ($round = 0; $round < 3; $round++) {
                $ledger->locked($this->store->id, fn () => $ledger->post($this->store->id, [
                    StockPosting::in($this->branch->id, $this->meat->id, (string) ($i + 1), (string) (($i + 1) * (90000 + $i * 1000 + $round * 500)), $receipts[$i], now(), $round),
                    StockPosting::sale($this->branch->id, $this->meat->id, '0.25', 10_000 + $i * 10 + $round, now()),
                ]));
            }

            return 'ok';
        });
        $this->assertSame(array_fill(0, $workers, 'ok'), $results);

        // 3 x (1 + 2 + ... + 8) kg in, 24 x 0.25 kg out
        $rows = DB::table('stock_movements')->where('store_id', $this->store->id)->orderBy('id')->get();
        $this->assertCount($workers * 3 * 2, $rows);
        $this->assertSame('102.000000', DB::table('ingredient_stocks')->where('ingredient_id', $this->meat->id)->value('quantity'));

        // In id order every row starts from where the previous one ended: nobody read a balance somebody else was changing
        $balance = '0';
        foreach ($rows as $row) {
            $balance = bcadd($balance, (string) $row->quantity, 6);
            $this->assertSame($balance, (string) $row->quantity_after, "row {$row->id}");
        }
        // And the stored balance and average are what the replay of the ledger gives
        $this->assertSame(['rows' => 1, 'changed' => 0], app(StockBalances::class)->rebuild($this->store->id, false));
        $stock = DB::table('ingredient_stocks')->where('ingredient_id', $this->meat->id)->first();
        $this->assertSame([(int) $rows->last()->id, (string) $rows->whereNotNull('avg_cost_after')->last()->avg_cost_after], [(int) $stock->last_movement_id, (string) $stock->avg_cost]);
    }

    public function test_the_same_event_posted_by_several_processes_is_written_once(): void
    {
        // Two sweeps of the same sold line at once (a retried job beside its first run)
        $results = $this->race(6, function () {
            $ledger = app(StockLedger::class);
            try {
                $ledger->locked($this->store->id, fn () => $ledger->post($this->store->id, [
                    StockPosting::sale($this->branch->id, $this->meat->id, '0.15', 501, now(), '95000'),
                    StockPosting::sale($this->branch->id, $this->meat->id, '0.05', 502, now(), '95000'),
                ]));

                return 'posted';
            } catch (QueryException $e) {
                return 'refused:' . $e->getCode();
            }
        });

        sort($results);
        $this->assertSame(['posted', 'refused:23505', 'refused:23505', 'refused:23505', 'refused:23505', 'refused:23505'], $results);
        $this->assertSame(2, DB::table('stock_movements')->where('store_id', $this->store->id)->count());
        $this->assertSame('-0.200000', DB::table('ingredient_stocks')->where('ingredient_id', $this->meat->id)->value('quantity'));
        $this->assertSame(['rows' => 1, 'changed' => 0], app(StockBalances::class)->rebuild($this->store->id, false));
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
