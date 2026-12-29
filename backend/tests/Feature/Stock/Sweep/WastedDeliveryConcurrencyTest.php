<?php

namespace Tests\Feature\Stock\Sweep;

use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Stock\StockBalances;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\IdempotencyKey;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Courier\HooksFixtures;
use Tests\TestCase;

/**
 * K2-S6 under real concurrency (forked processes, each with its own connection, as StockSweepConcurrencyTest): sweeps of
 * one store at the same moment, and sweeps beside the cancellations themselves. Every wasted line leaves the ledger
 * once. The fixtures are committed and removed in tearDown.
 */
class WastedDeliveryConcurrencyTest extends TestCase
{
    use \Tests\Support\PurgesStores;
    use HooksFixtures;
    use StockSweepFixtures;

    private const ORDERS = 12;

    private string $dir;

    /** @var list<Order> */
    private array $orders = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }

        $this->artisan('migrate', ['--force' => true]);
        $this->setUpCostedMenu();
        $this->courierApp(true);
        $this->at('2026-12-14 07:30:00');
        $this->sweep();
        $this->at('2026-12-14 12:00:00');
        for ($i = 0; $i < self::ORDERS; $i++) {
            $this->orders[] = $this->deliveryOrder(OrderStatus::ON_THE_WAY, ['courier_id' => $this->courier->id]);
        }
        $this->dir = sys_get_temp_dir() . '/rizqim-wasted-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $storeIds = [$this->store->id];
            $userIds = User::whereIn('store_id', $storeIds)->pluck('id')->push($this->customer->id)->unique()->all();
            IdempotencyKey::where('actor_type', 'user')->whereIn('actor_id', $userIds)->delete();
            DB::table('features')->where('scope', \Laravel\Pennant\Feature::serializeScope($this->store))->delete();
            $categoryId = $this->product->category_id;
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

    private function cancel(Order $order): void
    {
        $this->statuses()->transition($order, OrderStatus::CANCELED, $this->manager, ['cancel_reason' => 'delivery_failed_absent']);
    }

    /** 12 orders x 2 burgers x (150 g, 1 bun), each line's two rows once. */
    private function assertEachLineOnce(): void
    {
        $lines = DB::table('order_items')->whereIn('order_id', array_map(fn (Order $order) => $order->id, $this->orders))->pluck('id');
        $rows = DB::table('stock_movements')->where('source_type', 'order_item')->whereIn('source_id', $lines)->selectRaw('source_id, kind, count(*) AS n')->groupBy('source_id', 'kind')->get();
        $this->assertSame([self::ORDERS, ['waste'], [2]], [$rows->count(), $rows->pluck('kind')->unique()->values()->all(), $rows->pluck('n')->map(fn ($n) => (int) $n)->unique()->values()->all()]);
        $this->assertSame(['-3.600000', '-24.000000'], [$this->onHand($this->meat), $this->onHand($this->bun)]);
        $this->assertSame(['rows' => 2, 'changed' => 0], app(StockBalances::class)->rebuild((int) $this->store->id, false));
    }

    public function test_sweeps_at_once_write_every_wasted_line_off_once(): void
    {
        array_map($this->cancel(...), $this->orders);
        $storeId = (int) $this->store->id;

        $results = $this->race(5, function () use ($storeId) {
            app(CostSweeper::class)->sweep($storeId);

            return 'ok';
        });

        $this->assertSame(array_fill(0, 5, 'ok'), $results);
        $this->assertEachLineOnce();
    }

    public function test_sweeps_beside_the_cancellations_neither_stop_them_nor_count_twice(): void
    {
        $storeId = (int) $this->store->id;

        $results = $this->race(5, function (int $i) use ($storeId) {
            if ($i < 2) {
                foreach (array_chunk($this->orders, intdiv(self::ORDERS, 2))[$i] as $order) {
                    $this->cancel($order);
                }
            } else {
                for ($run = 0; $run < 4; $run++) {
                    app(CostSweeper::class)->sweep($storeId);
                }
            }

            return 'ok';
        });

        $this->assertSame(array_fill(0, 5, 'ok'), $results);
        $this->assertSame(self::ORDERS, Order::where('store_id', $storeId)->where('status', OrderStatus::CANCELED->value)->count());
        // Whatever the sweeps came too early for is the next run's
        $this->sweep();
        $this->assertEachLineOnce();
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
