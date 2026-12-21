<?php

namespace Tests\Feature\Analytics\Customers;

use App\Domain\Analytics\Customers\PlatformCustomerRollup;
use App\Domain\Analytics\Customers\StoreCustomerRollup;
use App\Enums\OrderStatus;
use App\Jobs\RefreshCustomerStatsJob;
use App\Jobs\RefreshPlatformCustomerStatsJob;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantRls;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Tenancy\TenantRlsPolicyTest;
use Tests\TestCase;

/**
 * T4 step 13 (design sections 1, 4 and 8, "Jobs"): the jobs, the commands that queue them, the backfills, the schedule
 * and the flag analytics.customers.enabled. Runs as the application role (plain DML, no DDL): under the split roles
 * (CI job tests-app-role, TENANT_RLS=1) it also proves the writers need nothing but the login role.
 */
class CustomerRollupJobsTest extends TestCase
{
    use CustomerRollupFixtures;
    use RefreshDatabase;

    /** @var array{stores: list<\App\Models\Store>} */
    private array $world;

    protected function setUp(): void
    {
        parent::setUp();
        config(['analytics.customers.enabled' => true]);
    }

    /** Two stores, customers of each and of both, old and recent orders, ledger commission; the clock ends on a night */
    private function seedWorld(): void
    {
        $a = $this->rollupStore('Birinchi');
        $b = $this->rollupStore('Ikkinchi', 'Europe/London');
        $this->moveTo('2026-07-01 09:00');
        $customers = array_map(fn () => $this->rollupCustomer(), range(1, 5));
        $this->placed($a, $customers[0], '2026-07-10 12:00', '10000.00');
        $this->placed($a, $customers[1], '2026-08-01 12:00', '20000.00');
        $this->placed($b, $customers[1], '2026-11-25 12:00', '30000.00');
        $this->placed($b, $customers[2], '2026-10-31 23:30', '40000.00');
        $this->placed($a, $customers[2], '2026-11-26 12:00', '50000.00');
        $this->moveTo('2026-11-27 12:00');
        $this->cashOrder($a, '60000.00', '6000.00', ['user_id' => $customers[3]->id]);
        $this->onlineOrder($b, 'click', '70000.00', '7000.00', $customers[4]);
        $this->moveTo('2026-11-30 01:13');
        $this->world = ['stores' => [$a, $b]];
    }

