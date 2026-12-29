<?php

namespace Tests\Feature\RedisAway;

use App\Models\AlertRule;
use App\Services\Admin\Monitoring\AlertKind;
use App\Services\Admin\Monitoring\Checks\SchedulerStaleCheck;
use App\Support\HealthReport;
use Illuminate\Console\Scheduling\CacheEventMutex;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Redis is away: jobs wait in the database and the queue's own workers run them; locks and the scheduler's mutexes hold */
class QueueAndLocksTest extends TestCase
{
    use RefreshDatabase;
    use WithoutRedis;

    protected function setUp(): void
    {
        parent::setUp();
        NotedJob::$ran = [];
        $this->takeRedisAway();
    }

    private function work(string $connection = 'redis', string $queues = 'alerts,default'): void
    {
        $this->artisan('queue:work', ['connection' => $connection, '--queue' => $queues, '--stop-when-empty' => true, '--tries' => 2, '--sleep' => 0, '--memory' => 4096])->assertSuccessful();
    }

    public function test_a_job_is_parked_and_the_same_worker_runs_it(): void
    {
        Bus::dispatch((new NotedJob('first'))->onQueue('default'));
        Bus::dispatch((new NotedJob('alarm'))->onQueue('alerts'));
        Bus::dispatch((new NotedJob('later'))->onQueue('default')->delay(600));
        Bus::dispatch((new NotedJob('sweep'))->onConnection('sweep')->onQueue('sweep'));
        $this->assertSame(['parked:default:alerts' => 1, 'parked:default:default' => 2, 'parked:default:sweep' => 1],
            DB::table('jobs')->selectRaw('queue, count(*) as n')->groupBy('queue')->orderBy('queue')->pluck('n', 'queue')->all());

        $this->newProcess();
        $this->work();
        $this->assertSame(['alarm@alerts#1', 'first@default#1'], NotedJob::$ran);
        $this->work('sweep', 'sweep');
        $this->assertSame('sweep@sweep#1', last(NotedJob::$ran));

        $this->travel(11)->minutes();
        $this->work();
        $this->assertSame('later@default#1', last(NotedJob::$ran));
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_a_failing_job_is_tried_again_and_kept_under_its_own_queue(): void
    {
        Bus::dispatch((new NotedJob('bad', fails: true))->onQueue('alerts'));
        $this->work();
        $this->assertSame(['bad@alerts#1', 'bad@alerts#2'], NotedJob::$ran);
        $this->assertDatabaseHas('failed_jobs', ['queue' => 'alerts', 'connection' => 'redis']);
    }

    public function test_a_lock_is_held_by_one(): void
    {
        $mine = Cache::lock('till', 60);
        $this->assertTrue($mine->get());
        $this->newProcess();
        $theirs = Cache::lock('till', 60);
        $this->assertFalse($theirs->get());
        $this->assertFalse($theirs->release());
        $this->assertTrue($mine->isOwnedByCurrentProcess());
        $this->assertTrue(Cache::restoreLock('till', $mine->owner())->release());
        $this->assertTrue($theirs->get());
        $this->travel(61)->seconds();
        $this->assertTrue($mine->get(), 'an expired lock is free');
        // In a transaction: a refused lock leaves it usable
        DB::transaction(function () use ($theirs) {
            $this->assertFalse($theirs->get());
            $this->assertSame(1, (int) DB::scalar('select 1'));
        });
    }

    public function test_the_scheduler_does_not_run_a_command_twice_at_once(): void
    {
        $event = $this->app->make(Schedule::class)->command('inspire')->everyMinute()->withoutOverlapping(5);
        $mutex = $this->app->make(CacheEventMutex::class);
        $this->assertTrue($mutex->create($event));
        $this->newProcess();
        $again = $this->app->make(CacheEventMutex::class);
        $this->assertTrue($again->exists($event));
        $this->assertFalse($again->create($event));
        $again->forget($event);
        $this->assertTrue($again->create($event));
    }

    public function test_monitoring_does_not_call_a_scheduler_dead_whose_beat_was_in_redis(): void
    {
        AlertRule::ensureAll();
        $this->assertNull($this->app->make(SchedulerStaleCheck::class)->findings(AlertRule::where('kind', AlertKind::SCHEDULER_STALE)->firstOrFail()));
        HealthReport::beat();
        $this->newProcess();
        $this->assertTrue(HealthReport::schedulerIsFresh());
    }

    public function test_the_cache_misses_and_its_counters_count(): void
    {
        $this->assertFalse(Cache::put('a', 1, 60));
        $this->assertNull(Cache::get('a'));
        $this->assertSame('built', Cache::remember('b', 60, fn () => 'built'));
        $this->assertTrue(Cache::add('once', true, 60));
        $this->newProcess();
        $this->assertFalse(Cache::add('once', true, 60));
        $this->assertSame([1, 3], [Cache::increment('n'), Cache::increment('n', 2)]);
        $this->assertTrue(Cache::store('redis_state')->put('kept', ['x' => "\0"], 60));
        $this->assertInstanceOf(Repository::class, Cache::store('redis_state'));
        $this->assertSame(['x' => "\0"], Cache::store('redis_state')->get('kept'));
        $this->expectException(\RedisException::class);
        Cache::store('redis_strict')->get('a');
    }

    public function test_a_server_that_accepts_and_never_answers_is_waited_for_once(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $this->takeRedisAway(['host' => '127.0.0.1', 'port' => (int) substr(strrchr((string) stream_socket_get_name($server, false), ':'), 1)]);
        config(['database.redis_away.read_timeout' => 0.3]);
        foreach ([[0.3, 1.5], [0.0, 0.2]] as [$least, $most]) {
            $this->newProcess();
            $started = microtime(true);
            Bus::dispatch((new NotedJob('one'))->onQueue('default'));
            $took = microtime(true) - $started;
            $this->assertTrue($took >= $least && $took < $most, "{$took} s");
        }
        $this->assertSame(2, DB::table('jobs')->count());
        fclose($server);
    }
}
