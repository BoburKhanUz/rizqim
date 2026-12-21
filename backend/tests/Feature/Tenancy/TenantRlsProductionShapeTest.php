<?php

namespace Tests\Feature\Tenancy;

use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Order;
use App\Models\User;
use App\Support\Database\OwnerConnection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Feature\AccessFixtures;
use Tests\TestCase;

/**
 * M4 stage 3: a tenant request as production runs it, WITHOUT the suite's wrapping transaction: the request's
 * transactions are real ones (BEGIN at level 1, COMMIT), a single write outside them is wrapped in a real transaction of
 * its own, and what ends the role is COMMIT or ROLLBACK, not the class. Every note is
 * "<current_user>|<app.store_id>@<transaction level>". Also the retries of DB::transaction(..., 3) after an abort the
 * server itself raises (SQLSTATE 40P01).
 *
 * Nothing wraps this test, so its rows are committed: tearDown removes them (the audit lines as the schema owner, with
 * the append-only trigger off for that one transaction). Needs the tenant role and the owner connection.
 */
class TenantRlsProductionShapeTest extends TestCase
{
    use AccessFixtures;
    use \Tests\Support\PurgesStores;
    use RefreshDatabase;

    /** No wrapping transaction on any connection */
    protected $connectionsToTransact = [];

    /** @var list<string> */
    public static array $seen = [];

    private string $tenant;

    private string $login;