    public function test_the_commands_queue_the_jobs_on_reports_and_their_rows_are_the_backfills_rows(): void
    {
        $this->seedWorld();
        [$a, $b] = $this->world['stores'];

        // The backfill: the incremental code with a wider scope, in this process
        $this->artisan('analytics:customers-backfill', ['--dry-run' => true])
            ->expectsOutputToContain("store {$a->id}: 4 customer(s) from 4 delivered order(s); 0 row(s) now")
            ->expectsOutputToContain('dry run: nothing written')->assertSuccessful();
        $this->artisan('analytics:platform-customers-backfill', ['--dry-run' => true])
            ->expectsOutputToContain('5 customer row(s) would be written from 7 delivered order(s); 0 row(s) now')->assertSuccessful();
        $this->assertSame([0, 0], [DB::table('store_customer_stats')->count(), DB::table('platform_customer_stats')->count()]);

        $this->artisan('analytics:customers-backfill')->expectsOutputToContain('2 store(s) rebuilt: 7 customer row(s)')->assertSuccessful();
        $this->artisan('analytics:platform-customers-backfill')->expectsOutputToContain('5 customer row(s) and')->assertSuccessful();
        $backfilled = [$this->storeRows(), $this->platformRows()];
        $this->assertCount(7, $backfilled[0][0]);
        $this->assertSame('13000.00', (string) DB::table('platform_customer_stats')->sum('commission'));

        // The Sunday run through the queue (sync here): the same rows
        DB::table('store_customer_stats')->delete();
        DB::table('store_cohort_stats')->delete();
        DB::table('platform_customer_stats')->delete();
        DB::table('platform_cohort_stats')->delete();
        $this->artisan('analytics:customers-refresh', ['--full' => true])->expectsOutputToContain('2 store(s) queued for the customer rollup (full)')->assertSuccessful();
        $this->artisan('analytics:platform-customers-refresh', ['--full' => true])->assertSuccessful();
        $this->assertSame($backfilled, [$this->storeRows(), $this->platformRows()], 'full run = backfill');

        // The nightly run over them changes nothing, and one store alone can be rebuilt
        $this->artisan('analytics:customers-refresh')->expectsOutputToContain('2 store(s) queued for the customer rollup')->assertSuccessful();
        $this->artisan('analytics:platform-customers-refresh')->assertSuccessful();
        $this->artisan('analytics:customers-backfill', ['--store' => $b->id])->expectsOutputToContain('1 store(s) rebuilt: 3 customer row(s)')->assertSuccessful();
        $this->artisan('analytics:customers-backfill', ['--after' => $a->id])->expectsOutputToContain('1 store(s) rebuilt')->assertSuccessful();
        $this->artisan('analytics:platform-customers-backfill', ['--after' => 1])->assertSuccessful();
        $this->assertSame($backfilled, [$this->storeRows(), $this->platformRows()]);
        $this->artisan('analytics:customers-backfill', ['--store' => 987654])->assertExitCode(2);

        // What is queued, and where
        Queue::fake();
        $this->artisan('analytics:customers-refresh', ['--full' => true])->assertSuccessful();
        $this->artisan('analytics:platform-customers-refresh')->assertSuccessful();
        Queue::assertPushedOn('reports', RefreshCustomerStatsJob::class, fn (RefreshCustomerStatsJob $job) => $job->storeIds === [$a->id, $b->id] && $job->full);
        Queue::assertPushedOn('reports', RefreshPlatformCustomerStatsJob::class, fn (RefreshPlatformCustomerStatsJob $job) => !$job->full && $job->afterUserId === 0 && $job->months === null);
        Queue::assertCount(2);
    }

    public function test_a_platform_run_is_a_chain_of_jobs_customers_then_one_cohort_month_each(): void
    {
        $this->seedWorld();
        Queue::fake();

        (new RefreshPlatformCustomerStatsJob(true))->handle(app(PlatformCustomerRollup::class));
        $this->assertSame(5, DB::table('platform_customer_stats')->count());
        $this->assertSame(0, DB::table('platform_cohort_stats')->count(), 'the cells are the next jobs');
        $months = ['2026-07-01', '2026-08-01', '2026-09-01', '2026-10-01', '2026-11-01'];
        Queue::assertPushed(RefreshPlatformCustomerStatsJob::class, fn (RefreshPlatformCustomerStatsJob $job) => $job->full && $job->months === $months && $job->startedAt === $this->utc('2026-11-30 01:13'));
        Queue::assertCount(1);

        (new RefreshPlatformCustomerStatsJob(true, 0, $this->utc('2026-11-30 01:13'), $months))->handle(app(PlatformCustomerRollup::class));
        $this->assertSame(['2026-07-01'], DB::table('platform_cohort_stats')->distinct()->pluck('cohort_month')->all());
        Queue::assertPushed(RefreshPlatformCustomerStatsJob::class, fn (RefreshPlatformCustomerStatsJob $job) => $job->months === array_slice($months, 1));

        (new RefreshPlatformCustomerStatsJob(true, 0, $this->utc('2026-11-30 01:13'), ['2026-11-01']))->handle(app(PlatformCustomerRollup::class));
        Queue::assertCount(2);
    }

