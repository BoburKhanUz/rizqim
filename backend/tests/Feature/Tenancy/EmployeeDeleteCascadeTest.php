<?php

namespace Tests\Feature\Tenancy;

use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Feature\AccessFixtures;
use Tests\TestCase;

/**
 * M4 stage 3, security review H1: `DELETE /owner/employees/{id}` must not reach another store's money. A person is
 * one users row whatever they do: a store's employee who also bought at another store owns orders there
 * (orders.user_id ON DELETE CASCADE, and bills, payments, refunds, QR payments cascade from orders). Foreign-key
 * actions run as the table owner: no row-level security policy sees them. So an employee with a customer's history is
 * not deleted but taken out of the store; the answer to the owner is the same.
 */
class EmployeeDeleteCascadeTest extends TestCase
{
    use AccessFixtures;
    use RefreshDatabase;

    public function test_removing_an_employee_who_bought_at_another_store_leaves_that_stores_order_and_payment(): void
    {
        $this->setUpLifecycleStore(); // store A, with the product the checkout buys
        $storeB = $this->makeStore('Boshqa');
        $ownerB = $this->makeStaff(UserRole::OWNER, null, $storeB);
        $employeeB = $this->givePin($this->makeStaff(UserRole::CASHIER, $this->makeBranch($storeB, 'B filial'), $storeB));
        $token = $employeeB->createToken('t')->plainTextToken;
        $order = $this->checkout($employeeB, 2, 'cash', 'pickup');
        $this->assertSame([$this->store->id, 1], [(int) $order->store_id, DB::table('payments')->where('order_id', $order->id)->count()]);

        $this->bearerJson('DELETE', "/api/v1/owner/employees/{$employeeB->id}", $ownerB->createToken('t')->plainTextToken)
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => "Xodim tizimdan o'chirildi.", 'data' => null]);

        $this->assertSame(1, DB::table('orders')->where('id', $order->id)->count(), "store A's order is still there");
        $this->assertSame(1, DB::table('payments')->where('order_id', $order->id)->count(), "store A's payment is still there");
        // Out of the store: no role, no store, no PIN, no session; the person stays as the customer they also are
        $person = User::findOrFail($employeeB->id);
        $this->assertSame([UserRole::CUSTOMER, null, null, null], [$person->role, $person->store_id, $person->branch_id, $person->pin_hash]);
        $this->assertSame(0, PersonalAccessToken::where('tokenable_id', $employeeB->id)->count());
        $this->bearerJson('GET', '/api/v1/owner/employees', $token)->assertUnauthorized();
        $this->bearerJson('GET', '/api/v1/owner/employees', $ownerB->createToken('t2')->plainTextToken)
            ->assertOk()->assertJsonMissing(['id' => $employeeB->id]);
    }

    /**
     * Audit of the same route: the delete's ON DELETE SET NULL actions would also erase WHO from the store's own money
     * journal (payments.received_by, pos_shifts.opened_by, cash_movements.user_id, orders.waiter_id, audit_logs.user_id
     * and many more). Staff who did anything keep their users row, out of the store.
     *
     * @return array<string, array{0: string}>
     */
    public static function activities(): array
    {
        return ['took a payment' => ['payment'], 'opened a shift' => ['shift'], 'served an order' => ['waiter'], 'delivered an order' => ['courier'], 'acted in the journal' => ['audit']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('activities')]
    public function test_an_employee_who_did_anything_in_the_store_keeps_their_name_on_it(string $activity): void
    {
        $this->setUpLifecycleStore();
        $staff = $this->givePin($this->makeStaff(UserRole::CASHIER, $this->branch));
        $order = $this->makeOrder(\App\Enums\OrderStatus::DELIVERED, match ($activity) {
            'waiter' => ['waiter_id' => $staff->id],
            'courier' => ['courier_id' => $staff->id],
            default => [],
        });
        $row = match ($activity) {
            'payment' => ['payments', 'received_by', DB::table('payments')->insertGetId(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'order_id' => $order->id, 'store_id' => $this->store->id, 'provider' => 'cash', 'amount' => '50000.00', 'status' => 'paid', 'received_by' => $staff->id, 'created_at' => now(), 'updated_at' => now()])],
            'shift' => ['pos_shifts', 'opened_by', DB::table('pos_shifts')->insertGetId(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'business_date' => now()->toDateString(), 'status' => 'closed', 'opened_by' => $staff->id, 'opened_at' => now(), 'created_at' => now(), 'updated_at' => now()])],
            'waiter' => ['orders', 'waiter_id', $order->id],
            'courier' => ['orders', 'courier_id', $order->id],
            'audit' => ['audit_logs', 'user_id', \App\Models\AuditLog::create(['store_id' => $this->store->id, 'user_id' => $staff->id, 'action' => 'pos.shift_opened'])->id],
        };

        $this->bearerJson('DELETE', "/api/v1/owner/employees/{$staff->id}", $this->owner->createToken('t')->plainTextToken)
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => "Xodim tizimdan o'chirildi.", 'data' => null]);

        $this->assertSame($staff->id, (int) DB::table($row[0])->where('id', $row[2])->value($row[1]), "{$row[0]}.{$row[1]} still names the person");
        $person = User::findOrFail($staff->id);
        $this->assertSame([UserRole::CUSTOMER, null, null, null], [$person->role, $person->store_id, $person->branch_id, $person->pin_hash]);
    }

    /**
     * Keshbek review H1: any user can be a referrer (ref_<id>), staff included. The balance (keshbek held or owed) and
     * the friends' referred_by are on the users row: a delete would drop the platform's liability (or a debt) without
     * a record and cut the friends loose (ON DELETE SET NULL). Either one keeps the row, as any other history does.
     *
     * @return array<string, array{0: string}>
     */
    public static function keshbekHistory(): array
    {
        return ['holds keshbek' => ['balance'], 'owes keshbek' => ['debt'], 'referred a friend' => ['referral']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('keshbekHistory')]
    public function test_an_employee_with_keshbek_or_a_referred_friend_keeps_the_row(string $what): void
    {
        $this->setUpLifecycleStore();
        $staff = $this->givePin($this->makeStaff(UserRole::CASHIER, $this->branch));
        $friend = null;
        match ($what) {
            'balance' => DB::table('users')->where('id', $staff->id)->update(['balance' => '5000.00']),
            'debt' => DB::table('users')->where('id', $staff->id)->update(['balance' => '-5000.00']),
            'referral' => $friend = $this->makeCustomer(0, ['referred_by' => $staff->id]),
        };
        $friend?->forceFill(['referred_by' => $staff->id])->save();

        $this->bearerJson('DELETE', "/api/v1/owner/employees/{$staff->id}", $this->owner->createToken('t')->plainTextToken)
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => "Xodim tizimdan o'chirildi.", 'data' => null]);

        $person = User::findOrFail($staff->id);
        $this->assertSame([UserRole::CUSTOMER, null, null, null], [$person->role, $person->store_id, $person->branch_id, $person->pin_hash]);
        $this->assertSame(match ($what) { 'balance' => '5000.00', 'debt' => '-5000.00', default => '0.00' }, (string) $person->balance);
        if ($friend !== null) {
            $this->assertSame($staff->id, (int) $friend->fresh()->referred_by, 'the friend still names the referrer');
        }
    }

    /** A voucher row of $storeId, written as a till would leave it (only the columns this test reads matter). */
    private function voucherRow(int $storeId, array $attributes = []): int
    {
        return DB::table('vouchers')->insertGetId(array_merge([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'store_id' => $storeId, 'kind' => 'gift', 'code' => strtoupper(\Illuminate\Support\Str::random(12)),
            'face_value' => '100000.00', 'balance' => '100000.00', 'valid_from' => now()->toDateString(), 'status' => 'active', 'sale_tender' => 'cash',
            'created_at' => now(), 'updated_at' => now(),
        ], $attributes));
    }

    private function billRow(Order $order, array $attributes = []): int
    {
        return DB::table('order_bills')->insertGetId(array_merge([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'store_id' => $order->store_id, 'order_id' => $order->id, 'number' => 1, 'basis' => 'order',
            'created_at' => now(), 'updated_at' => now(),
        ], $attributes));
    }

    /**
     * T5: User::hasHistory is the cheap first answer and does not look at every column that names a user. The foreign
     * keys into the tables under the tenant policy are NO ACTION (migration 2026_12_25_100000), so the database
     * refuses to delete a person whom such a column names: the delete is tried in a savepoint and the person is then
     * retired, exactly as staff with known history are. The owner's answer is the same and the row keeps the name.
     *
     * @return array<string, array{0: string}>
     */
    public static function tracesHasHistoryDoesNotAsk(): array
    {
        return [
            'managed an order' => ['orders.manager_id'],
            'gave a discount' => ['orders.discount_by'],
            'cancelled an order' => ['orders.cancelled_by'],
            'sold a voucher' => ['vouchers.sold_by'],
            'made a bill' => ['order_bills.created_by'],
            'is named by another store\'s voucher' => ['vouchers.sold_by@other'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tracesHasHistoryDoesNotAsk')]
    public function test_an_employee_named_only_by_a_column_the_history_check_does_not_ask_is_retired_not_deleted(string $trace): void
    {
        $this->setUpLifecycleStore();
        $staff = $this->givePin($this->makeStaff(UserRole::MANAGER, $this->branch));
        $order = $this->makeOrder(\App\Enums\OrderStatus::DELIVERED);
        [$table, $column] = explode('.', explode('@', $trace)[0]);
        $rowId = match ($trace) {
            'vouchers.sold_by' => $this->voucherRow($this->store->id, ['sold_by' => $staff->id]),
            // A row of ANOTHER store: the tenant role of the owner's request cannot see it, the foreign key can
            'vouchers.sold_by@other' => $this->voucherRow($this->makeStore('Boshqa')->id, ['sold_by' => $staff->id]),
            'order_bills.created_by' => $this->billRow($order, ['created_by' => $staff->id]),
            default => tap($order->id, fn () => DB::table('orders')->where('id', $order->id)->update([$column => $staff->id])),
        };
        $this->assertFalse($staff->fresh()->hasHistory(), 'the cheap check does not see this trace: the database must');

        $this->bearerJson('DELETE', "/api/v1/owner/employees/{$staff->id}", $this->owner->createToken('t')->plainTextToken)
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => "Xodim tizimdan o'chirildi.", 'data' => null]);

        $this->assertSame($staff->id, (int) DB::table($table)->where('id', $rowId)->value($column), "{$trace} still names the person");
        $person = User::findOrFail($staff->id);
        $this->assertSame([UserRole::CUSTOMER, null, null, null], [$person->role, $person->store_id, $person->branch_id, $person->pin_hash]);
        $this->assertSame(0, PersonalAccessToken::where('tokenable_id', $staff->id)->count());
        // The refused delete was rolled back to its savepoint: the surrounding transaction went on and still works
        $this->bearerJson('GET', '/api/v1/owner/employees', $this->owner->createToken('t2')->plainTextToken)
            ->assertOk()->assertJsonMissing(['id' => $staff->id]);
    }

    /**
     * T5, the other place a users row is deleted: an unclaimed invite row merged into the account that accepted it
     * (User::mergeInviteInto). An invite row can be named too (an owner may pick a not yet joined manager on an
     * order): the merge must not fail on the refused delete, and must keep everything else it did.
     */
    public function test_an_invite_row_named_by_a_journal_row_is_retired_by_the_merge_not_deleted(): void
    {
        $this->setUpLifecycleStore();
        $invite = User::create(['name' => 'Yangi menejer', 'telegram_id' => 'temp_' . uniqid(), 'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'role' => UserRole::MANAGER, 'telegram_invite_token' => 'emp_' . uniqid()]);
        $account = $this->makeCustomer(0, ['telegram_id' => '7123456']);
        $order = $this->makeOrder(\App\Enums\OrderStatus::DELIVERED, ['manager_id' => $invite->id]);
        $voucher = $this->voucherRow($this->store->id, ['blocked_by' => $invite->id]);
        $this->assertFalse($invite->fresh()->hasHistory());

        $invite->mergeInviteInto($account, ['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'role' => UserRole::MANAGER, 'name' => 'Yangi menejer']);

        $account->refresh();
        $this->assertSame([UserRole::MANAGER, $this->store->id, $this->branch->id], [$account->role, (int) $account->store_id, (int) $account->branch_id], 'the account took the invite');
        $this->assertSame($invite->id, (int) $order->fresh()->manager_id);
        $this->assertSame($invite->id, (int) DB::table('vouchers')->where('id', $voucher)->value('blocked_by'));
        $row = User::findOrFail($invite->id);
        $this->assertSame([UserRole::CUSTOMER, null, null, null], [$row->role, $row->store_id, $row->branch_id, $row->telegram_invite_token]);
    }

    /** The savepoint is what keeps a caller's transaction alive: PostgreSQL aborts a transaction on any error. */
    public function test_a_refused_delete_leaves_the_callers_transaction_usable_and_other_errors_are_thrown_on(): void
    {
        $this->setUpLifecycleStore();
        $staff = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $this->voucherRow($this->store->id, ['sold_by' => $staff->id]);

        $deleted = DB::transaction(function () use ($staff) {
            $deleted = $staff->deleteOrRetire();
            DB::table('users')->where('id', $staff->id)->update(['name' => 'Keyin yozildi']); // 25P02 without the savepoint

            return $deleted;
        });

        $this->assertFalse($deleted);
        $this->assertSame(['Keyin yozildi', UserRole::CUSTOMER], [$staff->fresh()->name, $staff->fresh()->role]);

        $clean = $this->makeStaff(UserRole::COOK, $this->branch);
        $this->assertTrue($clean->deleteOrRetire());
        $this->assertNull(User::find($clean->id));

        // Only a foreign-key refusal means "retire": any other failure of the delete is the caller's to see. Here a
        // division by zero (SQLSTATE 22012) raised while the row is being deleted
        $other = $this->makeStaff(UserRole::COOK, $this->branch);
        User::deleting(function (User $user) use ($other) {
            if ($user->is($other)) {
                DB::statement('SELECT 1 / 0');
            }
        });
        $code = DB::transaction(function () use ($other) {
            try {
                $other->deleteOrRetire();
                $code = null;
            } catch (\Illuminate\Database\QueryException $e) {
                $code = (string) $e->getCode();
            }
            DB::table('users')->where('id', $other->id)->update(['name' => 'Xatodan keyin']); // the savepoint was rolled back

            return $code;
        });
        $this->assertSame('22012', $code, 'thrown on, not answered by retiring');
        $other->refresh();
        $this->assertSame(['Xatodan keyin', UserRole::COOK, $this->store->id], [$other->name, $other->role, (int) $other->store_id], 'neither deleted nor retired');
    }

    /** A delete that a model event calls off leaves the row: the person is retired, as after a refusal. */
    public function test_a_delete_called_off_by_a_model_event_retires_the_person(): void
    {
        $this->setUpLifecycleStore();
        $staff = $this->makeStaff(UserRole::CASHIER, $this->branch);
        User::deleting(fn (User $user) => !$user->is($staff));

        $this->assertFalse($staff->deleteOrRetire());
        $this->assertSame([UserRole::CUSTOMER, null], [$staff->fresh()->role, $staff->fresh()->store_id]);
    }

    public function test_an_account_that_never_did_anything_is_deleted_as_before(): void
    {
        $this->setUpLifecycleStore();
        $cook = $this->makeStaff(UserRole::COOK, $this->branch);
        $this->assertSame('0.00', (string) $cook->fresh()->balance);
        $this->makeCustomer(0, ['referred_by' => null]);
        $this->makeOrder(\App\Enums\OrderStatus::NEW);

        $this->bearerJson('DELETE', "/api/v1/owner/employees/{$cook->id}", $this->owner->createToken('t')->plainTextToken)->assertOk();

        $this->assertNull(User::find($cook->id));
        $this->assertSame(1, Order::where('store_id', $this->store->id)->count());
    }

    /**
     * T3-B1 review A4: user_attributions.user_id is ON DELETE RESTRICT. A customer whom a campaign brought and who was
     * later invited as staff has such a row: removing them from the store must not fail on it (and must not take the
     * first touch away): the person is taken out of the store and stays the customer they are.
     */
    public function test_removing_an_employee_whom_a_campaign_brought_keeps_the_person_and_the_first_touch(): void
    {
        $this->setUpLifecycleStore();
        $staff = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $campaign = \App\Models\Campaign::create(['code' => 'tg_ads_1', 'name' => 'Bahor', 'channel' => 'telegram_ads', 'starts_at' => now()->subDay(), 'is_active' => true]);
        DB::table('user_attributions')->insert(['user_id' => $staff->id, 'campaign_id' => $campaign->id, 'start_kind' => 1, 'source' => 1, 'first_seen_at' => now(), 'created_at' => now()]);
        $this->assertTrue($staff->hasHistory());

        $this->bearerJson('DELETE', "/api/v1/owner/employees/{$staff->id}", $this->owner->createToken('t')->plainTextToken)
            ->assertOk()
            ->assertExactJson(['success' => true, 'message' => "Xodim tizimdan o'chirildi.", 'data' => null]);

        $person = User::findOrFail($staff->id);
        $this->assertSame([UserRole::CUSTOMER, null], [$person->role, $person->store_id]);
        $this->assertSame(1, DB::table('user_attributions')->where('user_id', $staff->id)->count());
    }
}
