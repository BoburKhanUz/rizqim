<?php

namespace Tests\Feature\Stores;

use App\Enums\StoreStatus;
use App\Enums\UserRole;
use App\Models\Store;
use App\Models\StoreAvailabilityEvent;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Feature\AccessFixtures;
use Tests\Feature\Tenancy\TenantRlsPolicyTest;
use Tests\Feature\Tenancy\TenantRoleSwitchTest;
use Tests\TestCase;

/**
 * Plan step 5 with TENANT_RLS on: store_availability_events is under the policy `tenant`, and the journal row of a
 * status change made inside a tenant transaction (a debt lock by the ledger while a sale is booked, the owner's
 * switch) is still written: as the login role (TenantRls::asApp), in a savepoint, after which the transaction goes on
 * as the tenant role. Needs the tenant role (split roles): runs in the CI job tests-app-role.
 */
class AvailabilityJournalRlsTest extends TestCase
{
    use AccessFixtures;
    use RefreshDatabase;

    private string $tenant;

    private Store $storeB;

    /** @var array<string, mixed> */
    public static array $seen = [];

    protected function setUp(): void
    {
        parent::setUp();
        $role = TenantRlsPolicyTest::tenantRole();
        if ($role === null) {
            $this->markTestSkipped('Needs the tenant role (split roles, scripts/db-roles.sh): runs in the CI job tests-app-role.');
        }
        $this->tenant = $role;
        config(['database.tenant_rls.enabled' => true]);
        self::$seen = [];

        $this->setUpLifecycleStore();
        $this->storeB = $this->makeStore('Boshqa');
        $this->makeStaff(UserRole::OWNER, null, $this->storeB);
    }

    private function inTenantTransaction(string $name, callable $action, ?User $owner = null): void
    {
        Route::middleware(['api', 'auth:sanctum', 'tenant'])->post("api/test-availability/{$name}", function () use ($action) {
            DB::transaction($action);

            return response()->json(['ok' => true]);
        });

        $this->bearerJson('POST', "/api/test-availability/{$name}", ($owner ?? $this->owner)->createToken('t')->plainTextToken)->assertOk();
    }

    public function test_a_debt_lock_inside_a_tenant_transaction_is_journaled_and_the_transaction_goes_on_as_the_tenant(): void
    {
        $storeId = (int) $this->store->id;
        $this->inTenantTransaction('lock', function () use ($storeId) {
            self::$seen['before'] = TenantRoleSwitchTest::probe();
            // As LedgerService does it: the locked row, one forceFill()->save()
            $store = Store::query()->whereKey($storeId)->lockForUpdate()->firstOrFail();
            $store->forceFill(['status' => StoreStatus::PAYMENT_REQUIRED->value])->save();
            self::$seen['after'] = TenantRoleSwitchTest::probe();
            // The tenant reads its own journal, and still writes its own money tables
            self::$seen['own'] = DB::table('store_availability_events')->where('track', 2)->where('kind', 'paused')->count();
            self::$seen['all'] = DB::table('store_availability_events')->distinct()->pluck('store_id')->all();
        });

        $this->assertSame("{$this->tenant}|{$storeId}", self::$seen['before']);
        $this->assertSame("{$this->tenant}|{$storeId}", self::$seen['after']);
        $this->assertSame(1, self::$seen['own']);
        $this->assertSame([$storeId], self::$seen['all'], 'the tenant role sees no other store\'s journal');
        $row = StoreAvailabilityEvent::query()->where('store_id', $storeId)->latest('id')->firstOrFail();
        $this->assertSame(['paused', 'credit_lock'], [$row->kind->value, $row->source->value]);
    }

    public function test_a_change_of_another_stores_row_inside_a_tenant_transaction_is_journaled_for_that_store(): void
    {
        $other = (int) $this->storeB->id;
        $this->inTenantTransaction('other', function () use ($other) {
            // stores is not under the policy: such a save succeeds today, and its journal row must not be what fails it
            Store::query()->whereKey($other)->firstOrFail()->forceFill(['status' => StoreStatus::SUSPENDED->value])->save();
            $created = Store::forceCreate(['name' => 'Ikkinchi', 'status' => 'active', 'commission_rate' => 10]);
            self::$seen['created'] = (int) $created->id;
            self::$seen['role'] = TenantRoleSwitchTest::probe();
        });

        $this->assertSame("{$this->tenant}|{$this->store->id}", self::$seen['role']);
        $this->assertSame(1, StoreAvailabilityEvent::query()->where('store_id', $other)->where('kind', 'paused')->where('source', 'system')->count());
        $this->assertSame(1, StoreAvailabilityEvent::query()->where('store_id', self::$seen['created'])->where('source', 'baseline')->count());
    }

    public function test_a_failed_journal_row_leaves_the_tenant_transaction_alive_and_in_its_role(): void
    {
        // The next journal INSERTs fail on the primary key: their ids are taken in advance by rows of the other store.
        // Plain DML (this job runs as the application role, which cannot alter the table); a real SQL error
        $next = (int) DB::selectOne("SELECT CASE WHEN is_called THEN last_value + 1 ELSE last_value END AS v FROM store_availability_events_id_seq")->v;
        foreach (range($next, $next + 20) as $id) {
            DB::table('store_availability_events')->insert(['id' => $id, 'store_id' => (int) $this->storeB->id, 'track' => 1, 'kind' => 'opened', 'source' => 'owner', 'at' => now()]);
        }
        $storeId = (int) $this->store->id;
        $this->inTenantTransaction('broken', function () use ($storeId) {
            Store::query()->whereKey($storeId)->lockForUpdate()->firstOrFail()->forceFill(['status' => StoreStatus::PAYMENT_REQUIRED->value, 'is_open' => false])->save();
            self::$seen['role'] = TenantRoleSwitchTest::probe();
            // Still a working transaction, still bound by the policy
            self::$seen['visible'] = DB::table('store_availability_events')->distinct()->pluck('store_id')->all();
            Store::query()->whereKey($storeId)->firstOrFail()->forceFill(['name' => 'Davom etdi'])->save();
        });

        $this->assertSame("{$this->tenant}|{$storeId}", self::$seen['role']);
        $this->assertSame([$storeId], self::$seen['visible']);
        $fresh = $this->store->fresh();
        $this->assertSame([StoreStatus::PAYMENT_REQUIRED, 'Davom etdi'], [$fresh->status, $fresh->name]);
        $this->assertSame(1, StoreAvailabilityEvent::query()->where('store_id', $storeId)->count(), 'only the row of its creation');
    }

    public function test_the_tenant_role_cannot_write_a_journal_row_of_another_store_itself(): void
    {
        $other = (int) $this->storeB->id;
        $this->inTenantTransaction('forge', function () use ($other) {
            try {
                DB::transaction(fn () => DB::table('store_availability_events')->insert([
                    'store_id' => $other, 'track' => 1, 'kind' => 'closed', 'source' => 'owner', 'at' => now(),
                ]));
                self::$seen['refused'] = false;
            } catch (QueryException $e) {
                self::$seen['refused'] = $e->getCode();
            }
            self::$seen['deleted'] = DB::table('store_availability_events')->where('store_id', $other)->delete();
        });

        $this->assertSame('42501', self::$seen['refused']);
        $this->assertSame(0, self::$seen['deleted']);
        $this->assertSame(1, StoreAvailabilityEvent::query()->where('store_id', $other)->count());
    }
}