    public function test_with_the_flag_off_the_jobs_and_commands_send_no_query_and_queue_nothing(): void
    {
        $this->seedWorld();
        config(['analytics.customers.enabled' => false]);
        Queue::fake();
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            $queries[] = $query->sql;
        });

        (new RefreshCustomerStatsJob([$this->world['stores'][0]->id], true))->handle(app(StoreCustomerRollup::class));
        (new RefreshPlatformCustomerStatsJob(true))->handle(app(PlatformCustomerRollup::class));
        (new RefreshPlatformCustomerStatsJob(false, 0, null, ['2026-11-01']))->handle(app(PlatformCustomerRollup::class));
        $this->artisan('analytics:customers-refresh')->expectsOutputToContain('is off: nothing queued')->assertSuccessful();
        $this->artisan('analytics:customers-refresh', ['--full' => true])->assertSuccessful();
        $this->artisan('analytics:platform-customers-refresh', ['--full' => true])->expectsOutputToContain('is off: nothing queued')->assertSuccessful();
        $this->artisan('analytics:customers-backfill')->expectsOutputToContain('nothing written')->assertExitCode(1);
        $this->artisan('analytics:platform-customers-backfill')->expectsOutputToContain('nothing written')->assertExitCode(1);

        $this->assertSame([], $queries);
        Queue::assertNothingPushed();
        $this->assertSame(0, DB::table('store_customer_stats')->count() + DB::table('platform_customer_stats')->count());
    }

    public function test_one_stores_failure_does_not_stop_the_others_and_fails_the_job(): void
    {
        $this->seedWorld();
        [$a, $b] = $this->world['stores'];
        $middle = $this->rollupStore('Yiqiladi');
        // The middle store's transaction fails at its first statement
        DB::listen(function (QueryExecuted $query) use ($middle) {
            if ($query->bindings === ['store_customer_stats:' . $middle->id]) {
                throw new \LogicException('no lock today');
            }
        });
        $job = new RefreshCustomerStatsJob([$a->id, $middle->id, $b->id], true);
        try {
            $job->handle(app(StoreCustomerRollup::class));
            $this->fail('the job reports the failure');
        } catch (\RuntimeException $e) {
            $this->assertSame("Customer rollup failed for store(s) {$middle->id}", $e->getMessage());
        }
        $this->assertSame([$a->id, $b->id], DB::table('store_customer_stats')->distinct()->orderBy('store_id')->pluck('store_id')->all());
    }

    /**
     * Review A S2: a store's failure is logged by its class and SQLSTATE only. The driver's message names the customer
     * ("Key (store_id, user_id)=(12, 345) already exists") and the statement's bindings: neither goes to the log.
     */
    public function test_a_stores_failure_is_logged_without_the_drivers_message(): void
    {
        $this->seedWorld();
        [$a] = $this->world['stores'];
        $customerId = (int) DB::table('orders')->where('store_id', $a->id)->where('status', 'delivered')->value('user_id');
        // The run's INSERT meets a row written after its DELETE: a real unique violation, whose message names the customer
        $raced = false;
        DB::listen(function (QueryExecuted $query) use (&$raced, $a, $customerId) {
            if (!$raced && str_starts_with($query->sql, 'delete from "store_customer_stats"')) {
                $raced = true;
                DB::table('store_customer_stats')->insert(['store_id' => $a->id, 'user_id' => $customerId, 'first_order_at' => now(), 'last_order_at' => now(), 'first_channel' => 'telegram', 'computed_at' => now()]);
            }
        });
        $logged = [];
        Log::listen(function ($message) use (&$logged) {
            $logged[] = [$message->level, $message->message, $message->context];
        });

        try {
            (new RefreshCustomerStatsJob([$a->id], true))->handle(app(StoreCustomerRollup::class));
            $this->fail('the job reports the failure');
        } catch (\RuntimeException $e) {
            $this->assertSame("Customer rollup failed for store(s) {$a->id}", $e->getMessage());
        }

        $this->assertCount(1, $logged);
        $this->assertSame(['error', 'Customer rollup failed for a store'], [$logged[0][0], $logged[0][1]]);
        $this->assertSame(['store_id' => $a->id, 'full' => true, 'exception' => \Illuminate\Database\UniqueConstraintViolationException::class, 'sqlstate' => '23505'], $logged[0][2]);
        $this->assertStringNotContainsString('Key (', json_encode($logged));
    }

    /**
     * Reviews A N4 / B 4: a job that has worked for BUDGET_SECONDS queues the stores it has not reached as a new job
     * and ends, instead of being killed at its timeout with the rest of its stores silently skipped. The full run
     * goes in smaller jobs. A job that dies anyway logs the stores it had not finished.
     */
    public function test_a_job_out_of_its_time_budget_queues_the_stores_it_did_not_reach(): void
    {
        $this->seedWorld();
        [$a, $b] = $this->world['stores'];
        $c = $this->rollupStore('Uchinchi');
        $this->placed($c, $this->rollupCustomer(), '2026-11-29 12:00');
        $this->moveTo('2026-11-30 01:13');
        Queue::fake();
        $logged = [];
        Log::listen(function ($message) use (&$logged) {
            $logged[] = [$message->level, $message->message, $message->context];
        });
        // The first store takes longer than the budget
        $slow = true;
        DB::listen(function (QueryExecuted $query) use ($a, &$slow) {
            if ($slow && $query->bindings === ['store_customer_stats:' . $a->id]) {
                $slow = false;
                $this->travel(RefreshCustomerStatsJob::BUDGET_SECONDS + 1)->seconds();
            }
        });

        (new RefreshCustomerStatsJob([$a->id, $b->id, $c->id], true))->handle(app(StoreCustomerRollup::class));

        $this->assertSame([$a->id], DB::table('store_customer_stats')->distinct()->pluck('store_id')->all(), 'the first store is always done');
        Queue::assertPushedOn('reports', RefreshCustomerStatsJob::class, fn (RefreshCustomerStatsJob $job) => $job->storeIds === [$b->id, $c->id] && $job->full);
        Queue::assertCount(1);
        $this->assertSame([['info', 'Customer rollup: time budget spent, the remaining stores are queued again', ['store_ids' => [$b->id, $c->id], 'full' => true]]], $logged);

        // Within the budget: every store, nothing queued
        Queue::fake();
        (new RefreshCustomerStatsJob([$b->id, $c->id], true))->handle(app(StoreCustomerRollup::class));
        Queue::assertNothingPushed();
        $this->assertSame(3, DB::table('store_customer_stats')->distinct()->count('store_id'));

        // Killed at the timeout while on the second of three stores: the log names the two it had not finished
        $logged = [];
        $job = new RefreshCustomerStatsJob([$a->id, $b->id, $c->id]);
        DB::listen(function (QueryExecuted $query) use ($b, $job) {
            if ($query->bindings === ['store_customer_stats:' . $b->id]) {
                $job->failed(new \Illuminate\Queue\TimeoutExceededException('App\Jobs\RefreshCustomerStatsJob has timed out.'));
            }
        });
        $job->handle(app(StoreCustomerRollup::class));
        $this->assertSame([['error', 'Customer rollup job failed: these stores were not finished', ['store_ids' => [$b->id, $c->id], 'full' => false, 'exception' => \Illuminate\Queue\TimeoutExceededException::class]]], $logged);

        // The Sunday run queues smaller jobs than the nightly one
        $this->assertLessThan(RefreshCustomerStatsJob::MAX_STORES, RefreshCustomerStatsJob::FULL_STORES);
        foreach (range(1, RefreshCustomerStatsJob::FULL_STORES) as $n) {
            $this->rollupStore("Do'kon {$n}");
        }
        Queue::fake();
        $this->artisan('analytics:customers-refresh', ['--full' => true])->assertSuccessful();
        Queue::assertPushed(RefreshCustomerStatsJob::class, 2);
        Queue::assertPushed(RefreshCustomerStatsJob::class, fn (RefreshCustomerStatsJob $job) => count($job->storeIds) === RefreshCustomerStatsJob::FULL_STORES);
    }

    /**
     * Review B 3: a step of the platform's chain is tried three times (every step is delete + insert under the lock:
     * a second try writes the same rows and queues the same next step), and the end of a run is logged, so "no
     * completion line this morning" can be alerted on.
     */
    public function test_a_platform_step_is_retried_and_the_end_of_a_run_is_logged(): void
    {
        $job = new RefreshPlatformCustomerStatsJob(true);
        $this->assertSame(3, $job->tries);
        $this->assertSame([30, 120], $job->backoff);
        $this->assertTrue($job->failOnTimeout);

        $this->seedWorld();
        Queue::fake();
        $logged = [];
        Log::listen(function ($message) use (&$logged) {
            $logged[] = [$message->level, $message->message, $message->context];
        });
        $rollup = app(PlatformCustomerRollup::class);
        $startedAt = $this->utc('2026-11-30 01:13');

        // A step run twice (the first try died after its work): the same rows, the same next step
        (new RefreshPlatformCustomerStatsJob(true))->handle($rollup);
        $rows = $this->platformRows();
        (new RefreshPlatformCustomerStatsJob(true))->handle($rollup);
        $this->assertSame($rows, $this->platformRows());
        Queue::assertPushed(RefreshPlatformCustomerStatsJob::class, 2);
        (new RefreshPlatformCustomerStatsJob(true, 0, $startedAt, ['2026-10-01', '2026-11-01']))->handle($rollup);
        $cells = $this->platformRows()[1];
        (new RefreshPlatformCustomerStatsJob(true, 0, $startedAt, ['2026-10-01', '2026-11-01']))->handle($rollup);
        $this->assertSame($cells, $this->platformRows()[1]);
        $this->assertSame([], $logged, 'not finished yet');

        // The last month ends the run
        Queue::fake();
        (new RefreshPlatformCustomerStatsJob(true, 0, $startedAt, ['2026-11-01']))->handle($rollup);
        Queue::assertNothingPushed();
        $this->assertSame([['info', 'Platform customer rollup finished', ['full' => true, 'started_at' => $startedAt]]], $logged);

        // A step that failed for good is logged by its class only
        $logged = [];
        (new RefreshPlatformCustomerStatsJob(false, 5000, $startedAt))->failed(new \RuntimeException('duplicate key: Key (user_id)=(77)'));
        $this->assertSame([['error', 'Platform customer rollup stopped: a step failed', ['full' => false, 'started_at' => $startedAt, 'after_user_id' => 5000, 'months_left' => null, 'exception' => \RuntimeException::class, 'sqlstate' => null]]], $logged);
    }

    /**
     * Review B 2, through the queue: a nightly chain whose batch saw a customer change cohort (an old first order
     * refunded) carries the month along and rewrites the cells from it: the rows are the full run's.
     */
    public function test_a_nightly_chain_rewrites_the_months_since_a_cohort_that_moved(): void
    {
        $queue = Queue::getFacadeRoot();
        $this->seedWorld();
        [$a] = $this->world['stores'];
        $mover = $this->rollupCustomer();
        $oldFirst = $this->placed($a, $mover, '2026-08-05 12:00', '11000.00');
        $this->placed($a, $mover, '2026-09-05 12:00', '12000.00');
        $this->placed($a, $mover, '2026-11-28 12:00', '13000.00');
        $this->moveTo('2026-11-30 01:13');
        $this->artisan('analytics:platform-customers-refresh', ['--full' => true])->assertSuccessful();
        $oldFirst->forceFill(['status' => OrderStatus::REFUNDED])->saveQuietly();
        $this->moveTo('2026-12-01 01:43');

        Queue::fake();
        (new RefreshPlatformCustomerStatsJob(false))->handle(app(PlatformCustomerRollup::class));
        Queue::assertPushed(RefreshPlatformCustomerStatsJob::class, fn (RefreshPlatformCustomerStatsJob $job) => $job->months === ['2026-08-01', '2026-09-01', '2026-10-01', '2026-11-01', '2026-12-01']);

        // The whole chain (the sync queue runs each job the one before queued)
        Queue::swap($queue);
        $oldFirst->forceFill(['status' => OrderStatus::DELIVERED])->saveQuietly();
        $this->artisan('analytics:platform-customers-refresh', ['--full' => true])->assertSuccessful();
        $oldFirst->forceFill(['status' => OrderStatus::REFUNDED])->saveQuietly();
        $this->artisan('analytics:platform-customers-refresh')->assertSuccessful();
        $nightly = $this->platformRows();
        $this->assertSame([1, 1], array_map('intval', DB::table('platform_cohort_stats')->where('cohort_month', '2026-08-01')->where('segment', 'all')->orderBy('month_offset')->pluck('customers')->all()), 'the August cohort lost the customer, in August and in every later month');
        $this->artisan('analytics:platform-customers-refresh', ['--full' => true])->assertSuccessful();
        $this->assertSame($nightly, $this->platformRows(), 'nightly = full');
    }

    public function test_the_runs_are_scheduled_nightly_and_in_full_on_sunday_in_tashkent_time(): void
    {
        $events = [];
        foreach (app(Schedule::class)->events() as $event) {
            if (preg_match("/analytics:(platform-)?customers-refresh( --full)?/", (string) $event->command, $match) === 1) {
                $events[$match[0]] = [$event->expression, $event->timezone, $event->withoutOverlapping];
            }
        }

        $this->assertSame([
            // Monday to Saturday: on Sunday the full run does the night's work (review B 11)
            'analytics:customers-refresh' => ['13 1 * * 1,2,3,4,5,6', 'Asia/Tashkent', true],
            'analytics:customers-refresh --full' => ['17 2 * * 0', 'Asia/Tashkent', true],
            'analytics:platform-customers-refresh' => ['43 1 * * 1,2,3,4,5,6', 'Asia/Tashkent', true],
            'analytics:platform-customers-refresh --full' => ['47 2 * * 0', 'Asia/Tashkent', true],
        ], $events);
    }

    /**
     * Design section 8, "Tenancy" and "Jobs: runs as rizqim_app": the writers are the login role — also a job the sync
     * queue runs inline while a store is bound (QueuedJobsRunUnbound) — and write every store's rows; a tenant
     * transaction then sees its own store's rows only. Needs the tenant role (CI job tests-app-role).
     */
    public function test_under_row_level_security_the_jobs_write_every_stores_rows_and_a_tenant_sees_its_own(): void
    {
        $role = TenantRlsPolicyTest::tenantRole();
        if ($role === null || !TenantRls::enabled()) {
            $this->markTestSkipped('Needs the tenant role and TENANT_RLS=1 (split roles, scripts/db-roles.sh): runs in the CI job tests-app-role.');
        }

        $this->seedWorld();
        [$a, $b] = $this->world['stores'];

        // Queued from inside store A's context, as a tenant request would: the job still runs as the login role
        app(TenantContext::class)->runAs((int) $a->id, function () use ($a, $b) {
            RefreshCustomerStatsJob::dispatch([$a->id, $b->id], true);
            RefreshPlatformCustomerStatsJob::dispatch(true);
        });
        $this->assertSame([$a->id, $b->id], DB::table('store_customer_stats')->distinct()->orderBy('store_id')->pluck('store_id')->all());
        $this->assertSame([$a->id, $b->id], DB::table('store_cohort_stats')->distinct()->orderBy('store_id')->pluck('store_id')->all());
        $this->assertSame(5, DB::table('platform_customer_stats')->count());
        $this->assertSame('13000.00', (string) DB::table('platform_customer_stats')->sum('commission'), "both stores' ledgers were read");
        $all = [DB::table('store_customer_stats')->count(), DB::table('store_cohort_stats')->count()];

        // Store A's tenant transaction (TenantContext bound: RevisionPostgresConnection takes the tenant role)
        app(TenantContext::class)->runAs((int) $a->id, function () use ($a, $b, $role) {
            DB::transaction(function () use ($a, $b, $role) {
                $this->assertSame($role, DB::scalar('SELECT current_user'));
                foreach (['store_customer_stats', 'store_cohort_stats'] as $table) {
                    $this->assertSame([$a->id], DB::table($table)->distinct()->pluck('store_id')->all(), "{$table}: store A's tenant sees its own rows only");
                    $this->assertSame(0, DB::table($table)->where('store_id', $b->id)->delete(), "{$table}: no delete of store B");
                }
            });
        });
        $this->assertSame($all, [DB::table('store_customer_stats')->count(), DB::table('store_cohort_stats')->count()]);
    }
}
