<?php

namespace Tests\Feature\Account\Deletion;

use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Domain\Account\Deletion\AccountEraser;
use App\Domain\Account\Deletion\ErasedAccountMarkers;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Address;
use App\Models\Complaint;
use App\Models\Device;
use App\Models\KeshbekTransfer;
use App\Models\Order;
use App\Models\OrderRefundRequest;
use App\Models\PromoCode;
use App\Models\StoreRating;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 9, C0-S3 (plan 3.1 "Hisobni o'chirish"): what the daily job does on the 14th day, and what stays of the
 * account afterwards: nothing that names the person; the orders, the reviews and the money rows; and, for a debtor or
 * a customer banned from cash, a marker under a keyed hash of the phone.
 */
class AccountErasureTest extends TestCase
{
    use RefreshDatabase;
    use DeletionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->setUpDeletion();
    }

    /** @return array<string, mixed> the users row as the database holds it */
    private function row(User $user): array
    {
        return (array) DB::table('users')->where('id', $user->id)->first();
    }

    private function erase(User $user, array $body = []): AccountDeletionRequest
    {
        $request = $this->askDeletion($user, $body);
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->runDailyJob();

        return $request->refresh();
    }

    public function test_nothing_is_erased_before_the_wait_is_over(): void
    {
        $customer = $this->smsCustomer(7000);
        $request = $this->askDeletion($customer, ['forfeit_keshbek' => true]);

        $this->travelTo($request->execute_after->copy()->subMinute());
        $this->runDailyJob();

        $this->assertSame('pending', $request->refresh()->state);
        $this->assertSame($customer->phone, $this->row($customer)['phone']);
        $this->assertSame('7000.00', (string) $this->row($customer)['balance']);
        $this->assertSame(0, KeshbekTransfer::query()->count());
    }

    public function test_on_the_day_the_person_is_gone_and_the_orders_reviews_and_money_rows_stay_at_every_store(): void
    {
        $customer = $this->smsCustomer(0, ['name' => 'Aziza Karimova', 'telegram_id' => '555000111', 'telegram_username' => 'aziza_k', 'telegram_photo_url' => 'https://t.me/i/userpic/a.jpg', 'address' => 'Chilonzor 5', 'email' => 'aziza@example.test']);
        $friend = $this->makeCustomer();
        DB::table('users')->where('id', $friend->id)->update(['referred_by' => $customer->id]);

        // Two stores: the customer is one person at both, the erasure reaches every store's rows
        $otherStore = $this->makeStore('Ikkinchi do\'kon');
        $otherBranch = $this->makeBranch($otherStore, 'B');
        $address = Address::create(['user_id' => $customer->id, 'title' => 'Uy', 'address' => 'Chilonzor 5-12', 'latitude' => 41.28, 'longitude' => 69.2, 'apartment' => '12', 'comment' => 'domofon 12']);
        $first = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $customer->id, 'notes' => 'Qo\'ng\'iroq qiling: 90 123 45 67', 'address_id' => $address->id,
            'shipping_address' => ['address' => 'Chilonzor 5-12', 'latitude' => 41.28, 'longitude' => 69.2, 'apartment' => '12', 'floor' => '3']]);
        $second = $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $customer->id, 'store_id' => $otherStore->id, 'branch_id' => $otherBranch->id, 'notes' => 'eshik oldida']);
        $bystander = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $friend->id, 'notes' => 'begona izoh']);
        $rating = StoreRating::create(['user_id' => $customer->id, 'store_id' => $this->store->id, 'order_id' => $first->id, 'rating' => 4, 'comment' => 'Mazali, rahmat']);
        $complaint = Complaint::create(['order_id' => $second->id, 'user_id' => $customer->id, 'type' => 'OTHER', 'description' => 'Kech keldi']);
        // Closed: an open complaint would postpone the erasure (AccountDeletionReviewTest)
        $complaint->forceFill(['status' => 'closed'])->save();
        $device = Device::create(['user_id' => $customer->id, 'type' => 'customer_mobile', 'name' => 'Aziza iPhone', 'platform' => 'ios', 'push_token' => 'push-token-1']);
        DB::table('notification_preferences')->insert(['user_id' => $customer->id, 'type' => 'order_status', 'channel' => 'telegram', 'enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('area_demand_requests')->insert(['user_id' => $customer->id, 'lat' => 41.281, 'lng' => 69.201, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('notification_logs')->insert(['user_id' => $customer->id, 'order_id' => $first->id, 'type' => 'order_status', 'status' => 'sent']);
        DB::table('analytics_events')->insert(['received_at' => now(), 'occurred_at' => now(), 'session_id' => (string) \Illuminate\Support\Str::uuid(), 'event_uid' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $customer->id, 'event' => 1, 'source' => 1, 'platform' => 1]);
        DB::table('sessions')->insert(['id' => 'sess-1', 'user_id' => $customer->id, 'ip_address' => '203.0.113.9', 'user_agent' => 'UA', 'payload' => 'x', 'last_activity' => time()]);

        $request = $this->askDeletion($customer);
        // A session opened during the wait (signing in is allowed) ends with the account
        $late = $this->tokenOf($customer);
        $this->travelTo($request->execute_after->copy()->addHour());
        $job = $this->runDailyJob();
        $this->assertSame(['erased' => 1, 'postponed' => 0, 'failed' => 0], array_intersect_key($job->result, ['erased' => 0, 'postponed' => 0, 'failed' => 0]));

        $row = $this->row($customer);
        $this->assertSame(StoreRating::DELETED_AUTHOR, $row['name']);
        foreach (['phone', 'email', 'telegram_id', 'telegram_username', 'telegram_photo_url', 'address', 'phone_verified_at', 'phone_verified_via', 'remember_token', 'referred_by', 'deletion_requested_at'] as $column) {
            $this->assertNull($row[$column], "users.{$column} is cleared");
        }
        $this->assertNotNull($row['erased_at']);
        $this->assertSame(UserRole::CUSTOMER->value, $row['role']);
        $this->assertFalse(password_verify('password', (string) $row['password']), 'the old password opens nothing');

        // No row of the database holds the name, the phone or the Telegram id any more (searched as text, every table)
        foreach (['Aziza', $customer->phone, substr((string) $customer->phone, -9), '555000111', 'aziza_k', 'Chilonzor', 'push-token-1', '203.0.113.9', 'domofon'] as $needle) {
            $this->assertSame([], $this->tablesHolding($needle), "'{$needle}' is still stored");
        }

        // What the account owned is deleted
        foreach (['addresses', 'notification_preferences', 'area_demand_requests', 'notification_logs', 'analytics_events', 'sessions', 'refresh_tokens'] as $table) {
            $this->assertSame(0, DB::table($table)->where('user_id', $customer->id)->count(), $table);
        }
        $this->assertSame(0, DB::table('devices')->where('user_id', $customer->id)->count());
        $this->assertNull(Device::find($device->id));
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $customer->id)->where('tokenable_type', $customer->getMorphClass())->count());
        $this->bearerJson('GET', '/api/v1/me/deletion', $late)->assertStatus(401);

        // The orders stay at both stores, without the address, the coordinates and the customer's note
        foreach ([$first, $second] as $order) {
            $kept = (array) DB::table('orders')->where('id', $order->id)->first();
            $this->assertSame($customer->id, (int) $kept['user_id'], 'the order still belongs to the (nameless) account row');
            $this->assertNull($kept['shipping_address']);
            $this->assertNull($kept['notes']);
            $this->assertNull($kept['address_id']);
            $this->assertSame('50000.00', (string) $kept['total_price']);
        }
        $this->assertSame('begona izoh', DB::table('orders')->where('id', $bystander->id)->value('notes'), "another customer's order is not touched");

        // The review stays as written under the nameless author; the complaint stays with its order
        $kept = (array) DB::table('store_ratings')->where('id', $rating->id)->first();
        $this->assertSame([null, 4, 'Mazali, rahmat'], [$kept['user_id'], (int) $kept['rating'], $kept['comment']]);
        $this->assertSame(StoreRating::DELETED_AUTHOR, StoreRating::with('user')->find($rating->id)->user->name);
        $this->assertSame(1, DB::table('complaints')->where('id', $complaint->id)->where('user_id', $customer->id)->count());

        // The friend loses the referrer: nobody earns a bonus for an account that is gone
        $this->assertNull(DB::table('users')->where('id', $friend->id)->value('referred_by'));

        // The request is closed and holds no personal data; no marker: nothing to carry
        $request->refresh();
        $this->assertSame('done', $request->state);
        $this->assertNotNull($request->done_at);
        $this->assertSame('0.00', (string) $request->keshbek_forfeited);
        $this->assertSame(0, DB::table('erased_account_markers')->count());

        // The same person signing in again is a stranger: a new, empty account
        $this->assertNull(User::query()->where('phone', $customer->phone)->first());
        $this->assertNull(User::query()->where('telegram_id', '555000111')->first());

        // Run again: nothing more happens
        $this->runDailyJob();
        $this->assertSame(1, AccountDeletionRequest::query()->where('state', 'done')->count());
    }

    /**
     * Every text-like column of every table, searched for the needle (case-insensitive).
     *
     * @return list<string> table.column
     */
    private function tablesHolding(string $needle): array
    {
        $columns = DB::select("SELECT c.relname AS t, a.attname AS col FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
            JOIN pg_attribute a ON a.attrelid = c.oid AND a.attnum > 0 AND NOT a.attisdropped
            WHERE n.nspname = current_schema() AND c.relkind IN ('r', 'p') AND NOT c.relispartition
              AND format_type(a.atttypid, a.atttypmod) ~ '^(text|character|json)' AND c.relname NOT IN ('migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs')");
        $found = [];
        foreach ($columns as $column) {
            if (DB::table($column->t)->whereRaw('"' . $column->col . '"::text ILIKE ?', ['%' . str_replace(['%', '_'], ['\%', '\_'], $needle) . '%'])->exists()) {
                $found[] = "{$column->t}.{$column->col}";
            }
        }

        return $found;
    }

    public function test_the_keshbek_is_forfeited_at_the_execution_and_recorded_then(): void
    {
        $customer = $this->smsCustomer(12500);
        $request = $this->askDeletion($customer, ['forfeit_keshbek' => true]);
        $this->assertSame(0, KeshbekTransfer::query()->count(), 'no forfeit at the request');

        // A refund that lands during the wait is part of what is forfeited on the day
        DB::table('users')->where('id', $customer->id)->increment('balance', 2500);
        $executedAt = $request->execute_after->copy()->addHours(3);
        $this->travelTo($executedAt);
        $this->runDailyJob();

        $this->assertSame('0.00', (string) $this->row($customer)['balance']);
        $forfeit = KeshbekTransfer::query()->sole();
        $this->assertSame([$customer->id, null, '15000.00', AccountEraser::REASON_FORFEIT], [$forfeit->from_user_id, $forfeit->to_user_id, (string) $forfeit->amount, $forfeit->reason]);
        $this->assertTrue($forfeit->created_at->equalTo($executedAt), 'the forfeit is booked when it happens, not when it was asked');
        $this->assertSame('15000.00', (string) $request->refresh()->keshbek_forfeited);

        // The balances and their records agree: what left the customers' balances is exactly the forfeit rows
        $this->assertSame('15000.00', AccountEraser::forfeitedTotal()->toString());
        $this->assertSame('0.00', (string) DB::table('users')->sum('balance'));
    }

    public function test_keshbek_that_reaches_an_erased_account_later_is_forfeited_by_the_next_run(): void
    {
        $customer = $this->smsCustomer(1000);
        $request = $this->erase($customer, ['forfeit_keshbek' => true]);
        $this->assertSame('1000.00', (string) $request->keshbek_forfeited);

        // A refund request the store approved after the erasure gave keshbek back to the nameless row
        DB::table('users')->where('id', $customer->id)->increment('balance', 3000);
        $this->travel(1)->days();
        $job = $this->runDailyJob();

        $this->assertSame(1, $job->result['late_forfeits']);
        $this->assertSame('0.00', (string) $this->row($customer)['balance']);
        $this->assertSame(['1000.00', '3000.00'], KeshbekTransfer::query()->orderBy('id')->pluck('amount')->map(fn ($amount) => (string) $amount)->all());
        $this->assertSame('4000.00', (string) $request->refresh()->keshbek_forfeited);
    }

    public function test_a_debt_and_a_cash_ban_survive_under_a_keyed_hash_and_return_to_the_new_account(): void
    {
        config(['orders.cash_pickup_ban' => ['window_days' => 30, 'threshold' => 1]]);
        $debtor = $this->smsCustomer(-5000);
        $phone = (string) $debtor->phone;
        $noShowAt = now()->subDays(3)->startOfSecond();
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $debtor->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'cancel_reason' => CancelReason::NO_SHOW->value, 'created_at' => $noShowAt]);
        $this->assertTrue(Order::cashPickupBanApplies($debtor->id));
        $promo = PromoCode::create(['code' => 'BIRMARTA', 'type' => 'fixed', 'value' => 5000, 'is_active' => true, 'per_user_limit' => 1]);
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $debtor->id, 'promo_code_id' => $promo->id]);

        $request = $this->erase($debtor);
        $erasedAt = now();

        // The debt is not forgiven: it stays on the nameless row, and nothing was forfeited
        $this->assertSame('-5000.00', (string) $this->row($debtor)['balance']);
        $this->assertSame('0.00', (string) $request->keshbek_forfeited);
        $this->assertSame(0, KeshbekTransfer::query()->count());

        $marker = (array) DB::table('erased_account_markers')->sole();
        $this->assertSame(64, strlen($marker['phone_hmac']));
        $this->assertSame('5000.00', (string) $marker['debt']);
        $this->assertTrue($noShowAt->copy()->addDays(30)->equalTo($marker['cash_ban_until']), 'the ban runs to its own end');
        // By the erased account that made the use (a use is counted once however the markers are later split and folded)
        $this->assertSame(["u{$debtor->id}" => [(string) $promo->id => 1]], json_decode($marker['promo_ids'], true));
        $this->assertTrue($erasedAt->copy()->addMonths(12)->equalTo($marker['expires_at']));
        // No plain phone in the marker, and the hash is keyed: it is not a hash anybody can compute from the number
        $this->assertStringNotContainsString(substr($phone, -9), json_encode($marker));
        foreach ([$phone, ltrim($phone, '+')] as $form) {
            $this->assertNotSame(hash('sha256', $form), $marker['phone_hmac']);
        }
        $this->assertSame([], $this->tablesHolding(substr($phone, -9)));

        // Somebody else's phone finds nothing
        $markers = app(ErasedAccountMarkers::class);
        $stranger = $this->smsCustomer();
        $markers->applyTo($stranger, (string) $stranger->phone);
        $this->assertSame('0.00', (string) $this->row($stranger)['balance']);
        $this->assertFalse($markers->cashBanApplies($stranger->id));

        // The same number proved again by SMS: the new account carries the debt, the ban and the promo's use
        $this->travel(5)->days();
        $again = $this->smsCustomer(0, ['phone' => $phone]);
        $markers->applyTo($again, $phone);

        $this->assertSame('-5000.00', (string) $this->row($again)['balance']);
        $this->assertSame('0.00', (string) $this->row($debtor)['balance'], 'the debt moved, it did not double');
        $transfer = KeshbekTransfer::query()->sole();
        $this->assertSame([$debtor->id, $again->id, '-5000.00', ErasedAccountMarkers::REASON_DEBT_CARRIED], [$transfer->from_user_id, $transfer->to_user_id, (string) $transfer->amount, $transfer->reason]);
        $this->assertTrue($markers->cashBanApplies($again->id));
        $this->assertSame(1, $markers->promoUses($again->id, $promo->id));
        $this->assertSame(0, $markers->promoUses($again->id, $promo->id + 1));

        // Applied twice (a second sign-in): nothing doubles
        $markers->applyTo($again, $phone);
        $this->assertSame('-5000.00', (string) $this->row($again)['balance']);
        $this->assertSame(1, KeshbekTransfer::query()->count());

        // The ban ends on its own day
        $this->travelTo($noShowAt->copy()->addDays(30)->addMinute());
        $this->assertFalse($markers->cashBanApplies($again->id));
    }

    public function test_a_marker_is_deleted_when_its_time_is_over(): void
    {
        $debtor = $this->smsCustomer(-5000);
        $phone = (string) $debtor->phone;
        $this->erase($debtor);
        $expires = \Illuminate\Support\Carbon::parse(DB::table('erased_account_markers')->value('expires_at'));

        $this->travelTo($expires->copy()->subDay());
        $this->assertSame(0, $this->runDailyJob()->result['markers_purged']);
        $this->assertSame(1, DB::table('erased_account_markers')->count());

        $this->travelTo($expires->copy()->addMinute());
        $this->assertSame(1, $this->runDailyJob()->result['markers_purged']);
        $this->assertSame(0, DB::table('erased_account_markers')->count());

        // After that the number is a stranger's: nothing is carried; the debt nobody came back for was written off
        // with a record at the purge (AccountDeletionReviewTest)
        $again = $this->smsCustomer(0, ['phone' => $phone]);
        app(ErasedAccountMarkers::class)->applyTo($again, $phone);
        $this->assertSame('0.00', (string) $this->row($again)['balance']);
        $this->assertSame('0.00', (string) $this->row($debtor)['balance']);
    }

    public function test_a_cash_ban_alone_is_kept_only_for_its_own_time(): void
    {
        config(['orders.cash_pickup_ban' => ['window_days' => 30, 'threshold' => 1]]);
        $customer = $this->smsCustomer();
        $noShowAt = now()->subDay()->startOfSecond();
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $customer->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'cancel_reason' => CancelReason::NO_SHOW->value, 'created_at' => $noShowAt]);

        $this->erase($customer);

        $marker = (array) DB::table('erased_account_markers')->sole();
        $this->assertSame('0.00', (string) $marker['debt']);
        $this->assertNull($marker['debt_user_id']);
        $this->assertTrue($noShowAt->copy()->addDays(30)->equalTo($marker['cash_ban_until']));
        $this->assertTrue($noShowAt->copy()->addDays(30)->equalTo($marker['expires_at']), 'not 12 months: the ban is all it holds');
    }

    public function test_a_ban_that_already_ended_leaves_no_marker_and_a_phone_nobody_proved_is_not_in_one(): void
    {
        config(['orders.cash_pickup_ban' => ['window_days' => 30, 'threshold' => 1]]);
        $customer = $this->smsCustomer();
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $customer->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'cancel_reason' => CancelReason::NO_SHOW->value, 'created_at' => now()->subDays(20)]);
        // 20 days old at the request, 34 at the execution: over
        $this->erase($customer);
        $this->assertSame(0, DB::table('erased_account_markers')->count());

        // A Telegram account with a debt and a phone it only typed: the number proves nothing and is not in the
        // marker; the Telegram account is what the marker is found by
        $this->travelBack();
        $typed = $this->telegramCustomer(['phone' => '+998935550011']);
        DB::table('users')->where('id', $typed->id)->update(['balance' => -5000]);
        $this->erase($typed->refresh());
        $marker = (array) DB::table('erased_account_markers')->sole();
        $this->assertNull($marker['phone_hmac']);
        $this->assertSame(64, strlen((string) $marker['telegram_hmac']));
        $stranger = $this->smsCustomer(0, ['phone' => '+998935550011']);
        app(ErasedAccountMarkers::class)->applyTo($stranger, '+998935550011');
        $this->assertSame('0.00', (string) $this->row($stranger)['balance'], 'whoever proves the typed number inherits nothing');
        $this->assertSame('-5000.00', (string) $this->row($typed)['balance']);
    }

    public function test_an_execution_that_fails_half_way_changes_nothing_and_the_next_run_finishes_it(): void
    {
        $debtor = $this->smsCustomer(-5000, ['name' => 'Bobur Qarzdor']);
        Address::create(['user_id' => $debtor->id, 'title' => 'Uy', 'address' => 'Yunusobod 4']);
        $fine = $this->smsCustomer(0, ['name' => 'Dilnoza']);
        $request = $this->askDeletion($debtor);
        $other = $this->askDeletion($fine);

        // The marker cannot be written without its key: the debtor's erasure stops there, after its first steps
        config(['account_deletion.marker_key' => null]);
        $this->travelTo($request->execute_after->copy()->addHour());
        $job = $this->runDailyJob();

        $this->assertSame(1, $job->result['failed']);
        $this->assertSame(1, $job->result['erased'], 'one account that fails does not stop the others');
        $this->assertSame('done', $other->refresh()->state);
        $this->assertSame('pending', $request->refresh()->state);
        $this->assertSame('Bobur Qarzdor', $this->row($debtor)['name']);
        $this->assertSame($debtor->phone, $this->row($debtor)['phone']);
        $this->assertSame(1, DB::table('addresses')->where('user_id', $debtor->id)->count(), 'all or nothing');
        $this->assertSame(0, DB::table('erased_account_markers')->count());
        // Still pending: the customer can still take the deletion back
        $this->bearerJson('GET', '/api/v1/me/deletion', $this->tokenOf($debtor))->assertJsonPath('data.state', 'pending');

        config(['account_deletion.marker_key' => str_repeat('marker-key-of-a-test-', 2)]);
        $job = $this->runDailyJob();
        $this->assertSame(['erased' => 1, 'failed' => 0], array_intersect_key($job->result, ['erased' => 0, 'failed' => 0]));
        $this->assertSame('done', $request->refresh()->state);
        $this->assertNull($this->row($debtor)['phone']);
        $this->assertSame(1, DB::table('erased_account_markers')->count());
        $this->assertSame(0, DB::table('addresses')->where('user_id', $debtor->id)->count());
    }

    public function test_an_order_or_a_refund_still_open_on_the_day_postpones_the_erasure(): void
    {
        $customer = $this->smsCustomer();
        $delivered = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $customer->id]);
        $request = $this->askDeletion($customer);

        // An order that reached the account during the wait (placed at the same moment as the request, or by support)
        $order = $this->makeOrder(OrderStatus::ACCEPTED, ['user_id' => $customer->id]);
        $this->travelTo($request->execute_after->copy()->addHour());
        $job = $this->runDailyJob();
        $this->assertSame(1, $job->result['postponed']);
        $this->assertSame('pending', $request->refresh()->state);
        $this->assertSame($customer->phone, $this->row($customer)['phone']);

        // The order is finished, but the customer's refund request for another order is still waiting for the store
        $order->update(['status' => OrderStatus::DELIVERED]);
        $refund = OrderRefundRequest::create(['order_id' => $delivered->id, 'store_id' => $this->store->id, 'amount' => 10000, 'status' => OrderRefundRequest::PENDING, 'reason' => 'Sovuq keldi', 'requested_by' => $customer->id]);
        $this->travel(1)->days();
        $this->assertSame(1, $this->runDailyJob()->result['postponed']);
        $this->assertSame('pending', $request->refresh()->state);

        // Nothing holds it any more: a new day two days ahead (told to the person), and then it goes through
        $refund->forceFill(['status' => OrderRefundRequest::REJECTED])->save();
        $this->travel(1)->days();
        $this->assertSame(1, $this->runDailyJob()->result['scheduled']);
        $this->assertSame('pending', $request->refresh()->state);
        $this->travel(2)->days();
        $this->travel(1)->hours();
        $this->assertSame(1, $this->runDailyJob()->result['erased']);
        $this->assertSame('done', $request->refresh()->state);
    }

    public function test_the_erasure_is_not_postponed_for_ever(): void
    {
        $customer = $this->smsCustomer();
        $request = $this->askDeletion($customer);
        $stuck = $this->makeOrder(OrderStatus::ACCEPTED, ['user_id' => $customer->id]);

        $limit = $request->execute_after->copy()->addDays((int) config('account_deletion.postpone_days'));
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->assertSame(1, $this->runDailyJob()->result['postponed']);
        $this->travelTo($limit->copy()->subDays(5));
        $this->assertSame(1, $this->runDailyJob()->result['postponed']);

        // Two days before the limit the day is fixed (the limit) and announced; on it the account goes, order or not
        $this->travelTo($limit->copy()->subDays(2));
        $this->assertSame(1, $this->runDailyJob()->result['scheduled']);
        $this->assertTrue($request->refresh()->execute_after->equalTo($limit));
        $this->travelTo($limit->copy()->addHour());
        $this->assertSame(1, $this->runDailyJob()->result['erased']);
        $this->assertNull($this->row($customer)['phone']);
        $this->assertSame($customer->id, (int) DB::table('orders')->where('id', $stuck->id)->value('user_id'));
    }

    public function test_a_customer_who_became_staff_during_the_wait_is_not_erased(): void
    {
        $customer = $this->smsCustomer();
        $request = $this->askDeletion($customer);
        DB::table('users')->where('id', $customer->id)->update(['role' => UserRole::WAITER->value, 'store_id' => $this->store->id]);

        $this->travelTo($request->execute_after->copy()->addHour());
        $job = $this->runDailyJob();

        $this->assertSame(1, $job->result['canceled']);
        $this->assertSame('canceled', $request->refresh()->state);
        $this->assertSame($customer->phone, $this->row($customer)['phone']);
        $this->assertNull($this->row($customer)['deletion_requested_at']);
    }

    public function test_taking_the_deletion_back_and_the_job_cannot_both_win(): void
    {
        $customer = $this->smsCustomer(4000);
        $request = $this->askDeletion($customer, ['forfeit_keshbek' => true]);
        $this->travelTo($request->execute_after->copy()->addHour());

        // The job read the request as due, then the customer took it back before the job reached the account:
        // the eraser reads the request again under the account's lock and leaves it alone
        $stale = AccountDeletionRequest::query()->findOrFail($request->id);
        $this->bearerJson('POST', '/api/v1/me/deletion/cancel', $this->tokenOf($customer))->assertOk();
        $this->assertSame(AccountEraser::SKIPPED, app(AccountEraser::class)->erase($stale));

        $this->assertSame('4000.00', (string) $this->row($customer)['balance']);
        $this->assertSame($customer->phone, $this->row($customer)['phone']);

        // And the other way round: once erased, there is nothing to take back
        $second = $this->askDeletion($customer->refresh(), ['forfeit_keshbek' => true]);
        $token = $this->tokenOf($customer);
        $this->travelTo($second->execute_after->copy()->addHour());
        $this->assertSame(AccountEraser::ERASED, app(AccountEraser::class)->erase($second));
        $this->bearerJson('POST', '/api/v1/me/deletion/cancel', $token)->assertStatus(401);
        $this->assertSame(AccountEraser::SKIPPED, app(AccountEraser::class)->erase($second->refresh()));
        $this->assertSame(1, KeshbekTransfer::query()->count());
    }

    public function test_the_person_s_staff_row_at_a_store_is_not_touched_by_erasing_their_customer_row(): void
    {
        $waiter = $this->makeStaff(UserRole::WAITER, $this->branch, null, ['telegram_id' => '990000002', 'name' => 'Ofitsiant Vali', 'phone' => '+998901112244']);
        $own = $this->telegramCustomer(['telegram_id' => '990000002', 'name' => 'Vali']);

        $request = $this->askDeletion($own);
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->runDailyJob();

        $this->assertNull($this->row($own)['telegram_id']);
        $staff = $this->row($waiter);
        $this->assertSame(['Ofitsiant Vali', '990000002', '+998901112244', UserRole::WAITER->value], [$staff['name'], $staff['telegram_id'], $staff['phone'], $staff['role']]);
        $this->assertNull($staff['erased_at']);
    }

    public function test_a_second_deletion_of_the_returned_account_keeps_what_the_first_marker_carried(): void
    {
        config(['orders.cash_pickup_ban' => ['window_days' => 0, 'threshold' => 1]]);
        $first = $this->smsCustomer(-5000);
        $phone = (string) $first->phone;
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $first->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'cancel_reason' => CancelReason::NO_SHOW->value]);
        $this->erase($first);

        $markers = app(ErasedAccountMarkers::class);
        $second = $this->smsCustomer(0, ['phone' => $phone]);
        $markers->applyTo($second, $phone);
        $this->assertTrue($markers->cashBanApplies($second->id));

        // Deleting again does not wash the debt or the ban out: one marker for the number, with both
        $this->erase($second->refresh());
        $marker = (array) DB::table('erased_account_markers')->sole();
        $this->assertSame(['5000.00', $second->id, null], [(string) $marker['debt'], (int) $marker['debt_user_id'], $marker['applied_user_id']]);
        $this->assertNotNull($marker['cash_ban_until']);

        $third = $this->smsCustomer(0, ['phone' => $phone]);
        $markers->applyTo($third, $phone);
        $this->assertSame('-5000.00', (string) $this->row($third)['balance']);
        $this->assertTrue($markers->cashBanApplies($third->id));
        $this->assertSame('-5000.00', (string) DB::table('users')->sum('balance'), 'one debt, on one row');
    }

    public function test_a_caller_bound_to_one_store_still_erases_the_customer_at_every_store(): void
    {
        $customer = $this->smsCustomer();
        $otherStore = $this->makeStore('Uchinchi do\'kon');
        $here = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $customer->id, 'notes' => 'shu do\'kon']);
        $there = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $customer->id, 'store_id' => $otherStore->id, 'branch_id' => $this->makeBranch($otherStore, 'B')->id, 'notes' => 'boshqa do\'kon']);
        $request = $this->askDeletion($customer);
        $this->travelTo($request->execute_after->copy()->addHour());

        // The job runs outside any tenant; were it ever called by a request bound to one store (with row-level
        // security on: as the tenant role, which sees that store only), the customer must still go everywhere
        $outcome = app(\App\Support\Tenancy\TenantContext::class)->runAs($this->store->id, fn () => app(AccountEraser::class)->erase($request));

        $this->assertSame(AccountEraser::ERASED, $outcome);
        foreach ([$here, $there] as $order) {
            $this->assertNull(DB::table('orders')->where('id', $order->id)->value('notes'));
            $this->assertNull(DB::table('orders')->where('id', $order->id)->value('shipping_address'));
        }
    }

    public function test_a_till_order_a_former_employee_opened_is_the_store_s_and_is_left_as_it_is(): void
    {
        // Retired from a store (User::retireFromStore): a customer row now, with the hall orders it opened as a waiter
        $former = $this->smsCustomer();
        $hall = $this->makeOrder(OrderStatus::PREPARING, ['user_id' => $former->id, 'channel' => \App\Enums\OrderChannel::POS_HALL->value, 'notes' => 'oshxonaga: tuzsiz', 'shipping_address' => null]);
        $own = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $former->id, 'notes' => 'o\'zining buyurtmasi']);

        // The open hall order is the store's business: it does not stop the person's request
        $request = $this->askDeletion($former);
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->assertSame(1, $this->runDailyJob()->result['erased']);

        $this->assertSame('oshxonaga: tuzsiz', DB::table('orders')->where('id', $hall->id)->value('notes'));
        $this->assertNull(DB::table('orders')->where('id', $own->id)->value('notes'));
    }

    public function test_the_name_a_store_kept_of_a_former_employee_goes_unless_they_were_paid_there(): void
    {
        $departed = function (): User {
            $user = $this->smsCustomer(0);
            \App\Models\StaffDeparture::create(['store_id' => $this->store->id, 'user_id' => $user->id, 'role' => \App\Enums\UserRole::WAITER, 'name' => 'Aziz Karimov', 'left_at' => now()]);

            return $user;
        };
        $idle = $departed();
        $this->erase($idle);
        $this->assertDatabaseMissing('staff_departures', ['user_id' => $idle->id]);

        $paid = $departed();
        $name = $paid->name;
        $statement = \App\Models\StaffPayStatement::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id,
            'period' => 'half_month', 'period_from' => '2026-11-01', 'period_to' => '2026-11-15', 'status' => 'closed', 'created_by' => null]);
        $line = new \App\Models\StaffPayStatementLine();
        $line->forceFill(['statement_id' => $statement->id, 'user_id' => $paid->id, 'user_name' => 'Aziz Karimov', 'role' => 'waiter', 'gross' => '50000', 'payable' => '50000', 'metrics' => [], 'components' => []])->save();
        $this->erase($paid);
        $this->assertDatabaseHas('staff_departures', ['user_id' => $paid->id, 'name' => 'Aziz Karimov']);
        $this->assertSame($name, $paid->fresh()->name);
    }

    public function test_a_device_that_a_journal_names_stays_as_an_empty_row(): void
    {
        $customer = $this->smsCustomer();
        $device = Device::create(['user_id' => $customer->id, 'type' => 'customer_mobile', 'name' => 'Sardor Galaxy', 'platform' => 'android', 'app_version' => '1.0.3', 'push_token' => 'push-token-9']);
        $uuid = (string) $device->uuid;
        // The security journal named the device (audit_logs.device_id is NO ACTION, and the journal is append-only)
        DB::table('audit_logs')->insert(['user_id' => $customer->id, 'device_id' => $device->id, 'action' => 'order.cancelled', 'created_at' => now()]);

        $request = $this->askDeletion($customer);
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->assertSame(1, $this->runDailyJob()->result['erased']);

        $kept = (array) DB::table('devices')->where('id', $device->id)->first();
        $this->assertSame([null, 'erased', null, null, null], [$kept['user_id'], $kept['name'], $kept['push_token'], $kept['platform'], $kept['app_version']]);
        $this->assertNotSame($uuid, $kept['uuid'], 'the install id of the phone is replaced');
        $this->assertNotNull($kept['revoked_at']);
        $this->assertSame([], $this->tablesHolding('Sardor'));
        $this->assertSame([], $this->tablesHolding($uuid));
    }

    public function test_a_token_minted_while_the_account_was_being_erased_opens_nothing_and_is_swept(): void
    {
        \Illuminate\Support\Facades\Route::middleware(['api', 'auth:sanctum', \App\Domain\Account\Deletion\Http\RefuseWhilePendingDeletion::class])
            ->post('api/test-deletion/write-after', fn () => response()->json(['success' => true]));
        $customer = $this->smsCustomer();
        $this->erase($customer);

        // A sign-in that had read the row before the erasure committed and wrote its token after it
        $late = $customer->createToken('mobile-api')->plainTextToken;
        // C0-I1: the token guard itself (AccessServiceProvider) refuses the token of an erased row, on every route
        $this->bearerJson('POST', '/api/test-deletion/write-after', $late)->assertStatus(401);
        $this->bearerJson('GET', '/api/v1/user', $late)->assertStatus(401);
        // And the write refusal stays the second line behind it (a caller resolved by anything but that guard)
        $request = \Illuminate\Http\Request::create('/api/test-deletion/write-after', 'POST');
        $request->setUserResolver(fn () => \App\Models\User::query()->findOrFail($customer->id));
        try {
            (new \App\Domain\Account\Deletion\Http\RefuseWhilePendingDeletion)->handle($request, fn () => $this->fail('an erased account wrote'));
            $this->fail('an erased account was let through');
        } catch (\App\Domain\Account\Deletion\AccountDeletionException $refused) {
            $this->assertSame([401, 'account_erased'], [$refused->status, $refused->reason]);
        }

        $this->travel(1)->days();
        $this->assertSame(1, $this->runDailyJob()->result['tokens_swept']);
        $this->bearerJson('GET', '/api/v1/me/deletion', $late)->assertStatus(401);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $customer->id)->count());
    }

    /**
     * The keshbek liability report (Moliya → Keshbek) reads every balance movement back from its record. A forfeit
     * takes keshbek off a balance with a record of its own (keshbek_transfers, reason `forfeit`) that the report does
     * not count yet (its file is outside this wave's area; the integrator's line is in the C0-S3 report): until it
     * does, its `difference` is exactly minus the forfeit records, and nothing else — the carried debt moves the same
     * amount between two rows and changes nothing.
     */
    public function test_the_keshbek_reconciliation_moves_by_exactly_the_forfeit_records_and_not_by_a_carried_debt(): void
    {
        $period = now()->format('Y-m');
        $report = fn () => app(\App\Services\Finance\Reports\KeshbekLiabilityReport::class)->build($period)['reconciliation'];
        $holder = $this->smsCustomer(9000);
        $debtor = $this->smsCustomer(-5000);
        $phone = (string) $debtor->phone;
        $before = $report();

        $this->askDeletion($holder, ['forfeit_keshbek' => true]);
        $request = $this->askDeletion($debtor);
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->assertSame(2, $this->runDailyJob()->result['erased']);
        app(ErasedAccountMarkers::class)->applyTo($this->smsCustomer(0, ['phone' => $phone]), $phone);

        $after = $report();
        $forfeited = AccountEraser::forfeitedTotal();
        $this->assertSame('9000.00', $forfeited->toString());
        $this->assertSame($before['live']->minus($forfeited)->toString(), $after['live']->toString(), 'the liability fell by the forfeit; the debt only moved');
        // Counted as a movement (after the integrator's line) the difference is unchanged; uncounted, it is -forfeit
        $this->assertContains($after['difference']->toString(), [$before['difference']->toString(), $before['difference']->minus($forfeited)->toString()]);
    }

    /**
     * Review of the plan: a Mini App customer who deletes the account and comes back with the same Telegram account,
     * never proving a phone, must not get rid of the debt and the cash ban.
     */
    public function test_a_telegram_account_that_comes_back_without_a_phone_gets_its_debt_and_cash_ban_back(): void
    {
        config(['orders.cash_pickup_ban' => ['window_days' => 30, 'threshold' => 1]]);
        $debtor = $this->telegramCustomer();
        $telegramId = (string) $debtor->telegram_id;
        DB::table('users')->where('id', $debtor->id)->update(['balance' => -7000]);
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $debtor->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'cancel_reason' => CancelReason::NO_SHOW->value, 'created_at' => now()->subDays(2)]);

        $this->erase($debtor->refresh());

        $marker = (array) DB::table('erased_account_markers')->sole();
        $this->assertNull($marker['phone_hmac']);
        $this->assertSame(64, strlen((string) $marker['telegram_hmac']));
        $this->assertSame(['7000.00', $debtor->id], [(string) $marker['debt'], (int) $marker['debt_user_id']]);
        // Keyed, and nowhere in plain: neither in the marker nor anywhere else in the database
        $this->assertStringNotContainsString($telegramId, json_encode($marker));
        $this->assertNotSame(hash('sha256', $telegramId), $marker['telegram_hmac']);
        $this->assertSame([], $this->tablesHolding($telegramId));

        $markers = app(ErasedAccountMarkers::class);
        // Another Telegram account: nothing
        $other = $this->telegramCustomer();
        $markers->applyTo($other, null, $other->telegram_id);
        $this->assertSame('0.00', (string) $this->row($other)['balance']);
        $this->assertFalse($markers->cashBanApplies($other->id));

        // The same Telegram account signs in again: a new, empty account, with the debt and the ban
        $again = $this->telegramCustomer(['telegram_id' => $telegramId]);
        $markers->applyTo($again, null, $telegramId);
        $this->assertSame('-7000.00', (string) $this->row($again)['balance']);
        $this->assertSame('0.00', (string) $this->row($debtor)['balance']);
        $this->assertTrue($markers->cashBanApplies($again->id));

        // Called again at every sign-in, as an integer too, and with a phone proved later: nothing doubles
        $markers->applyTo($again, null, (int) $telegramId);
        DB::table('users')->where('id', $again->id)->update(['phone' => '+998935550077', 'phone_verified_at' => now(), 'phone_verified_via' => 'telegram']);
        $markers->applyTo($again->refresh(), '+998935550077', $telegramId);
        $this->assertSame('-7000.00', (string) $this->row($again)['balance']);
        $this->assertSame(1, KeshbekTransfer::query()->where('reason', ErasedAccountMarkers::REASON_DEBT_CARRIED)->count());
        $this->assertSame(1, DB::table('erased_account_markers')->count());
    }

    public function test_a_marker_is_found_by_the_phone_or_by_the_telegram_account_whichever_comes_back_first(): void
    {
        config(['orders.cash_pickup_ban' => ['window_days' => 30, 'threshold' => 1]]);
        $markers = app(ErasedAccountMarkers::class);
        $leave = function (string $phone, string $telegramId): User {
            $debtor = $this->smsCustomer(-3000, ['phone' => $phone, 'telegram_id' => $telegramId]);
            $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $debtor->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'cancel_reason' => CancelReason::NO_SHOW->value, 'created_at' => now()->subDay()]);
            $this->erase($debtor);
            $this->travelBack();

            return $debtor;
        };

        // Both keys on one marker
        $leave('+998935550101', '770000101');
        $marker = (array) DB::table('erased_account_markers')->sole();
        $this->assertSame([64, 64], [strlen((string) $marker['phone_hmac']), strlen((string) $marker['telegram_hmac'])]);
        $this->assertNotSame($marker['phone_hmac'], $marker['telegram_hmac']);

        // Back by Telegram alone: everything returns; the phone proved afterwards by ANOTHER account finds no debt
        // left, and is under the ban and the promo memory too (review M3: the key is split off for it)
        $byTelegram = $this->telegramCustomer(['telegram_id' => '770000101']);
        $markers->applyTo($byTelegram, null, '770000101');
        $this->assertSame('-3000.00', (string) $this->row($byTelegram)['balance']);
        $this->assertTrue($markers->cashBanApplies($byTelegram->id));
        $byPhone = $this->smsCustomer(0, ['phone' => '+998935550101']);
        $markers->applyTo($byPhone, '+998935550101');
        $this->assertSame('0.00', (string) $this->row($byPhone)['balance'], 'a debt is carried once');
        $this->assertTrue($markers->cashBanApplies($byTelegram->id), 'the ban stays with the account it returned to');
        $this->assertTrue($markers->cashBanApplies($byPhone->id), 'and holds on the second account of the same keys');

        // Back by the phone alone (a new Telegram account or none): the same
        $leave('+998935550202', '770000202');
        $phoneOnly = $this->smsCustomer(0, ['phone' => '+998935550202']);
        $markers->applyTo($phoneOnly, '+998935550202', null);
        $this->assertSame('-3000.00', (string) $this->row($phoneOnly)['balance']);
        $this->assertTrue($markers->cashBanApplies($phoneOnly->id));

        // Nothing to look by: nothing happens, whatever the key
        $markers->applyTo($this->smsCustomer(), null, null);
        $markers->applyTo($this->smsCustomer(), '', '');
        $this->assertSame(2, KeshbekTransfer::query()->where('reason', ErasedAccountMarkers::REASON_DEBT_CARRIED)->count());
    }

    public function test_each_key_names_one_marker_and_a_later_erasure_of_the_same_key_takes_the_earlier_marker_in(): void
    {
        // One marker per phone hash and per Telegram hash: the database refuses a second
        $unique = collect(DB::select("SELECT indexdef FROM pg_indexes WHERE tablename = 'erased_account_markers' AND indexdef LIKE 'CREATE UNIQUE%'"))->pluck('indexdef')->implode("\n");
        $this->assertStringContainsString('(phone_hmac)', $unique);
        $this->assertStringContainsString('(telegram_hmac)', $unique);

        // The first account leaves a debt under its Telegram hash
        $first = $this->telegramCustomer();
        $telegramId = (string) $first->telegram_id;
        DB::table('users')->where('id', $first->id)->update(['balance' => -7000]);
        $this->erase($first->refresh());
        $this->travelBack();

        // The same Telegram account returns, and nobody looked the marker up (the key was not set that day); it runs
        // up a debt of its own and deletes the account again
        $second = $this->telegramCustomer(['telegram_id' => $telegramId]);
        DB::table('users')->where('id', $second->id)->update(['balance' => -2000]);
        $this->erase($second->refresh());
        $this->travelBack();

        // One marker for the key, with both debts on the row erased last
        $marker = (array) DB::table('erased_account_markers')->sole();
        $this->assertSame(['9000.00', $second->id], [(string) $marker['debt'], (int) $marker['debt_user_id']]);
        $this->assertSame(['0.00', '-9000.00'], [(string) $this->row($first)['balance'], (string) $this->row($second)['balance']]);

        $third = $this->telegramCustomer(['telegram_id' => $telegramId]);
        app(ErasedAccountMarkers::class)->applyTo($third, null, $telegramId);
        $this->assertSame('-9000.00', (string) $this->row($third)['balance']);
    }

    public function test_a_key_whose_marker_is_bound_to_another_live_account_moves_to_the_newer_marker(): void
    {
        config(['orders.cash_pickup_ban' => ['window_days' => 30, 'threshold' => 1]]);
        $markers = app(ErasedAccountMarkers::class);
        $noShow = fn (User $user) => $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $user->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'cancel_reason' => CancelReason::NO_SHOW->value, 'created_at' => now()->subDay()]);

        // A marker with both keys returns to the account that came back by Telegram
        $debtor = $this->smsCustomer(-3000, ['phone' => '+998935550303', 'telegram_id' => '770000303']);
        $noShow($debtor);
        $this->erase($debtor);
        $this->travelBack();
        $byTelegram = $this->telegramCustomer(['telegram_id' => '770000303']);
        $markers->applyTo($byTelegram, null, '770000303');

        // Somebody else proves the phone (a number that changed hands), is banned too, and deletes the account
        $byPhone = $this->smsCustomer(-1000, ['phone' => '+998935550303']);
        $markers->applyTo($byPhone, '+998935550303');
        $noShow($byPhone);
        $this->erase($byPhone);
        $this->travelBack();

        // Two markers: the older keeps its Telegram key and its account; the phone key names the newer one only
        $rows = DB::table('erased_account_markers')->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame([null, $byTelegram->id], [$rows[0]->phone_hmac, (int) $rows[0]->applied_user_id]);
        $this->assertNotNull($rows[0]->telegram_hmac);
        $this->assertSame([$markers->hmac('+998935550303'), null, '1000.00'], [$rows[1]->phone_hmac, $rows[1]->telegram_hmac, (string) $rows[1]->debt]);
        $this->assertTrue($markers->cashBanApplies($byTelegram->id));

        $next = $this->smsCustomer(0, ['phone' => '+998935550303']);
        $markers->applyTo($next, '+998935550303');
        $this->assertSame('-1000.00', (string) $this->row($next)['balance'], 'the newer debt only: the older one was carried long ago');
    }
}
