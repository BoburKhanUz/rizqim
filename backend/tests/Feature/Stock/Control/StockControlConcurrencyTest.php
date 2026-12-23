<?php

namespace Tests\Feature\Stock\Control;

use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Stock\StockBalances;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\StockWriteoff;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A3 under real concurrency: forked processes, each with its own database connection, act on one count or send one
 * write-off at the same moment. The store's ledger lock and the count's own row make them take turns: a count is
 * posted once, a branch gets one open count, a key makes one write-off. The fixtures are committed (no
 * RefreshDatabase: the children must see them) and removed again in tearDown.
 */
class StockControlConcurrencyTest extends TestCase
{
    use \Tests\Support\PurgesStores;
    use StockControlFixtures;

    private string $dir;

    private Ingredient $meat;

    private Ingredient $rice;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }

        $this->artisan('migrate', ['--force' => true]);
        $this->setUpLifecycleStore();
        $this->meat = Ingredient::create(['store_id' => $this->store->id, 'name' => "Go'sht", 'base_unit' => 'kg', 'kind' => 'raw']);
        $this->rice = Ingredient::create(['store_id' => $this->store->id, 'name' => 'Guruch', 'base_unit' => 'kg', 'kind' => 'raw']);
        $this->dir = sys_get_temp_dir() . '/rizqim-stock-control-concurrency-' . uniqid();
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

    public function test_a_count_posted_by_several_processes_at_once_is_posted_once(): void
    {
        $this->stockIn($this->meat, '10', '900000');
        $this->stockIn($this->rice, '20', '360000');
        $count = $this->submitted([[$this->meat, '8.5'], [$this->rice, '21']]);
        $approvers = [$this->owner, $this->makeStaff(UserRole::MANAGER, $this->branch), $this->makeStaff(UserRole::MANAGER, $this->branch)];

        $results = $this->race(6, function (int $i) use ($count, $approvers) {
            $posted = $this->counts()->post(StockCount::findOrFail($count->id), $approvers[$i % 3]);

            return $posted['already'] ? 'already' : 'posted';
        });

        sort($results);
        $this->assertSame(['already', 'already', 'already', 'already', 'already', 'posted'], $results);
        $this->assertSame([$this->meat->id => '-1.500000', $this->rice->id => '1.000000'], $this->adjusted($count));
        $this->assertSame(['8.500000', '21.000000'], [$this->held($this->meat)[0], $this->held($this->rice)[0]]);
        $this->assertSame(['posted', 2], [$count->refresh()->status->value, $count->lines()->whereNotNull('counted_at')->count()]);
        $this->assertSame(1, DB::table('audit_logs')->where('store_id', $this->store->id)->where('action', 'stock.count_posted')->count());
        $this->assertSame(['rows' => 2, 'changed' => 0], app(StockBalances::class)->rebuild($this->store->id, false));
    }

    public function test_posting_races_with_sending_back_and_with_sales_without_losing_either(): void
    {
        $this->stockIn($this->meat, '10', '900000');
        $count = $this->submitted([[$this->meat, '9']]);

        // Three approve, one sends the count back, two sweeps post sales that happened after the count
        $soldAt = $count->counted_at->copy()->addMinute();
        $results = $this->race(6, function (int $i) use ($count, $soldAt) {
            try {
                if ($i === 3) {
                    return 'reopened:' . $this->counts()->reopen(StockCount::findOrFail($count->id), 'Qayta sanang', $this->owner)->status->value;
                }
                if ($i >= 4) {
                    $this->ledgerPost([\App\Domain\Pos\Stock\StockPosting::sale($this->branch->id, $this->meat->id, '0.5', 9_100 + $i, $soldAt)]);

                    return 'sold';
                }

                return $this->counts()->post(StockCount::findOrFail($count->id), $this->owner)['already'] ? 'already' : 'posted';
            } catch (PosActionException $e) {
                return 'refused:' . $e->reason;
            }
        });

        $status = $count->refresh()->status->value;
        $outcome = array_count_values($results);
        $this->assertSame(2, $outcome['sold'] ?? 0, implode(', ', $results));
        $this->assertContains($status, ['posted', 'draft']);
        if ($status === 'posted') {
            // The approval won: one posting, the send-back was refused, and the sales stay on top of the count
            $this->assertSame([1, 2, 1], [$outcome['posted'] ?? 0, $outcome['already'] ?? 0, $outcome['refused:count_changed'] ?? 0], implode(', ', $results));
            $this->assertSame([$this->meat->id => '-1.000000'], $this->adjusted($count));
            $this->assertSame('8.000000', $this->held($this->meat)[0]);
        } else {
            // The send-back won: nothing was adjusted, every approval was refused
            $this->assertSame([1, 3], [$outcome['reopened:draft'] ?? 0, $outcome['refused:count_changed'] ?? 0], implode(', ', $results));
            $this->assertSame([], $this->adjusted($count));
            $this->assertSame('9.000000', $this->held($this->meat)[0]);
        }
        $this->assertSame(['rows' => 1, 'changed' => 0], app(StockBalances::class)->rebuild($this->store->id, false));
    }

    public function test_a_branch_gets_one_open_count_and_a_key_makes_one_write_off_whoever_comes_first(): void
    {
        $this->stockIn($this->meat, '10', '900000');

        // Six people press "Yangi sanoq" at once, each with a key of their own
        $results = $this->race(6, function () {
            try {
                return 'opened:' . $this->counts()->open($this->branch, null, (string) Str::uuid(), $this->manager)['count']->id;
            } catch (PosActionException $e) {
                return 'refused:' . $e->reason . ':' . ($e->context['uuid'] ?? '');
            }
        });
        $open = StockCount::where('store_id', $this->store->id)->get();
        $this->assertCount(1, $open);
        sort($results);
        $this->assertSame(['opened:' . $open[0]->id, ...array_fill(0, 5, 'refused:count_open:' . $open[0]->uuid)], $results);

        // One form sent six times (a double click, a retry): one write-off
        $key = (string) Str::uuid();
        $results = $this->race(6, function () use ($key) {
            $created = $this->writeoffs()->create($this->branch, ['reason' => 'spoiled', 'lines' => [['ingredient_id' => $this->meat->id, 'quantity' => '1.5', 'unit' => 'kg']]], $key, $this->manager);

            return ($created['replayed'] ? 'replayed:' : 'created:') . $created['writeoff']->id;
        });
        $writeoff = StockWriteoff::where('store_id', $this->store->id)->sole();
        sort($results);
        $this->assertSame(['created:' . $writeoff->id, ...array_fill(0, 5, 'replayed:' . $writeoff->id)], $results);
        $this->assertSame(1, StockMovement::where('store_id', $this->store->id)->where('kind', 'waste')->count());
        $this->assertSame('8.500000', $this->held($this->meat)[0]);

        // And voided six times at once: one reversal
        $results = $this->race(6, fn () => $this->writeoffs()->void(StockWriteoff::findOrFail($writeoff->id), 'Xato', $this->owner)['already'] ? 'already' : 'voided');
        sort($results);
        $this->assertSame(['already', 'already', 'already', 'already', 'already', 'voided'], $results);
        $this->assertSame(['10.000000', 2], [$this->held($this->meat)[0], StockMovement::where('store_id', $this->store->id)->where('kind', 'waste')->count()]);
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
        array_map('unlink', glob($this->dir . '/*') ?: []);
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
