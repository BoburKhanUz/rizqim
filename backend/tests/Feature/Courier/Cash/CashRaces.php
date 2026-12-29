<?php

namespace Tests\Feature\Courier\Cash;

use App\Models\Category;
use App\Models\IdempotencyKey;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Feature\AuditLogCleanup;
use Tests\Support\PurgesStores;

/**
 * Phase 7, K2-S3: committed fixtures and real processes at once, each with a connection of its own (as CourierConcurrencyTest).
 */
trait CashRaces
{
    use AuditLogCleanup;
    use CashFixtures;
    use PurgesStores;

    private string $dir;

    protected function setUpRaces(string $limit): void
    {
        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }
        $this->artisan('migrate', ['--force' => true]);
        $this->setUpCash($limit);
        $this->dir = sys_get_temp_dir() . '/rizqim-cash-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $userIds = User::where('store_id', $this->store->id)->pluck('id')->push($this->customer->id)->all();
            IdempotencyKey::where('actor_type', 'user')->whereIn('actor_id', $userIds)->delete();
            DB::table('personal_access_tokens')->whereIn('tokenable_id', $userIds)->delete();
            DB::table('features')->where('scope', Feature::serializeScope($this->store))->delete();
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

    /**
     * Runs $work in $count processes that start at the same moment, while this one holds what $hold locked for $holdUs;
     * $untilAllWait: only until each of them waits for a lock (a wait longer than CashAccounts::WAIT is given up by design, and
     * what the first needs after that counts too).
     *
     * @param  callable(int): string  $work
     * @param  (callable(): mixed)|null  $hold
     * @return list<string> what each returned; `error: …` for one that threw
     */
    protected function race(int $count, callable $work, ?callable $hold = null, int $holdUs = 0, bool $untilAllWait = false): array
    {
        $at = microtime(true) + 0.15;
        $pids = [];
        if ($hold !== null) {
            DB::beginTransaction();
            $hold();
        }
        for ($i = 0; $i < $count; $i++) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork failed');
            if ($pid === 0) {
                // The whole suite's heap (over 1 GB) is inherited: collected at the wrong moment, it keeps a lock for 0.2-0.5 s
                gc_disable();
                static $inherited = [];
                try {
                    $inherited[] = DB::connection()->getPdo();
                    DB::purge();
                    $this->app['auth']->forgetGuards();
                    DB::connection()->getPdo();
                    // A busy machine may pass the moment between a check and the call: the target is always ahead.
                    time_sleep_until(max($at, microtime(true) + 0.001));
                    $result = $work($i);
                } catch (\Throwable $e) {
                    $result = 'error: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine();
                }
                file_put_contents("{$this->dir}/result-{$i}", $result);
                DB::disconnect();
                posix_kill(getmypid(), SIGKILL);
                exit(0);
            }
            $pids[] = $pid;
        }
        if ($hold !== null) {
            $until = microtime(true) + $holdUs / 1_000_000;
            while (($left = $until - microtime(true)) > 0 && !($untilAllWait && $this->waiting() >= $count)) {
                usleep($untilAllWait ? 5_000 : (int) ($left * 1_000_000));
            }
            DB::commit();
        }
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        return array_map(fn (int $i) => (string) @file_get_contents("{$this->dir}/result-{$i}"), range(0, $count - 1));
    }

    /** Connections that wait for a lock now (inside a transaction the view is a snapshot, hence the clearing) */
    private function waiting(): int
    {
        DB::select('SELECT pg_stat_clear_snapshot()');

        return (int) DB::scalar("SELECT count(*) FROM pg_stat_activity WHERE datname = current_database() AND wait_event_type = 'Lock'");
    }

    /** Deadlocks the database has counted: none may be the way two moves of the couriers' cash meet. */
    protected function deadlocks(): int
    {
        return (int) DB::scalar('SELECT deadlocks FROM pg_stat_database WHERE datname = current_database()');
    }
}
