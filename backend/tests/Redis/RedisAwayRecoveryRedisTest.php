<?php

namespace Tests\Redis;

use App\Domain\Marketplace\MarketplaceRevision;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Jobs\CostSoldLines;
use App\Services\Auth\PermissionService;
use App\Services\Auth\ReferralService;
use App\Support\RedisAway\Outage;
use App\Support\RedisAway\Recovery;
use Illuminate\Bus\UniqueLock;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Process;
use RedisException;
use Tests\Feature\RedisAway\NotedJob;

/**
 * Redis goes away and comes back (App\Support\RedisAway): what was to be forgotten meanwhile is deleted before anybody
 * reads Redis again, counters and lockouts move over, jobs go into their queue once. The outage is the mark alone; the
 * server is there all the time, so the test sees what an outage must not touch.
 */
class RedisAwayRecoveryRedisTest extends RedisTestCase
{
    /** @var array<string, string> storage folders of the containers */
    private array $containers = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.limiter' => 'redis_state', 'realtime.revision_store' => 'redis_strict', 'marketplace.cache_store' => 'redis_strict']);
        NotedJob::$ran = [];
    }

    protected function tearDown(): void
    {
        try {
            $this->full(false);
            $this->app->useStoragePath(base_path('storage'));
            array_map(File::deleteDirectory(...), $this->containers);
        } finally {
            parent::tearDown();
        }
    }

    private function goAway(): void
    {
        Outage::of('default')->trip(Outage::GONE, new RedisException('Connection refused'));
    }

    /** The code after this runs as a new process in this container, which knows only its own marks */
    private function container(string $name): string
    {
        $folder = $this->containers[$name] ??= sys_get_temp_dir() . '/redis-away-' . getmypid() . '-' . $name;
        foreach (['framework/views', 'framework/cache/data', 'logs'] as $sub) {
            File::ensureDirectoryExists("{$folder}/{$sub}");
        }
        $this->app->useStoragePath($folder);
        $this->lookAgain();
        $this->newProcess();

        return $folder;
    }

    private function owed(): int
    {
        return DB::table('cache')->where('key', 'like', 'redis-%')->count();
    }

    private function full(bool $on): void
    {
        $this->server()->config('SET', 'maxmemory', $on ? '1' : '0');
    }

    private function server(): \Redis
    {
        $redis = new \Redis;
        $redis->connect((string) config('database.redis.default.host'), (int) config('database.redis.default.port'));
        if (config('database.redis.default.password')) {
            $redis->auth(config('database.redis.default.password'));
        }

        return $redis;
    }

    public function test_a_permission_taken_away_during_the_outage_does_not_come_back_with_redis(): void
    {
        $store = \App\Models\Store::create(['name' => "Do'kon", 'slug' => 'dokon', 'is_active' => true]);
        $cashier = \App\Models\User::factory()->create(['role' => UserRole::CASHIER, 'store_id' => $store->id]);
        $permissions = $this->app->make(PermissionService::class);
        $this->assertTrue($permissions->has($cashier, Permission::POS_TAKE_PAYMENT)); // Redis has it now
        $key = config('cache.prefix') . "permissions:overrides:store_{$store->id}";
        $this->assertSame(1, (int) Redis::connection('cache')->exists($key));

        $this->goAway();
        $permissions->setOverride($store, UserRole::CASHIER, Permission::POS_TAKE_PAYMENT, false);
        $this->assertFalse($permissions->has($cashier->fresh(), Permission::POS_TAKE_PAYMENT));

        $this->assertSame(['away' => false, 'jobs' => 0], Recovery::catchUp(5));
        $this->assertNull(Outage::of('default')->state());
        $this->assertFalse($permissions->has($cashier->fresh(), Permission::POS_TAKE_PAYMENT));
        $this->assertSame(0, DB::table('cache')->where('key', 'like', 'redis-%')->count());
    }

    public function test_counters_are_added_up_and_what_is_newer_replaces(): void
    {
        $state = Cache::store('redis_state');
        $state->put('tries', 0, 600);
        $state->increment('tries', 4);
        $state->put('lock', ['failures' => 1], 600);
        $state->put('till', 5, 600);
        $this->goAway();
        $state->add('tries', 0, 600);
        $state->increment('tries', 2);
        $state->put('lock', ['failures' => 5], 600);
        $state->put('ticket', 'abc', 600);
        $state->put('till', 7, 600);
        Recovery::catchUp(5);

        $this->assertSame(6, (int) $state->get('tries'));
        $this->assertSame(['failures' => 5], $state->get('lock'));
        $this->assertSame('abc', $state->get('ticket'));
        $this->assertSame(7, (int) $state->get('till'), 'an id is no count');
        $this->assertGreaterThan(500, (int) Redis::connection('cache')->ttl(config('cache.prefix') . 'ticket'));
    }

    public function test_parked_jobs_go_into_their_queue_once(): void
    {
        $this->goAway();
        Bus::dispatch((new NotedJob('alarm'))->onQueue('alerts'));
        Bus::dispatch((new NotedJob('tomorrow'))->onQueue('default')->delay(600));
        $this->assertSame(2, Recovery::parked());
        $this->artisan('redis:catch-up')->expectsOutputToContain("navbatga o'tkazildi: 2")->assertSuccessful();
        $this->assertSame(0, Recovery::parked());
        $this->artisan('redis:catch-up')->expectsOutputToContain("navbatga o'tkazildi: 0");

        $this->assertSame([1, 0], [Queue::connection('redis')->pendingSize('alerts'), Queue::connection('redis')->pendingSize('default')]);
        $this->assertSame(1, Queue::connection('redis')->delayedSize('default'));
        $this->artisan('queue:work', ['connection' => 'redis', '--queue' => 'alerts,default', '--stop-when-empty' => true, '--memory' => 4096]);
        $this->assertSame(['alarm@alerts#1'], NotedJob::$ran);
    }

    public function test_a_lock_of_redis_released_during_the_outage_is_free_afterwards_and_one_taken_meanwhile_holds(): void
    {
        $before = Cache::lock('before', 600);
        $this->assertTrue($before->get());
        $this->goAway();
        $this->assertTrue($before->release());
        $meanwhile = Cache::lock('meanwhile', 600);
        $this->assertTrue($meanwhile->get());
        Recovery::catchUp(5);

        $this->assertTrue(Cache::lock('before', 600)->get());
        $this->assertFalse(Cache::lock('meanwhile', 600)->get());
        $this->assertTrue($meanwhile->release());
        $this->assertTrue(Cache::lock('meanwhile', 600)->get());
    }

    public function test_a_full_redis_is_left_alone_for_writes_and_its_jobs_still_run(): void
    {
        Bus::dispatch((new NotedJob('old'))->onQueue('default'));
        $this->full(true);
        Bus::dispatch((new NotedJob('new'))->onQueue('default'));
        $this->assertSame(Outage::FULL, Outage::of('default')->state());
        $this->assertSame(1, Recovery::parked());
        $this->assertSame(1, Cache::store('redis_state')->increment('n'));
        $this->assertTrue(Recovery::catchUp(5)['away'], 'a full Redis answers PING and is still away');

        $this->artisan('queue:work', ['connection' => 'redis', '--queue' => 'default', '--stop-when-empty' => true, '--memory' => 4096]);
        $this->assertSame(['old@default#1', 'new@default#1'], NotedJob::$ran);

        $this->full(false);
        $this->assertFalse(Recovery::catchUp(5)['away']);
    }

    public function test_a_change_token_touched_during_the_outage_is_not_read_again(): void
    {
        $revisions = $this->app->make(\App\Domain\Realtime\ChangeRevision::class);
        $token = $revisions->branch(7);
        $this->goAway();
        DB::transaction(fn () => $revisions->touchBranch(7));
        Recovery::catchUp(5);
        $this->app->forgetInstance(\App\Domain\Realtime\ChangeRevision::class);
        $this->assertNull($this->app->make(\App\Domain\Realtime\ChangeRevision::class)->peekBranch(7));
        $this->assertNotSame($token, $this->app->make(\App\Domain\Realtime\ChangeRevision::class)->branch(7));
    }

    /**
     * Real processes, each a container of its own with a mark of its own, find Redis back at the same moment. A referrer's
     * id stays the id (it was added to itself once: 57 became 114), a count is added to what Redis had, once.
     */
    public function test_several_processes_bring_everything_back_once(): void
    {
        // Written past the test's transaction: the processes must see it
        config(['database.connections.beside' => config('database.connections.' . config('database.default')), 'cache.stores.database.connection' => 'beside']);
        $referrals = $this->app->make(ReferralService::class);
        $marked = [$this->container('web'), $this->container('worker'), $this->container('scheduler'), $this->container('sweep')];
        try {
            for ($round = 1; $round <= 10; $round++) {
                foreach (array_keys($this->containers) as $name) {
                    $this->container($name);
                    $this->goAway();
                }
                $server = $this->server();
                $server->select((int) config('database.redis.cache.database'));
                $server->flushDB();
                for ($i = 0; $i < 60; $i++) {
                    $server->setex(config('database.redis.options.prefix') . config('cache.prefix') . "count{$i}", 600, '10');
                    $referrals->storePendingReferral("90{$i}", 57 + $i);
                    Cache::store('redis_state')->add("count{$i}", 0, 600);
                    Cache::store('redis_state')->increment("count{$i}", 3);
                }
                $this->assertSame(180, DB::connection('beside')->table('cache')->where('key', 'like', 'redis-%')->count());

                $pool = Process::pool(function ($pool) use ($marked) {
                    foreach ($marked as $folder) {
                        $pool->path(base_path())->env([
                            'LARAVEL_STORAGE_PATH' => $folder, 'APP_ENV' => 'testing', 'LOG_CHANNEL' => 'null', 'CACHE_STORE' => 'redis', 'QUEUE_CONNECTION' => 'redis',
                            'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => DB::connection('beside')->getDatabaseName(),
                            'REDIS_DB' => config('database.redis.default.database'), 'REDIS_CACHE_DB' => config('database.redis.cache.database'),
                            'CACHE_PREFIX' => config('cache.prefix'), 'REDIS_PREFIX' => config('database.redis.options.prefix'),
                        ])->command([PHP_BINARY, 'artisan', 'redis:catch-up', '--seconds=5']);
                    }
                })->start()->wait();
                foreach ($pool->collect() as $result) {
                    $this->assertStringContainsString("navbatga o'tkazildi", $result->output() . $result->errorOutput());
                }

                $this->container('web');
                $this->assertNull(Outage::of('default')->state());
                $state = Cache::store('redis_state');
                for ($i = 0; $i < 60; $i++) {
                    $this->assertSame([57 + $i, 13], [(int) $state->get($referrals->pendingKey("90{$i}")), (int) $state->get("count{$i}")], "round {$round}, {$i}");
                }
                $this->assertSame(0, DB::connection('beside')->table('cache')->where('key', 'like', 'redis-%')->count());
            }
        } finally {
            DB::connection('beside')->table('cache')->where('key', 'like', 'redis-%')->delete();
            DB::purge('beside');
        }
    }

    public function test_one_settles_at_a_time_and_the_others_keep_their_mark(): void
    {
        $this->goAway();
        Cache::store('redis_state')->put('referrer', 57, 600);
        config(['database.connections.beside' => config('database.connections.' . config('database.default'))]);
        $other = DB::connection('beside');
        $other->beginTransaction();
        $other->select('SELECT pg_advisory_xact_lock(?)', [crc32('redis-away:settle')]);
        try {
            $this->assertTrue(Recovery::catchUp(1)['away'], 'Redis is not read before all is paid');
            $this->assertSame(Outage::GONE, Outage::of('default')->state());
            $this->assertSame(2, $this->owed());
        } finally {
            $other->rollBack();
            DB::purge('beside');
        }
        $this->assertFalse(Recovery::catchUp(1)['away']);
        $this->assertSame(57, (int) Cache::store('redis_state')->get('referrer'));
        $this->assertSame(0, $this->owed());
    }

    /** What was written to Redis stays there, the rows stay in the database: the next one brings them again */
    public function test_who_dies_half_way_neither_loses_nor_doubles(): void
    {
        $state = Cache::store('redis_state');
        $state->put('tries', 0, 600);
        $state->increment('tries', 10);
        $this->goAway();
        $state->add('tries', 0, 600);
        $state->increment('tries', 3);
        $state->put('referrer', 57, 600);
        $dies = true;
        DB::connection()->beforeExecuting(function (string $sql, array $bindings) use (&$dies) {
            if ($dies && str_starts_with($sql, 'delete from "cache"') && str_contains((string) json_encode($bindings), 'redis-count:')) {
                throw new \RuntimeException('killed');
            }
        });
        try {
            Recovery::catchUp(1);
            $this->fail('it was to die');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('killed', $e->getMessage());
        }
        $dies = false;
        $server = $this->server();
        $server->select((int) config('database.redis.cache.database'));
        $this->assertSame('13', $server->get(config('database.redis.options.prefix') . config('cache.prefix') . 'tries'), 'it was in Redis already');
        $this->assertSame(Outage::GONE, Outage::of('default')->state());
        $state->increment('tries', 2); // still counted in the database

        $this->assertFalse(Recovery::catchUp(1)['away']);
        $this->assertSame([15, 57], [(int) $state->get('tries'), (int) $state->get('referrer')]);
        $this->assertSame(0, $this->owed());
    }

    /** One container alone lost sight of Redis for a moment; the worker's never noticed and ends the job */
    public function test_a_blip_seen_by_one_container_does_not_stop_a_unique_job(): void
    {
        $this->container('scheduler');
        $this->goAway();
        $this->assertTrue((new UniqueLock(Cache::driver()))->acquire(new CostSoldLines(7)));
        Recovery::catchUp(5);

        $this->container('worker');
        (new UniqueLock(Cache::driver()))->release(new CostSoldLines(7));

        $this->container('scheduler');
        $this->assertTrue((new UniqueLock(Cache::driver()))->acquire(new CostSoldLines(7)), 'the next sweep of the store is refused');
    }

    /** REDIS_AWAY_GUARD=false: no marks at all */
    public function test_with_the_guard_off_a_lock_taken_in_the_database_is_released_by_another_process(): void
    {
        $port = config('database.redis.default.port');
        $guard = fn (int|string $port, bool $on) => config(['database.redis.default.port' => $port, 'database.redis.cache.port' => $port, 'database.redis.default.guard' => $on, 'database.redis.cache.guard' => $on]);
        try {
            $guard(1, false);
            $this->container('worker');
            $this->assertTrue((new UniqueLock(Cache::driver()))->acquire(new CostSoldLines(7)));
            $this->container('worker');
            (new UniqueLock(Cache::driver()))->release(new CostSoldLines(7));
            $this->assertTrue((new UniqueLock(Cache::driver()))->acquire(new CostSoldLines(7)));
        } finally {
            $guard($port, true);
            $this->container('worker');
        }
    }

    public function test_an_ordinary_lock_costs_no_query_and_the_end_of_a_unique_job_one(): void
    {
        DB::enableQueryLog();
        $lock = Cache::lock('ordinary', 60);
        $this->assertTrue($lock->get());
        $this->assertTrue($lock->release());
        $this->assertCount(0, DB::getQueryLog());

        (new UniqueLock(Cache::driver()))->acquire(new CostSoldLines(7));
        (new UniqueLock(Cache::driver()))->release(new CostSoldLines(7));
        $this->assertCount(1, DB::getQueryLog());
        $this->assertStringStartsWith('delete from "cache_locks" where "key" = ', DB::getQueryLog()[0]['query']);
    }

    /** `docker compose up -d` makes a new container: no mark. docker/entrypoint.sh runs the command before it serves */
    public function test_a_new_container_pays_before_it_serves(): void
    {
        $store = \App\Models\Store::create(['name' => "Do'kon", 'slug' => 'dokon', 'is_active' => true]);
        $cashier = \App\Models\User::factory()->create(['role' => UserRole::CASHIER, 'store_id' => $store->id]);
        $this->container('web');
        $this->assertTrue($this->app->make(PermissionService::class)->has($cashier, Permission::POS_TAKE_PAYMENT));
        $this->goAway();
        $this->app->make(PermissionService::class)->setOverride($store, UserRole::CASHIER, Permission::POS_TAKE_PAYMENT, false);

        $this->container('web-new');
        $this->artisan('redis:catch-up', ['--seconds' => 5])->assertSuccessful();
        $this->assertFalse($this->app->make(PermissionService::class)->has($cashier->fresh(), Permission::POS_TAKE_PAYMENT));

        $script = (string) file_get_contents(base_path('docker/entrypoint.sh'));
        $this->assertMatchesRegularExpression('/^as_app timeout \d+ php artisan redis:catch-up --seconds=\d+ \\\\\n    \|\| echo /m', $script, 'bounded, and never stops the start');
        $this->assertGreaterThan(strpos($script, 'php artisan migrate --force'), strpos($script, 'redis:catch-up --seconds'));
        $this->assertLessThan(strrpos($script, 'exec "$@"'), strpos($script, 'redis:catch-up --seconds'));
    }

    public function test_a_full_redis_does_not_keep_an_old_directory_token(): void
    {
        $this->container('web');
        $old = $this->app->make(MarketplaceRevision::class)->directory();
        $this->full(true);
        $this->app->make(MarketplaceRevision::class)->touchDirectory();
        $this->assertSame(Outage::FULL, Outage::of('default')->state());
        $this->container('web-other');
        $this->assertNotSame($old, $this->app->make(MarketplaceRevision::class)->directory(), 'the old documents are served on');
    }

    /** SETEX refused between MULTI and EXEC: the connection must not stay in the transaction */
    public function test_a_put_many_refused_by_a_full_redis_leaves_the_connection_usable(): void
    {
        foreach (['redis', 'redis_strict'] as $name) {
            $store = Cache::store($name);
            $store->put('k', 'v', 600);
            $this->full(true);
            rescue(fn () => $store->putMany(['a' => 1, 'b' => 2], 60), report: false);
            $this->assertSame(\Redis::ATOMIC, Redis::connection('cache')->client()->getMode());
            $this->full(false);
            $this->assertFalse(Recovery::catchUp(5)['away']);
            $this->assertSame('v', $store->get('k'), $name);
            $this->assertNull($store->get('nothing'));
        }
    }

    public function test_a_redis_that_only_reads_is_treated_as_full(): void
    {
        $server = $this->server();
        $server->rawCommand('REPLICAOF', '127.0.0.1', '1');
        try {
            $this->assertSame(1, Cache::store('redis_state')->increment('n'));
            $this->assertSame(Outage::FULL, Outage::of('default')->state());
            $this->assertTrue(Recovery::catchUp(2)['away']);
        } finally {
            $server->rawCommand('REPLICAOF', 'NO', 'ONE');
        }
        $this->assertFalse(Recovery::catchUp(2)['away']);
        $this->assertSame(1, (int) Cache::store('redis_state')->get('n'));
    }

    /** Commands and workers wait 5 s for an answer, not PHP's 60, and longer than a worker asks Redis to wait */
    public function test_a_command_does_not_wait_a_minute_for_a_redis_that_says_nothing(): void
    {
        $this->assertSame(5.0, (float) Redis::connection('default')->client()->getReadTimeout());
        config(['queue.connections.redis.block_for' => 20]);
        $this->newProcess();
        $this->assertSame(25.0, (float) Redis::connection('default')->client()->getReadTimeout());
        $this->assertNull(Redis::connection('default')->command('blpop', [['nothing'], 6]) ?: null);
        $this->assertNull(Outage::of('default')->state());
    }
}
