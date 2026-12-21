<?php

namespace Tests\Feature\Stores;

use App\Domain\Stores\AvailabilityJournal;
use App\Domain\Stores\AvailabilityKind;
use App\Domain\Stores\AvailabilitySource;
use App\Enums\BranchStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\StoreStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreAvailabilityEvent;
use App\Models\StoreTopupRequest;
use App\Models\User;
use App\Services\Admin\Stores\StoreActions;
use App\Services\Finance\LedgerService;
use App\Services\Store\BranchService;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\ManagementFixtures;
use Tests\Concerns\AsSchemaOwner;
use Tests\TestCase;

/**
 * Plan step 5 (T3 design 6): every way a store or a branch stops or starts being available writes exactly one row of
 * the availability journal, a save that does not flip availability writes none, and the journal can never fail the
 * save it records.
 */
class AvailabilityJournalTest extends TestCase
{
    use ManagementFixtures;
    use RefreshDatabase;

    private const SETTINGS = ['payment_settings' => ['cash' => ['enabled' => true]]];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->setUpManagement();
    }

    /** @return list<array{int, int|null, int, string, string, int|null}> the store's rows after its first (creation) row */
    private function rows(?Store $store = null, int $skip = 1): array
    {
        return StoreAvailabilityEvent::query()->where('store_id', ($store ?? $this->store)->id)->orderBy('id')->get()->slice($skip)
            ->map(fn (StoreAvailabilityEvent $row) => [$row->store_id, $row->branch_id, $row->track, $row->kind->value, $row->source->value, $row->actor_id])
            ->values()->all();
    }

    public function test_a_new_store_and_a_new_branch_get_their_first_rows(): void
    {
        // makeStore(): active and open: the status track's first row only
        $this->assertSame([[$this->store->id, null, 2, 'resumed', 'baseline', null]], $this->rows(skip: 0));

        // The column defaults: status pending (not available), is_open true. A store that has never worked: `onboarding`
        $pending = Store::create(['name' => 'Yangi', 'commission_rate' => 10]);
        $this->assertSame([[$pending->id, null, 2, 'paused', 'onboarding', null]], $this->rows($pending, 0));

        $closed = Store::forceCreate(['name' => 'Yopiq', 'status' => 'active', 'is_open' => false, 'commission_rate' => 10]);
        $this->assertSame([[$closed->id, null, 2, 'resumed', 'baseline', null], [$closed->id, null, 1, 'closed', 'baseline', null]], $this->rows($closed, 0));

        // A branch: nothing while it is available, one row when it starts paused
        $this->assertSame(0, StoreAvailabilityEvent::query()->whereNotNull('branch_id')->count());
        $paused = Branch::create(['store_id' => $this->store->id, 'name' => 'Yopiq filial', 'radius_km' => 5, 'status' => BranchStatus::TEMPORARILY_CLOSED->value]);
        $this->assertSame([[$this->store->id, $paused->id, 3, 'paused', 'baseline', null]], $this->rows());
    }

    public function test_the_owners_switch_writes_one_row_per_flip_and_none_on_a_save_that_keeps_it(): void
    {
        $save = fn (bool $open) => $this->as($this->owner, 'POST', '/api/v1/owner/settings', self::SETTINGS + ['is_open' => $open])->assertOk();

        $save(true); // as it was: nothing
        $this->assertSame([], $this->rows());

        $save(false);
        $save(false); // again: nothing new
        $this->assertSame([[$this->store->id, null, 1, 'closed', 'owner', $this->owner->id]], $this->rows());

        $save(true);
        $this->assertSame('opened', $this->rows()[1][3]);
        $this->assertCount(2, $this->rows());
        // Another store's journal is untouched
        $this->assertSame([], $this->rows($this->foreignStore));
    }

    public function test_an_admin_suspension_and_activation_write_paused_and_resumed_as_admin(): void
    {
        $admin = User::create(['name' => 'Admin', 'phone' => '+998900000001', 'password' => bcrypt('x'), 'role' => UserRole::SUPER_ADMIN]);
        $actions = app(StoreActions::class);

        $actions->setStatus($this->store, StoreStatus::SUSPENDED, false, $admin, 'Tekshiruv');
        $this->assertSame([[$this->store->id, null, 2, 'paused', 'admin', $admin->id]], $this->rows());

        // suspended -> finance_hold: still not available, nothing written
        $actions->setStatus($this->store, StoreStatus::FINANCE_HOLD, false, $admin, 'Moliya');
        $this->assertCount(1, $this->rows());

        $actions->setStatus($this->store, StoreStatus::ACTIVE, true, $admin, 'Ochildi');
        $this->assertSame([$this->store->id, null, 2, 'resumed', 'admin', $admin->id], $this->rows()[1]);
        $this->assertCount(2, $this->rows());

        // is_active alone flips it too (status stays active)
        $this->store->refresh()->forceFill(['is_active' => false])->save();
        $this->assertSame([$this->store->id, null, 2, 'paused', 'system', null], $this->rows()[2]);
        // The existing status log still gets its rows (the journal reads the context before the hook clears it)
        $this->assertSame(3, DB::table('store_status_logs')->where('store_id', $this->store->id)->where('admin_id', $admin->id)->count());
    }

    public function test_the_debt_lock_and_unlock_write_credit_lock_rows(): void
    {
        $store = Store::forceCreate(['name' => 'Qarzdor', 'status' => 'active', 'debt_balance' => 95000, 'credit_limit' => -100000, 'commission_rate' => 10]);
        $order = Order::create([
            'store_id' => $store->id, 'user_id' => $this->customer->id, 'total_price' => 100000, 'commission_amount' => 10000,
            'status' => OrderStatus::DELIVERED->value, 'payment_method' => 'cash', 'payment_owner' => 'STORE', 'payment_status' => PaymentStatus::PAID->value,
        ]);

        app(LedgerService::class)->processOrderDelivered(Order::findOrFail($order->id));
        $this->assertSame(StoreStatus::PAYMENT_REQUIRED, $store->fresh()->status);
        $this->assertSame([[$store->id, null, 2, 'paused', 'credit_lock', null]], $this->rows($store));

        app(LedgerService::class)->creditTopup(StoreTopupRequest::create(['store_id' => $store->id, 'amount' => 50000, 'provider' => 'payme', 'status' => 'paid']), 'Payme');
        $this->assertSame(StoreStatus::ACTIVE, $store->fresh()->status);
        $this->assertSame([$store->id, null, 2, 'resumed', 'credit_lock', null], $this->rows($store)[1]);
        $this->assertCount(2, $this->rows($store));
    }

    public function test_a_branch_pause_and_resume_write_branch_rows(): void
    {
        $this->actingAs($this->owner, 'sanctum');
        $branches = app(BranchService::class);

        $branches->update($this->branch, ['name' => 'Yangi nom']); // not a pause
        $this->assertSame([], $this->rows());

        $branches->update($this->branch, ['status' => BranchStatus::TEMPORARILY_CLOSED->value]);
        $this->assertSame([[$this->store->id, $this->branch->id, 3, 'paused', 'owner', $this->owner->id]], $this->rows());

        // temporarily_closed -> inactive, and is_active off while paused: still paused, nothing new
        $branches->update($this->branch, ['status' => BranchStatus::INACTIVE->value, 'is_active' => false]);
        $this->assertCount(1, $this->rows());
        $branches->update($this->branch, ['status' => BranchStatus::ACTIVE->value]); // is_active still false
        $this->assertCount(1, $this->rows());

        $branches->update($this->branch, ['is_active' => true]);
        $this->assertSame([$this->store->id, $this->branch->id, 3, 'resumed', 'owner', $this->owner->id], $this->rows()[1]);
    }

    #[AsSchemaOwner]
    public function test_a_journal_failure_never_fails_the_change_it_records_nor_its_transaction(): void
    {
        // The worst case: the table is gone. Every INSERT fails inside its savepoint
        Schema::drop('store_availability_events');
        $reported = [];
        $this->app->make(ExceptionHandler::class)->reportable(function (\Throwable $e) use (&$reported) {
            $reported[] = $e::class;

            return false;
        });

        DB::transaction(function () {
            $this->store->forceFill(['status' => StoreStatus::PAYMENT_REQUIRED->value, 'is_open' => false])->save();
            // The transaction is still usable after the failed journal rows
            $this->store->forceFill(['name' => 'Hali ishlayapti'])->save();
        });
        Store::create(['name' => 'Jurnalsiz', 'commission_rate' => 10]);
        $this->branch->update(['status' => BranchStatus::INACTIVE->value]);

        $fresh = $this->store->fresh();
        $this->assertSame(StoreStatus::PAYMENT_REQUIRED, $fresh->status);
        $this->assertFalse((bool) $fresh->getRawOriginal('is_open'));
        $this->assertSame('Hali ishlayapti', $fresh->name);
        $this->assertSame(BranchStatus::INACTIVE, $this->branch->fresh()->status);
        $this->assertNotEmpty($reported, 'the failure is reported, not hidden');
    }

    public function test_old_rows_are_pruned_but_the_last_row_before_the_horizon_of_each_track_stays(): void
    {
        StoreAvailabilityEvent::query()->delete();
        $row = fn (string $at, int $track, string $kind, ?int $branchId = null, ?Store $store = null) => (int) DB::table('store_availability_events')->insertGetId([
            'store_id' => ($store ?? $this->store)->id, 'branch_id' => $branchId, 'track' => $track, 'kind' => $kind, 'source' => 'owner', 'at' => $at,
        ]);
        Carbon::setTestNow('2028-03-15 10:00:00'); // the horizon: 2027-02-15 10:00
        try {
            $gone = [
                $row('2026-12-23 08:00:00', 1, 'closed'),
                $row('2027-01-10 08:00:00', 1, 'opened'),
                $row('2027-01-05 08:00:00', 3, 'paused', $this->branch->id),
            ];
            $kept = [
                $row('2027-02-15 09:59:59', 1, 'closed'), // the switch's last row before the horizon
                $row('2027-02-15 10:00:00', 1, 'opened'), // inside the 13 months
                $row('2027-01-06 08:00:00', 3, 'resumed', $this->branch->id), // this branch's last one
                $row('2027-01-05 08:00:00', 3, 'paused', $this->otherBranch->id), // another branch: its only row
                $row('2026-12-23 08:00:00', 2, 'paused'), // the status track's only row
                $row('2026-12-23 08:00:00', 1, 'closed', null, $this->foreignStore), // another store's only row
            ];

            $this->artisan('model:prune', ['--model' => [StoreAvailabilityEvent::class]])->assertExitCode(0);

            $this->assertEqualsCanonicalizing($kept, DB::table('store_availability_events')->pluck('id')->all());
            $this->assertSame(0, DB::table('store_availability_events')->whereIn('id', $gone)->count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_record_writes_the_row_as_given(): void
    {
        AvailabilityJournal::record((int) $this->store->id, (int) $this->branch->id, StoreAvailabilityEvent::TRACK_BRANCH, AvailabilityKind::PAUSED, AvailabilitySource::SYSTEM, null);

        $this->assertSame([[$this->store->id, $this->branch->id, 3, 'paused', 'system', null]], $this->rows());
        $this->assertNotNull(StoreAvailabilityEvent::query()->latest('id')->value('at'));
    }
}