    private int $auditFrom = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $role = TenantRlsPolicyTest::tenantRole();
        if ($role === null || !OwnerConnection::prepare()) {
            $this->markTestSkipped('Needs the tenant role and the owner connection (split roles, scripts/db-roles.sh): runs in the CI job tests-app-role.');
        }
        $this->tenant = $role;
        $this->login = (string) DB::scalar('SELECT session_user');
        $this->assertSame(0, DB::transactionLevel(), 'no wrapping transaction');
        // Writes mode unless a test says otherwise, whatever TENANT_RLS_READS the suite runs with
        config(['database.tenant_rls.enabled' => true, 'database.tenant_rls.reads' => false, 'app.debug' => false]);
        self::$seen = [];
        $this->auditFrom = (int) DB::scalar('SELECT coalesce(max(id), 0) FROM audit_logs');
        $this->setUpLifecycleStore();
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            DB::rollBack(0);
            $userIds = User::where('store_id', $this->store->id)->pluck('id')->push($this->customer->id)->all();
            PersonalAccessToken::whereIn('tokenable_id', $userIds)->delete();
            $categoryId = $this->product->category_id;
            // Every audit line of this test first (also those without a store): a user they name cannot be deleted
            $owner = DB::connection(OwnerConnection::NAME);
            $owner->transaction(function () use ($owner) {
                $owner->statement('ALTER TABLE audit_logs DISABLE TRIGGER audit_logs_append_only');
                $owner->table('audit_logs')->where('id', '>', $this->auditFrom)->delete();
                $owner->statement('ALTER TABLE audit_logs ENABLE TRIGGER audit_logs_append_only');
            });
            DB::disconnect(OwnerConnection::NAME);
            // Wave T5: the store's journals do not go with it (orders, availability events, ...): they are removed first
            $this->purgeStores([$this->store->id], $userIds);
            Category::whereKey($categoryId)->forceDelete();
        }

        parent::tearDown();
    }

    public static function note(string $what): void
    {
        $row = DB::selectOne("SELECT current_user AS role, coalesce(current_setting('app.store_id', true), '') AS store");
        self::$seen[] = "{$what}={$row->role}|{$row->store}@" . DB::transactionLevel();
    }

    private function request(string $name, callable $action): void
    {
        Route::middleware(['api', 'auth:sanctum', 'tenant'])->post("api/test-rls-shape/{$name}", function () use ($action) {
            $action();

            return response()->json(['ok' => true]);
        });
        $this->bearerJson('POST', "/api/test-rls-shape/{$name}", $this->owner->createToken('t')->plainTextToken)->assertOk();
    }

    public function test_a_tenant_request_on_real_transactions(): void
    {
        $order = $this->makeOrder(OrderStatus::NEW);

        $this->request('flow', function () use ($order) {
            self::note('before');
            DB::transaction(function () use ($order) {
                self::note('inside');
                try {
                    DB::transaction(fn () => DB::select('SELECT 1 / 0'));
                } catch (QueryException) {
                }
                self::note('after-failed-nested');
                DB::afterCommit(function () use ($order) {
                    self::note('after-commit');
                    // A policy table, outside every transaction: wrapped in one of its own, as the tenant role
                    Order::whereKey($order->id)->update(['notes' => DB::raw("'ac ' || current_user")]);
                    self::note('after-commit-write');
                });
                AuditLog::create(['action' => 'zz.platform']); // no store: written as the login role, then back
                self::note('after-null-audit');
                Order::whereKey($order->id)->lockForUpdate()->first()->update(['cancel_note' => 'in-tx']);
            });
            self::note('after');

            Order::whereKey($order->id)->update(['promo_note' => DB::raw("current_user || '|' || current_setting('app.store_id', true)")]);
            $order->refresh()->update(['total_price' => 77000]);
            self::note('end');
        });

        $t = "{$this->tenant}|{$this->store->id}";
        // After the first COMMIT the setting reads '' (never the store), the role is the login role again
        $this->assertSame([
            "before={$this->login}|@0", "inside={$t}@1", "after-failed-nested={$t}@1", "after-null-audit={$t}@1",
            "after-commit={$this->login}|@0", "after-commit-write={$this->login}|@0", "after={$this->login}|@0", "end={$this->login}|@0",
        ], self::$seen);
        $order->refresh();
        $this->assertSame(["ac {$this->tenant}", 'in-tx', $t, '77000.00'], [$order->notes, $order->cancel_note, $order->promo_note, $order->total_price]);
        $this->assertSame(1, AuditLog::where('action', 'zz.platform')->whereNull('store_id')->where('id', '>', $this->auditFrom)->count());
        $this->assertSame("{$this->login}|@0", self::probe());
    }

    /**
     * An abort raised by the server (a real SQLSTATE 40P01, the transaction is aborted on the server): every attempt of
     * DB::transaction(..., 3) starts a new transaction and takes role and store again; also when the abort happens in
     * a nested transaction (Laravel hands it to the outer one, which retries).
     */
    public function test_every_retry_after_a_server_raised_abort_takes_the_role_again(): void
    {
        $order = $this->makeOrder(OrderStatus::NEW);
        $abort = "DO \$\$ BEGIN RAISE EXCEPTION 'deadlock detected' USING ERRCODE = '40P01'; END \$\$";

        $this->request('retries', function () use ($order, $abort) {
            $attempt = 0;
            DB::transaction(function () use ($order, $abort, &$attempt) {
                self::note('top-' . ++$attempt);
                if ($attempt < 3) {
                    DB::statement($abort);
                }
                Order::whereKey($order->id)->update(['notes' => DB::raw("'top ' || current_user")]);
            }, 3);
            self::note('after-top');

            $attempt = 0;
            DB::transaction(function () use ($order, $abort, &$attempt) {
                self::note('nested-' . ++$attempt);
                DB::transaction(function () use ($abort, $attempt) {
                    if ($attempt < 3) {
                        DB::statement($abort);
                    }
                });
                Order::whereKey($order->id)->update(['cancel_note' => DB::raw("'nested ' || current_user")]);
            }, 3);
            self::note('after-nested');
        });

        $t = "{$this->tenant}|{$this->store->id}";
        $this->assertSame([
            "top-1={$t}@1", "top-2={$t}@1", "top-3={$t}@1", "after-top={$this->login}|@0",
            "nested-1={$t}@1", "nested-2={$t}@1", "nested-3={$t}@1", "after-nested={$this->login}|@0",
        ], self::$seen);
        $order->refresh();
        $this->assertSame(["top {$this->tenant}", "nested {$this->tenant}"], [$order->notes, $order->cancel_note]);
    }

    /**
     * Wave T5, reads mode on real transactions: a select outside a transaction that names a table under the policy is
     * BEGIN, role and store, the select, COMMIT; the next statement is the login role at level 0 again. A cursor's
     * statement is run the same way and its rows are handed out after the COMMIT.
     */
    public function test_reads_mode_wraps_a_select_in_a_real_transaction_and_commit_ends_the_role(): void
    {
        $order = $this->makeOrder(OrderStatus::NEW);
        $second = $this->makeOrder(OrderStatus::NEW);
        $who = "SELECT current_user AS role, coalesce(current_setting('app.store_id', true), '') AS store, (SELECT count(*) FROM orders WHERE id IN (?, ?)) AS n";
        $read = function () use ($who, $order, $second): string {
            $row = DB::selectOne($who, [$order->id, $second->id]);

            return "{$row->role}|{$row->store}:{$row->n}@" . DB::transactionLevel();
        };

        $this->request('reads-off', fn () => self::$seen[] = 'off ' . $read());
        config(['database.tenant_rls.reads' => true]);
        $this->request('reads-on', function () use ($read, $order) {
            self::note('before');
            self::$seen[] = 'on ' . $read();
            self::note('after-read');
            foreach (Order::whereKey($order->id)->cursor() as $row) {
                self::note('in-cursor');
            }
            self::note('after-cursor');
            foreach (DB::table('orders')->orderBy('id')->cursor() as $row) {
                self::note('in-dropped-cursor');
                break;
            }
            self::note('after-dropped-cursor');
            // A write of the request after its reads: wrapped on its own, as in writes mode
            Order::whereKey($order->id)->update(['notes' => DB::raw('current_user')]);
            self::note('end');
        });

        $t = "{$this->tenant}|{$this->store->id}";
        $this->assertSame([
            // the level is read after the select: its transaction is over by then
            "off {$this->login}|:2@0",
            "before={$this->login}|@0", "on {$t}:2@0", "after-read={$this->login}|@0",
            // a cursor's statement runs in its own transaction too; its rows are handed out after the COMMIT
            "in-cursor={$this->login}|@0", "after-cursor={$this->login}|@0",
            "in-dropped-cursor={$this->login}|@0", "after-dropped-cursor={$this->login}|@0",
            "end={$this->login}|@0",
        ], self::$seen);
        $this->assertSame($this->tenant, $order->refresh()->notes);
        $this->assertSame("{$this->login}|@0", self::probe());
    }

    /**
     * Review S1: what a caller does between two rows of a cursor is not inside the cursor's transaction, with reads
     * mode on as with it off. (While the cursor held a transaction across the loop: a write that failed and was caught
     * for one row aborted it, the later rows failed with 25P02 and every row's write was rolled back.)
     */
    public function test_reads_mode_leaves_a_cursors_loop_body_outside_any_transaction(): void
    {
        $orders = [$this->makeOrder(OrderStatus::NEW), $this->makeOrder(OrderStatus::NEW), $this->makeOrder(OrderStatus::NEW)];
        $ids = array_map(fn (Order $order) => $order->id, $orders);
        $seen = [];

        foreach ([false, true] as $reads) {
            config(['database.tenant_rls.reads' => $reads]);
            Order::whereKey($ids)->update(['notes' => null]);
            self::$seen = [];
            $this->request('cursor-rows-' . (int) $reads, function () use ($ids) {
                $i = 0;
                foreach (Order::whereKey($ids)->orderBy('id')->cursor() as $order) {
                    $i++;
                    try {
                        if ($i === 2) {
                            DB::statement('SELECT 1 / 0');
                        }
                        DB::table('orders')->where('id', $order->id)->update(['notes' => 'done']);
                        self::$seen[] = "row {$i} written";
                    } catch (QueryException $e) {
                        self::$seen[] = "row {$i} failed " . $e->getCode();
                    }
                }
                self::note('after');
            });
            self::$seen[] = 'persisted ' . Order::whereKey($ids)->where('notes', 'done')->count();
            $seen[(int) $reads] = self::$seen;
        }

        $expected = ['row 1 written', 'row 2 failed 22012', 'row 3 written', "after={$this->login}|@0", 'persisted 2'];
        $this->assertSame([$expected, $expected], $seen);
    }

    /**
     * Review S1: a transaction the caller opens inside a cursor's loop is a real one of its own (after-commit callbacks
     * run when it commits, not when the cursor ends), and one begun in the loop and committed after a `break` leaves
     * nothing open. (While the cursor held a transaction: the caller's were savepoints inside it, and the commit after
     * the break left the request at level 1 as the tenant role, where a later after-commit callback never ran.)
     */
    public function test_reads_mode_leaves_the_callers_own_transactions_around_a_cursor_as_they_were(): void
    {
        $ids = [$this->makeOrder(OrderStatus::NEW)->id, $this->makeOrder(OrderStatus::NEW)->id];
        $seen = [];

        foreach ([false, true] as $reads) {
            config(['database.tenant_rls.reads' => $reads]);
            self::$seen = [];
            $this->request('cursor-transactions-' . (int) $reads, function () use ($ids) {
                $n = 0;
                foreach (Order::whereKey($ids)->orderBy('id')->cursor() as $order) {
                    $n++;
                    DB::transaction(function () use ($order, $n) {
                        self::note("in-{$n}");
                        DB::table('orders')->where('id', $order->id)->update(['notes' => 'x']);
                        DB::afterCommit(fn () => self::$seen[] = "after-commit-{$n}@" . DB::transactionLevel());
                    });
                    self::$seen[] = "returned-{$n}";
                }
                self::note('after-loop');

                foreach (Order::whereKey($ids)->orderBy('id')->cursor() as $order) {
                    DB::beginTransaction();
                    break;
                }
                self::note('after-break');
                DB::commit();
                self::note('after-commit');
                DB::afterCommit(fn () => self::$seen[] = 'late after-commit ran');
                self::$seen[] = 'end@' . DB::transactionLevel();
            });
            self::$seen[] = 'after request@' . DB::transactionLevel();
            DB::rollBack(0);
            $seen[(int) $reads] = self::$seen;
        }

        $t = "{$this->tenant}|{$this->store->id}";
        $expected = [
            "in-1={$t}@1", 'after-commit-1@0', 'returned-1', "in-2={$t}@1", 'after-commit-2@0', 'returned-2', "after-loop={$this->login}|@0",
            "after-break={$t}@1", "after-commit={$this->login}|@0", 'late after-commit ran', 'end@0', 'after request@0',
        ];
        $this->assertSame([$expected, $expected], $seen);
    }

    private static function probe(): string
    {
        $row = DB::selectOne("SELECT current_user AS role, coalesce(current_setting('app.store_id', true), '') AS store");

        return "{$row->role}|{$row->store}@" . DB::transactionLevel();
    }
}
