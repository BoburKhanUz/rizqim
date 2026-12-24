<?php

namespace Tests\Redis;

use App\Enums\RecipeTarget;
use App\Jobs\CostSoldLines;
use Illuminate\Bus\UniqueLock;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\Feature\Costing\Sweep\SoldLineFixtures;

/**
 * The sweep's ShouldBeUnique lock on the Redis cache, through the scheduled command itself (`costing:sweep`, which
 * asks the lock before it dispatches) and the real worker: while a store's sweep is queued the next five minutes do
 * not queue another, whatever the queue, and the lock comes back when the job ends.
 */
class SweepUniqueLockRedisTest extends RedisTestCase
{
    use SoldLineFixtures;

    private int $storeId;

    protected function setUp(): void
    {
        parent::setUp();

        // A store with one recipe: the stores `costing:sweep` sweeps
        $this->setUpCostedMenu();
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 200, 'g']]);
        $this->travelBack();
        $this->storeId = (int) DB::table('recipes')->value('store_id');
    }

    public function test_a_second_sweep_of_the_same_store_is_not_queued_while_the_first_is_pending(): void
    {
        $this->artisan('costing:sweep')->expectsOutputToContain('1 store(s) queued')->assertSuccessful();
        $this->assertSame([1, 0, 0], $this->keys('sweep'));

        // The lock: the job's class and uniqueId() (the store id), on the cache's Redis lock connection, for
        // UNIQUE_SECONDS at most
        $key = config('cache.prefix') . UniqueLock::getKey(new CostSoldLines($this->storeId));
        $this->assertStringEndsWith('laravel_unique_job:' . CostSoldLines::class . ':' . $this->storeId, $key);
        $locks = Redis::connection((string) config('cache.stores.redis.lock_connection'));
        $this->assertSame(1, (int) $locks->exists($key));
        $ttl = (int) $locks->ttl($key);
        $this->assertTrue($ttl > CostSoldLines::UNIQUE_SECONDS - 10 && $ttl <= CostSoldLines::UNIQUE_SECONDS, "ttl {$ttl}");

        // Five minutes later the scheduler runs again and the worker has not come: nothing more is queued
        $this->artisan('costing:sweep')->expectsOutputToContain('0 store(s) queued, 1 already waiting')->assertSuccessful();
        $this->artisan('costing:sweep --store=' . $this->storeId)->expectsOutputToContain('0 store(s) queued')->assertSuccessful();
        $this->assertSame(1, Queue::size('sweep'));

        // The lock is the job's, not the queue's: Laravel's own dispatch of the same store onto another connection
        // and queue is refused as well
        CostSoldLines::dispatch($this->storeId)->onConnection('redis')->onQueue('reports');
        CostSoldLines::dispatch($this->storeId);
        $this->assertSame(0, Queue::size('reports'));
        $this->assertSame(1, Queue::size('sweep'));

        // A repair with a window of its own (uniqueId: store:from) has its own lock, once
        $this->artisan('costing:sweep --catch-up')->expectsOutputToContain('1 store(s) queued')->assertSuccessful();
        $this->artisan('costing:sweep --catch-up')->expectsOutputToContain('0 store(s) queued')->assertSuccessful();
        $this->assertSame(2, Queue::size('sweep'));
    }

    public function test_the_lock_is_given_back_when_the_real_worker_finished_the_sweep(): void
    {
        $this->artisan('costing:sweep')->expectsOutputToContain('1 store(s) queued')->assertSuccessful();
        $this->assertFalse((new UniqueLock(Cache::driver()))->acquire(new CostSoldLines($this->storeId)));

        // The real worker, as the compose service `queue-sweep` runs it; the store sold nothing, so the sweep is short
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'sweep', '--queue' => 'sweep', '--once' => true]));
        $this->assertSame([0, 0, 0], $this->keys('sweep'));
        $this->assertSame(0, DB::table('failed_jobs')->count());

        $this->artisan('costing:sweep')->expectsOutputToContain('1 store(s) queued')->assertSuccessful();
        $this->assertSame(1, Queue::size('sweep'));
    }
}
