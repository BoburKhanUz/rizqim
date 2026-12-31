<?php

namespace Tests\Feature;

use App\Enums\DeviceType;
use App\Enums\UserRole;
use App\Domain\Pos\Shifts\CashMovementType;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\PosShift;
use App\Models\Device;
use App\Services\Store\BranchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * P2-33 (review A, finding 2): a branch is not deleted while staff, unrevoked devices or delivery zones are tied to it.
 * The foreign keys would set their branch to NULL, and NULL means "the whole store": the branch's manager would see
 * every branch, its kitchen display would join every branch's channel and its zones would deliver from anywhere.
 */
class BranchDeletionReferencesTest extends TestCase
{
    use RefreshDatabase;
    use ManagementFixtures;

    private Branch $doomed;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpManagement();
        $this->doomed = $this->makeBranch($this->store, 'Doomed');
    }

    private function deleteDoomed(): \Illuminate\Testing\TestResponse
    {
        return $this->as($this->owner, 'DELETE', "/api/v1/owner/branches/{$this->doomed->id}");
    }

    public function test_staff_devices_and_zones_tied_to_the_branch_block_its_deletion_with_counts(): void
    {
        $manager = $this->makeStaff(UserRole::MANAGER, $this->doomed);
        $this->makeStaff(UserRole::COOK, $this->doomed);
        $terminal = $this->pairTerminal($this->owner, $this->doomed, DeviceType::KDS);
        $zone = $this->makeZone(['branch_id' => $this->doomed->id]);

        $this->deleteDoomed()->assertStatus(422)
            ->assertJsonPath('data.reason', 'branch_in_use')
            ->assertJsonPath('data.staff', 2)
            ->assertJsonPath('data.devices', 1)
            ->assertJsonPath('data.zones', 1)
            ->assertJsonPath('message', "Filialni o'chirib bo'lmaydi: unga 2 ta xodim, 1 ta ulangan qurilma, 1 ta yetkazib berish hududi biriktirilgan. Avval xodimlarni boshqa filialga o'tkazing, qurilmalarni bekor qiling va hududlarni boshqa filialga biriktiring yoki o'chiring. O'chirilsa ular butun restoranga tegishli bo'lib qolardi.");
        $this->assertNotNull(Branch::find($this->doomed->id));
        $this->assertSame($this->doomed->id, (int) $manager->fresh()->branch_id);

        // Moved away, revoked, re-pointed: one by one the reasons go
        $manager->forceFill(['branch_id' => $this->branch->id])->save();
        \App\Models\User::where('branch_id', $this->doomed->id)->update(['branch_id' => null]);
        $this->deleteDoomed()->assertStatus(422)->assertJsonPath('data.staff', 0)->assertJsonPath('data.devices', 1)
            ->assertJsonPath('message', "Filialni o'chirib bo'lmaydi: unga 1 ta ulangan qurilma, 1 ta yetkazib berish hududi biriktirilgan. Avval xodimlarni boshqa filialga o'tkazing, qurilmalarni bekor qiling va hududlarni boshqa filialga biriktiring yoki o'chiring. O'chirilsa ular butun restoranga tegishli bo'lib qolardi.");

        Device::whereKey($terminal['device']->id)->update(['revoked_at' => now()]);
        $this->deleteDoomed()->assertStatus(422)->assertJsonPath('data.devices', 0)->assertJsonPath('data.zones', 1);

        $zone->forceFill(['branch_id' => $this->branch->id])->save();
        $this->deleteDoomed()->assertOk();
        $this->assertNull(Branch::find($this->doomed->id));
    }

    /**
     * M4 stage 3 audit: the branch's foreign keys are ON DELETE CASCADE into the money tables. A branch that never had
     * an order may still have shifts, cash movements, booking deposits, banquet advances, tips, QR payments or pay
     * statements: deleting it would delete them without a word. Such a branch is made inactive instead.
     */
    public function test_a_branch_with_shift_or_money_history_and_no_order_is_not_deleted(): void
    {
        $terminal = $this->pairTerminal($this->owner, $this->doomed, DeviceType::POS);
        $shift = PosShift::create([
            'store_id' => $this->store->id, 'branch_id' => $this->doomed->id, 'device_id' => $terminal['device']->id, 'business_date' => now()->toDateString(),
            'status' => 'closed', 'opened_by' => $this->owner->id, 'opened_at' => now()->subHours(3), 'opening_cash' => '100000.00', 'closed_by' => $this->owner->id, 'closed_at' => now(),
        ]);
        $movement = CashMovement::create([
            'store_id' => $this->store->id, 'branch_id' => $this->doomed->id, 'shift_id' => $shift->id, 'type' => CashMovementType::OPENING, 'amount' => '100000.00', 'user_id' => $this->owner->id,
        ]);
        Device::whereKey($terminal['device']->id)->update(['revoked_at' => now()]); // nothing else is tied to the branch

        $this->deleteDoomed()->assertStatus(422)
            ->assertJsonPath('data.reason', 'branch_in_use')
            ->assertJsonPath('message', "Filialda kassa smenalari yoki pul harakatlari tarixi bor, uni o'chirib bo'lmaydi. O'rniga uni faol emas qiling.");

        $this->assertNotNull(Branch::find($this->doomed->id));
        $this->assertNotNull(PosShift::find($shift->id));
        $this->assertNotNull(CashMovement::find($movement->id));
    }

    /**
     * T5: a branch that never had an order, a shift or a payment may still be named by a voucher, a customer account,
     * a bill, a refund or a fiscal receipt. The delete used to clear their branch_id (ON DELETE SET NULL), and NULL
     * reads as "the whole store"; the keys are NO ACTION now and the API says why before the database has to.
     *
     * @return array<string, array{0: string}>
     */
    public static function journalRowsOfABranch(): array
    {
        return ['a voucher' => ['vouchers'], 'a voucher entry' => ['voucher_entries'], 'a customer account' => ['customer_accounts'], 'an account entry' => ['customer_account_entries'], 'a bill' => ['order_bills'], 'a refund' => ['pos_refunds'], 'a fiscal receipt' => ['fiscal_receipts']];
    }

    /** One row of $table naming the doomed branch and nothing else of it; returns its id. */
    private function journalRow(string $table): int
    {
        $uuid = fn () => (string) \Illuminate\Support\Str::uuid();
        $stamps = ['created_at' => now(), 'updated_at' => now()];
        $base = ['uuid' => $uuid(), 'store_id' => $this->store->id, 'branch_id' => $this->doomed->id];
        $voucher = ['kind' => 'gift', 'code' => strtoupper(\Illuminate\Support\Str::random(12)), 'face_value' => '100000.00', 'balance' => '100000.00', 'valid_from' => now()->toDateString(), 'status' => 'active', 'sale_tender' => 'cash'];
        // The parents live at the store's other branch (or at none): only the row itself names the doomed one
        $elsewhere = ['uuid' => $uuid(), 'store_id' => $this->store->id, 'branch_id' => null];
        $order = fn () => $this->makeOrder(\App\Enums\OrderStatus::DELIVERED);

        return match ($table) {
            'vouchers' => DB::table('vouchers')->insertGetId($base + $voucher + $stamps),
            'voucher_entries' => DB::table('voucher_entries')->insertGetId($base + [
                'voucher_id' => DB::table('vouchers')->insertGetId($elsewhere + $voucher + $stamps), 'type' => 'sale', 'business_date' => now()->toDateString(), 'amount' => '100000.00', 'balance_after' => '100000.00', 'created_at' => now(),
            ]),
            'customer_accounts' => DB::table('customer_accounts')->insertGetId($base + ['name' => 'Qarzdor'] + $stamps),
            'customer_account_entries' => DB::table('customer_account_entries')->insertGetId($base + [
                'customer_account_id' => DB::table('customer_accounts')->insertGetId($elsewhere + ['name' => 'Qarzdor'] + $stamps), 'type' => 'charge', 'amount' => '10000.00', 'balance_after' => '10000.00', 'created_at' => now(),
            ]),
            'order_bills' => DB::table('order_bills')->insertGetId($base + ['order_id' => $order()->id, 'number' => 1, 'basis' => 'order'] + $stamps),
            'pos_refunds' => DB::table('pos_refunds')->insertGetId($base + [
                'order_id' => $refunded = $order()->id, 'amount' => '10000.00', 'method' => 'cash', 'reason' => 'Qaytarildi',
                'payment_id' => DB::table('payments')->insertGetId(['uuid' => $uuid(), 'order_id' => $refunded, 'store_id' => $this->store->id, 'provider' => 'cash', 'amount' => '50000.00', 'status' => 'paid'] + $stamps),
            ] + $stamps),
            'fiscal_receipts' => DB::table('fiscal_receipts')->insertGetId($base + [
                'type' => 'sale', 'payment_form' => 'cash', 'status' => 'pending', 'driver' => 'virtual', 'idempotency_key' => $uuid(), 'total' => '50000.00', 'lines' => '[]', 'payments' => '[]', 'created_at' => now(),
            ]),
        };
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('journalRowsOfABranch')]
    public function test_a_branch_named_only_by_a_journal_row_is_not_deleted(string $table): void
    {
        $id = $this->journalRow($table);

        $this->deleteDoomed()->assertStatus(422)
            ->assertJsonPath('data.reason', 'branch_in_use')
            ->assertJsonPath('data.staff', 0)
            ->assertJsonPath('message', "Filialda kassa smenalari yoki pul harakatlari tarixi bor, uni o'chirib bo'lmaydi. O'rniga uni faol emas qiling.");

        $this->assertNotNull(Branch::find($this->doomed->id));
        $this->assertSame($this->doomed->id, (int) DB::table($table)->where('id', $id)->value('branch_id'), "{$table}.branch_id still names the branch");
    }

    /**
     * T5: a row written for the branch between the check and the delete (a till that was still open). The check is
     * taken out here to stand for that moment: the database refuses the delete (NO ACTION, SQLSTATE 23503) and the
     * owner gets the same 422, not a 500. The refusal is rolled back to a savepoint: the request goes on (the counts
     * of the answer are read after it) and nothing of the branch is touched.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('journalRowsOfABranch')]
    public function test_a_row_written_between_the_check_and_the_delete_is_refused_by_the_database_as_the_same_422(string $table): void
    {
        $id = $this->journalRow($table);
        $this->makeStaff(UserRole::COOK, $this->doomed);
        $this->app->bind(BranchService::class, fn ($app) => new class ($app->make(\App\Services\Audit\AuditLogger::class), $app->make(\App\Domain\Delivery\ZoneResolver::class), $app->make(\App\Domain\Partner\Pause\BranchPauses::class), $app->make(\App\Domain\Delivery\DistanceTariffs::class)) extends BranchService {
            public function deletionRefusal(Branch $branch): ?string
            {
                return null;
            }
        });

        $this->deleteDoomed()->assertStatus(422)
            ->assertJsonPath('data.reason', 'branch_in_use')
            ->assertJsonPath('data.staff', 1)
            ->assertJsonPath('message', "Filialda kassa smenalari yoki pul harakatlari tarixi bor, uni o'chirib bo'lmaydi. O'rniga uni faol emas qiling.");

        $this->assertNotNull(Branch::find($this->doomed->id));
        $this->assertSame($this->doomed->id, (int) DB::table($table)->where('id', $id)->value('branch_id'));
        $this->assertSame(0, \App\Models\AuditLog::where('action', 'branch.deleted')->count());
    }

    /** The check is taken out for its first call only (the moment before the row was written); later calls are real. */
    private function skipTheFirstCheck(): void
    {
        $this->app->bind(BranchService::class, fn ($app) => new class ($app->make(\App\Services\Audit\AuditLogger::class), $app->make(\App\Domain\Delivery\ZoneResolver::class), $app->make(\App\Domain\Partner\Pause\BranchPauses::class), $app->make(\App\Domain\Delivery\DistanceTariffs::class)) extends BranchService {
            private bool $asked = false;

            public function deletionRefusal(Branch $branch): ?string
            {
                [$first, $this->asked] = [!$this->asked, true];

                return $first ? null : parent::deletionRefusal($branch);
            }
        });
    }

    /** T5: after the database refused, the check is asked again, so an order written in between gets its own sentence. */
    public function test_an_order_written_between_the_check_and_the_delete_is_refused_with_the_orders_sentence(): void
    {
        $this->makeOrder(\App\Enums\OrderStatus::NEW, ['branch_id' => $this->doomed->id]);
        $this->skipTheFirstCheck();

        $this->deleteDoomed()->assertStatus(422)
            ->assertJsonPath('data.reason', 'branch_in_use')
            ->assertJsonPath('message', "Filialda buyurtmalar bor, uni o'chirib bo'lmaydi. O'rniga uni faol emas qiling.");
        $this->assertNotNull(Branch::find($this->doomed->id));
    }

    /**
     * Only a foreign-key refusal is the 422: any other failure of the delete is thrown on (here a division by zero,
     * SQLSTATE 22012, raised while the row is being deleted), and it too is rolled back to the savepoint.
     */
    public function test_another_database_error_during_the_delete_is_thrown_on_not_answered_as_a_refusal(): void
    {
        Branch::deleting(fn () => DB::statement('SELECT 1 / 0'));

        try {
            app(BranchService::class)->delete($this->doomed);
            $this->fail('the error must reach the caller');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertSame('22012', (string) $e->getCode());
        }

        $this->assertNotNull(Branch::find($this->doomed->id), 'the surrounding transaction is usable and the branch is there');
        $this->assertSame(0, \App\Models\AuditLog::where('action', 'branch.deleted')->count());
    }

    /** T5: the branch and its audit line go together or not at all (one transaction level). */
    public function test_a_branch_is_not_deleted_when_its_audit_line_cannot_be_written(): void
    {
        \App\Models\AuditLog::creating(function (\App\Models\AuditLog $line) {
            if ($line->action === 'branch.deleted') {
                throw new \RuntimeException('no journal');
            }
        });

        try {
            app(BranchService::class)->delete($this->doomed);
            $this->fail('the failure must reach the caller');
        } catch (\RuntimeException $e) {
            $this->assertSame('no journal', $e->getMessage());
        }

        $this->assertSame(1, DB::table('branches')->where('id', $this->doomed->id)->count());
    }

    /**
     * Drift guard for BranchService::HISTORY_TABLES: the tables under the tenant policy whose foreign key to branches
     * refuses the delete (NO ACTION or RESTRICT) are exactly orders and that list. A new journal with a branch_id, or
     * a key whose action changes, fails here until deletionRefusal asks about it (a key kept ON DELETE SET NULL, as
     * audit_logs.branch_id, is not one).
     */
    public function test_the_refusal_asks_every_table_under_the_policy_whose_branch_key_refuses_the_delete(): void
    {
        $rows = DB::select(
            "SELECT DISTINCT c.conrelid::regclass::text AS child
               FROM pg_constraint c
              WHERE c.contype = 'f' AND c.conparentid = 0 AND c.confrelid = 'branches'::regclass AND c.confdeltype IN ('a', 'r')",
        );
        $refusing = array_values(array_intersect(array_map(fn ($row) => (string) $row->child, $rows), \App\Support\Tenancy\TenantRls::TABLES));
        // Phase 8, H0: an alert has its order's branch, so `orders` refuses first (Partner\ContractSchemaTest: a row cannot
        // name another branch's store); the alarm settings of the branch are deleted with it (BranchService::delete)
        // H2: so are its SMS settings, its pauses, its delivery prices by the kilometre and its stop-list history
        $notAsked = ['order_alerts', 'order_alert_subscriptions', 'partner_alert_settings', 'branch_pauses', 'branch_delivery_tariffs', 'stop_list_history',
            // Goes with the branch while nothing came of it; an applied one has its receipt, which refuses first
            'stock_imports'];
        $asked = ['orders', ...BranchService::HISTORY_TABLES, ...BranchService::COURIER_TABLES, ...$notAsked];
        sort($refusing);
        sort($asked);

        $this->assertSame($asked, $refusing);
        $this->assertSame(count($asked), count(array_unique($asked)));
    }

    /** Phase 7 (K1): a branch a courier worked a shift in keeps it, and the refusal says so in its own words. */
    public function test_a_branch_with_a_courier_shift_is_refused_in_its_own_words(): void
    {
        $courier = $this->makeStaff(UserRole::COURIER, $this->doomed);
        \App\Domain\Courier\Models\CourierShift::create([
            'store_id' => $this->doomed->store_id, 'branch_id' => $this->doomed->id, 'courier_id' => $courier->id,
            'started_at' => now()->subHours(3), 'ended_at' => now()->subHour(), 'end_reason' => 'manual',
        ]);

        $this->assertSame(BranchService::COURIER_REFUSAL, app(BranchService::class)->deletionRefusal($this->doomed));
        $this->deleteDoomed()->assertStatus(422)->assertJsonPath('message', BranchService::COURIER_REFUSAL);
        $this->assertNotNull(Branch::find($this->doomed->id));
    }

    public function test_the_older_reasons_still_come_first_and_carry_the_counts(): void
    {
        $this->makeStaff(UserRole::CASHIER, $this->doomed);
        $this->makeOrder(\App\Enums\OrderStatus::DELIVERED, ['branch_id' => $this->doomed->id]);

        $this->deleteDoomed()->assertStatus(422)
            ->assertJsonPath('message', "Filialda buyurtmalar bor, uni o'chirib bo'lmaydi. O'rniga uni faol emas qiling.")
            ->assertJsonPath('data.staff', 1);
    }
}
