<?php

namespace Tests\Feature\Delivery;

use App\Models\Branch;
use App\Models\BranchDeliveryTariff;
use App\Models\Category;
use App\Models\Store;
use App\Services\Store\BranchService;
use Illuminate\Support\Facades\DB;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\Support\PurgesStores;
use Tests\TestCase;

/** Delivery prices saved at once, on connections of their own. Fixtures are committed and removed in tearDown. */
class DeliveryPricingConcurrencyTest extends TestCase
{
    use DistancePricingFixtures;
    use OrderLifecycleFixtures;
    use PurgesStores;

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }
        $this->artisan('migrate', ['--force' => true]);
        $this->setUpLifecycleStore();
        $this->distanceFlag();
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $categoryId = $this->product->category_id;
            $this->purgeStores([$this->store->id], [$this->customer->id]);
            DB::table('features')->where('scope', 'App\\Models\\Store|' . $this->store->id)->delete();
            Category::whereKey($categoryId)->forceDelete();
        }
        parent::tearDown();
    }

    public function test_saves_at_the_same_moment_are_versions_one_after_another(): void
    {
        $this->assertSame(['200', '200', '200', '200'], $this->race(4, fn (int $i) => $this->save($this->branch, 5000 + $i * 500)));
        $this->assertSame([1, 2, 3, 4], BranchDeliveryTariff::query()->where('branch_id', $this->branch->id)->orderBy('version')->pluck('version')->all());
        $this->assertSame(['200', '200'], $this->race(2, fn () => $this->save($this->branch, 9000)));
        $this->assertSame(5, BranchDeliveryTariff::query()->where('branch_id', $this->branch->id)->count(), 'the same numbers twice are one version');
    }

    public function test_a_branch_deleted_while_its_prices_are_saved_leaves_none(): void
    {
        for ($round = 0; $round < 4; $round++) {
            $doomed = $this->makeBranch($this->store, "Doomed {$round}");
            $results = $this->race(2, function (int $i) use ($doomed, $round) {
                usleep(($i + $round) % 2 * 50_000);

                return $i === 0 ? $this->save($doomed, 5000) : (string) app(BranchService::class)->delete(Branch::query()->findOrFail($doomed->id));
            });
            $this->assertContains($results[0], ['200', '404']);
            $this->assertSame('', $results[1]);
            $this->assertSame([0, 0], [Branch::query()->whereKey($doomed->id)->count(), BranchDeliveryTariff::query()->where('branch_id', $doomed->id)->count()]);
        }
    }

    public function test_two_branches_deleted_at_once_both_go_and_leave_their_numbers(): void
    {
        for ($round = 0; $round < 4; $round++) {
            $store = $this->store;
            [$first, $second] = [$this->makeBranch($store, "First {$round}"), $this->makeBranch($store, "Second {$round}")];
            BranchDeliveryTariff::query()->where('store_id', $store->id)->delete();
            $this->tariff($first, ['base_fee' => 9000]);
            $doomed = $round % 2 === 0 ? [$first, $second] : [$second, $first];
            $results = $this->race(3, function (int $i) use ($doomed) {
                usleep($i * 60_000);

                // The third: numbers saved for a branch that went by those of the one deleted
                return $i === 2 ? $this->save($this->otherBranch, 7000) : (string) app(BranchService::class)->delete(Branch::query()->findOrFail($doomed[$i]->id));
            });
            $this->assertSame(['', '', '200'], $results);
            $this->assertSame(0, Branch::query()->whereKey([$first->id, $second->id])->count());
            $own = app(\App\Domain\Delivery\DistanceTariffs::class)->ofStore((int) $store->id);
            $this->assertSame(['9000.00', '7000.00'], [\App\Domain\Delivery\DistanceTariffs::for($this->branch->id, $own)?->base_fee, \App\Domain\Delivery\DistanceTariffs::for($this->otherBranch->id, $own)?->base_fee]);
        }
    }

    private function save(Branch $branch, int $base): int
    {
        return $this->actingAs($this->owner, 'sanctum')->putJson('/api/v1/owner/delivery-pricing', ['mode' => 'distance', 'branches' => [
            ['branch_id' => $branch->id, 'base_fee' => $base, 'included_km' => 2, 'per_km_fee' => 1500, 'max_fee' => 30000],
        ]])->status();
    }

    /**
     * Forked processes, all kept waiting for the store's row and let go at once (as ManagementConcurrencyTest::race).
     *
     * @param  callable(int): mixed  $work
     * @return list<string>
     */
    private function race(int $count, callable $work): array
    {
        $dir = sys_get_temp_dir() . '/rizqim-race-' . uniqid();
        mkdir($dir);
        $pids = [];
        DB::beginTransaction();
        Store::query()->whereKey($this->store->id)->lockForUpdate()->first();
        for ($i = 0; $i < $count; $i++) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork failed');
            if ($pid === 0) {
                static $inherited = [];
                try {
                    $inherited[] = DB::connection()->getPdo();
                    DB::purge();
                    $this->app['db.transactions']->rollback(DB::getDefaultConnection(), 0);
                    $this->app['auth']->forgetGuards();
                    $result = (string) $work($i);
                } catch (\Throwable $e) {
                    $result = 'error: ' . $e->getMessage();
                }
                file_put_contents("{$dir}/{$i}", $result);
                DB::disconnect();
                posix_kill(getmypid(), SIGKILL);
                exit(0);
            }
            $pids[] = $pid;
        }
        usleep(700_000);
        DB::commit();
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }
        $results = array_map(fn (int $i) => (string) @file_get_contents("{$dir}/{$i}"), range(0, $count - 1));
        array_map('unlink', glob("{$dir}/*") ?: []);
        rmdir($dir);

        return $results;
    }
}
