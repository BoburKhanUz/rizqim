<?php

namespace Tests\Feature\Tenancy;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Category;
use App\Models\User;
use App\Services\Store\BranchService;
use App\Support\Database\OwnerConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Feature\AccessFixtures;
use Tests\TestCase;

/**
 * Wave T5: the delete the database refuses (a foreign key into a table under the tenant policy is NO ACTION), as
 * production runs it: WITHOUT the suite's wrapping transaction, in a tenant request, as the tenant role. In the other
 * tests the refused delete is a savepoint two or three levels down; here the caller's transaction is the real one
 * (BEGIN at level 1) and BranchController's delete has no caller's transaction at all (its own is level 1, and the
 * refusal is a real ROLLBACK). What must hold: after the refusal the transaction is still the tenant's (role and
 * store), usable, and committed; after it the session is the login role again; nothing is half done.
 * Every note is "<current_user>|<app.store_id>@<transaction level>" (as TenantRlsProductionShapeTest).
 *
 * Nothing wraps this test, so its rows are committed: tearDown removes them. Needs the tenant role and the owner
 * connection.
 */
class TenantRefusedDeleteShapeTest extends TestCase
{
    use AccessFixtures;
    use RefreshDatabase;
    use \Tests\Support\PurgesStores;

    /** No wrapping transaction on any connection */
    protected $connectionsToTransact = [];

    /** @var list<string> */
    public static array $seen = [];

    private string $tenant;

    private string $login;

    private int $auditFrom = 0;

    /** @var list<int> users this test made (a retired one no longer names the store) */
    private array $people = [];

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
        config(['database.tenant_rls.enabled' => true, 'app.debug' => false]);
        self::$seen = [];
        $this->auditFrom = (int) DB::scalar('SELECT coalesce(max(id), 0) FROM audit_logs');
        $this->setUpLifecycleStore();
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            DB::rollBack(0);
            $userIds = User::where('store_id', $this->store->id)->pluck('id')->push($this->customer->id)->merge($this->people)->all();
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
            $this->purgeStores([$this->store->id], $userIds);
            Category::whereKey($categoryId)->forceDelete();
        }

        parent::tearDown();
    }

    private static function probe(): string
    {
        $row = DB::selectOne("SELECT current_user AS role, coalesce(current_setting('app.store_id', true), '') AS store");

        return "{$row->role}|{$row->store}@" . DB::transactionLevel();
    }

    public static function note(string $what): void
    {
        self::$seen[] = "{$what}=" . self::probe();
    }

    private function request(string $name, callable $action): void
    {
        Route::middleware(['api', 'auth:sanctum', 'tenant'])->post("api/test-refused-delete/{$name}", function () use ($action) {
            $action();

            return response()->json(['ok' => true]);
        });
        $this->bearerJson('POST', "/api/test-refused-delete/{$name}", $this->owner->createToken('t')->plainTextToken)->assertOk();
    }

    private function voucher(array $attributes): int
    {
        return DB::table('vouchers')->insertGetId($attributes + [
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'store_id' => $this->store->id, 'kind' => 'gift', 'code' => strtoupper(\Illuminate\Support\Str::random(12)),
            'face_value' => '100000.00', 'balance' => '100000.00', 'valid_from' => now()->toDateString(), 'status' => 'active', 'sale_tender' => 'cash',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_refused_employee_delete_in_the_tenants_own_transaction(): void
    {
        $staff = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $this->people[] = (int) $staff->id;
        $voucher = $this->voucher(['sold_by' => $staff->id]);
        $deleted = null;

        $this->request('employee', function () use ($staff, &$deleted) {
            self::note('before');
            DB::transaction(function () use ($staff, &$deleted) {
                self::note('inside');
                $row = User::whereKey($staff->id)->lockForUpdate()->firstOrFail();
                $deleted = $row->deleteOrRetire();
                self::note('after-refused');
                // Still a usable transaction of the tenant: a write to a table under the policy
                DB::table('vouchers')->where('sold_by', $staff->id)->update(['note' => DB::raw("current_user || '|' || current_setting('app.store_id', true)")]);
            });
            self::note('after');
        });

        $t = "{$this->tenant}|{$this->store->id}";
        $this->assertSame(["before={$this->login}|@0", "inside={$t}@1", "after-refused={$t}@1", "after={$this->login}|@0"], self::$seen);
        $this->assertFalse($deleted);
        $person = User::findOrFail($staff->id);
        $this->assertSame([UserRole::CUSTOMER, null, null], [$person->role, $person->store_id, $person->branch_id], 'retired, and committed');
        $this->assertSame([$staff->id, $t], [(int) DB::table('vouchers')->where('id', $voucher)->value('sold_by'), DB::table('vouchers')->where('id', $voucher)->value('note')]);
        $this->assertSame("{$this->login}|@0", self::probe());
    }

    public function test_a_branch_delete_refused_by_the_database_and_a_clean_one(): void
    {
        $named = Branch::create(['store_id' => $this->store->id, 'name' => 'Vaucherli', 'latitude' => 41.3, 'longitude' => 69.2, 'radius_km' => 5, 'status' => 'active']);
        $clean = Branch::create(['store_id' => $this->store->id, 'name' => 'Toza', 'latitude' => 41.3, 'longitude' => 69.2, 'radius_km' => 5, 'status' => 'active']);
        $voucher = $this->voucher(['branch_id' => $named->id]);
        $answers = [];

        $this->request('branch', function () use ($named, $clean, &$answers) {
            $branches = app(BranchService::class);
            // As BranchController::destroy calls it: no transaction of the caller. The check is left out (a row
            // written after it): the database refuses, the transaction of the delete is really rolled back
            $answers[] = $branches->delete(Branch::findOrFail($named->id));
            self::note('after-refused');
            $answers[] = $branches->deletionRefusal(Branch::findOrFail($clean->id));
            $answers[] = $branches->delete(Branch::findOrFail($clean->id));
            self::note('after-deleted');
        });

        $this->assertSame([BranchService::HISTORY_REFUSAL, null, null], $answers);
        $this->assertSame(["after-refused={$this->login}|@0", "after-deleted={$this->login}|@0"], self::$seen);
        $this->assertSame([1, 0], [DB::table('branches')->where('id', $named->id)->count(), DB::table('branches')->where('id', $clean->id)->count()]);
        $this->assertSame($named->id, (int) DB::table('vouchers')->where('id', $voucher)->value('branch_id'));
        // One line, for the branch that went, written inside the delete's transaction as the tenant: it names the store
        $lines = AuditLog::where('action', 'branch.deleted')->where('id', '>', $this->auditFrom)->get();
        $this->assertSame([[(int) $clean->id, (int) $this->store->id, null]], $lines->map(fn (AuditLog $line) => [(int) $line->model_id, (int) $line->store_id, $line->branch_id])->all());
        $this->assertSame("{$this->login}|@0", self::probe());
    }
}
