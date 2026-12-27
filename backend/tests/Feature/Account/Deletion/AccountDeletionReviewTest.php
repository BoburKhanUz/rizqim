<?php

namespace Tests\Feature\Account\Deletion;

use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Domain\Account\Deletion\AccountEraser;
use App\Domain\Account\Deletion\ErasedAccountMarkers;
use App\Domain\Account\Deletion\ErasePendingAccounts;
use App\Enums\CancelReason;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\SendTelegramRequest;
use App\Models\AuditLog;
use App\Models\Complaint;
use App\Models\KeshbekTransfer;
use App\Models\PromoCode;
use App\Models\StoreRating;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 9, C0-S3, after the independent review (REVIEW_C0S3: M1-M7 and the minor findings), with the owner's
 * decisions: money still owed to the customer and an open complaint hold the erasure back; a blocked account is not
 * erased; a marker follows every key that comes back; a former employee keeps the name the store's money records
 * need; the person is told in Telegram; the daily job cannot stall; support can clear a marker.
 */
class AccountDeletionReviewTest extends TestCase
{
    use DeletionFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->setUpDeletion();
    }

    /** @return array<string, mixed> */
    private function row(User $user): array
    {
        return (array) DB::table('users')->where('id', $user->id)->first();
    }

    private function due(AccountDeletionRequest $request): void
    {
        $this->travelTo($request->execute_after->copy()->addHour());
    }

    private function refuse(User $user): void
    {
        $this->bearerJson('POST', '/api/v1/me/deletion', $this->tokenOf($user), ['code' => $this->liveCode($user)])
            ->assertStatus(409)->assertJsonPath('data.reason', 'active_orders');
    }

    // ---- M1: money still owed to the customer ----

    public function test_a_cancelled_order_that_is_still_paid_or_waits_for_a_refund_review_refuses_the_request(): void
    {
        $paid = $this->smsCustomer();
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $paid->id, 'payment_method' => 'click', 'payment_status' => PaymentStatus::PAID->value]);
        $this->refuse($paid);

        $rejected = $this->smsCustomer();
        $this->makeOrder(OrderStatus::REJECTED, ['user_id' => $rejected->id, 'payment_method' => 'payme', 'payment_status' => PaymentStatus::PAID->value]);
        $this->refuse($rejected);

        $review = $this->smsCustomer();
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $review->id, 'payment_method' => 'click', 'payment_status' => PaymentStatus::REFUNDED->value, 'store_refund_review_at' => now()]);
        $this->refuse($review);

        // A cancelled order whose money went back, and a delivered paid one, are finished
        $done = $this->smsCustomer();
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $done->id, 'payment_method' => 'click', 'payment_status' => PaymentStatus::REFUNDED->value]);
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $done->id, 'payment_method' => 'click', 'payment_status' => PaymentStatus::PAID->value]);
        $this->askDeletion($done);
    }

    public function test_money_that_became_owed_during_the_wait_postpones_the_erasure_until_it_is_returned(): void
    {
        $customer = $this->smsCustomer();
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $customer->id, 'payment_method' => 'click', 'payment_status' => PaymentStatus::PAID->value]);
        $request = $this->askDeletion($customer);
        // Support cancels the delivered order during the wait: the provider refund waits for a person
        DB::table('orders')->where('id', $order->id)->update(['status' => OrderStatus::CANCELED->value]);

        $this->due($request);
        $this->assertSame(1, $this->runDailyJob()->result['postponed']);
        $this->assertNotNull($this->row($customer)['phone'], 'support can still reach the person');

        DB::table('orders')->where('id', $order->id)->update(['payment_status' => PaymentStatus::REFUNDED->value, 'store_refund_review_at' => now()]);
        $this->assertSame(1, $this->runDailyJob()->result['postponed'], 'the refund still waits for a manager');

        // Returned: the erasure that was held gets a new day two days ahead (second review), then goes through
        DB::table('orders')->where('id', $order->id)->update(['store_refund_review_at' => null]);
        $this->assertSame([0, 1], array_values(array_intersect_key($this->runDailyJob()->result, ['erased' => 0, 'scheduled' => 0])));
        $this->travel(2)->days();
        $this->travel(1)->hours();
        $this->assertSame(1, $this->runDailyJob()->result['erased']);
    }

    public function test_an_open_complaint_postpones_the_erasure_but_does_not_refuse_the_request(): void
    {
        $customer = $this->smsCustomer();
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $customer->id]);
        $complaint = Complaint::create(['order_id' => $order->id, 'user_id' => $customer->id, 'type' => 'OTHER', 'description' => 'Sovuq keldi']);

        $request = $this->askDeletion($customer);
        $this->due($request);
        $this->assertSame(1, $this->runDailyJob()->result['postponed']);

        $this->travel(10)->days();
        $this->assertSame(1, $this->runDailyJob()->result['postponed']);

        // Closed: the held erasure gets its new day, two days ahead (the limit and the notice: AccountDeletionSecondReviewTest)
        $complaint->forceFill(['status' => 'closed'])->save();
        $this->assertSame(1, $this->runDailyJob()->result['scheduled']);
        $this->travel(2)->days();
        $this->travel(1)->hours();
        $this->assertSame(1, $this->runDailyJob()->result['erased']);
    }

    // ---- M2: a block is not washed out ----

    public function test_an_account_blocked_during_the_wait_is_not_erased_and_its_request_is_closed(): void
    {
        $customer = $this->smsCustomer(4000);
        $phone = (string) $customer->phone;
        $request = $this->askDeletion($customer, ['forfeit_keshbek' => true]);
        DB::table('users')->where('id', $customer->id)->update(['blocked_at' => now(), 'blocked_reason' => 'firibgarlik']);

        $this->due($request);
        $job = $this->runDailyJob();

        $this->assertSame([0, 1], [$job->result['erased'], $job->result['canceled']]);
        $row = $this->row($customer);
        $this->assertSame([$phone, 'firibgarlik', '4000.00', null, null], [$row['phone'], $row['blocked_reason'], (string) $row['balance'], $row['erased_at'], $row['deletion_requested_at']]);
        $this->assertSame(AccountDeletionRequest::CANCELED, $request->refresh()->state);
        $audit = AuditLog::query()->where('action', 'account.deletion_canceled')->latest('id')->firstOrFail();
        $this->assertSame(['by' => 'system', 'why' => 'blocked'], $audit->payload_json);

        // Unblocked later, the account is simply an account again: nothing is pending
        DB::table('users')->where('id', $customer->id)->update(['blocked_at' => null]);
        $this->travel(1)->days();
        $this->assertSame(0, $this->runDailyJob()->result['erased']);
        $this->assertSame($phone, $this->row($customer)['phone']);
    }

    // ---- M3: the marker follows every key that comes back ----

    public function test_the_second_account_of_the_same_person_gets_the_ban_and_the_promo_uses_too(): void
    {
        config(['orders.cash_pickup_ban' => ['window_days' => 30, 'threshold' => 1]]);
        $markers = app(ErasedAccountMarkers::class);
        $debtor = $this->smsCustomer(-5000, ['phone' => '+998935551001', 'telegram_id' => '771001']);
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $debtor->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'cancel_reason' => CancelReason::NO_SHOW->value, 'created_at' => now()->subDay()]);
        $promo = PromoCode::create(['code' => 'BIRMARTA2', 'type' => 'fixed', 'value' => 5000, 'is_active' => true, 'per_user_limit' => 1]);
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $debtor->id, 'promo_code_id' => $promo->id]);
        $request = $this->askDeletion($debtor);
        $this->due($request);
        $this->runDailyJob();
        $this->travelBack();
        $expires = DB::table('erased_account_markers')->value('expires_at');

        // The mobile app first, by the phone: the debt, the ban and the promo use
        $byPhone = $this->smsCustomer(0, ['phone' => '+998935551001']);
        $markers->applyTo($byPhone, '+998935551001');
        // Then the Mini App with the same Telegram account: another account, which must not be clean
        $byTelegram = $this->telegramCustomer(['telegram_id' => '771001']);
        $markers->applyTo($byTelegram, null, '771001');

        $this->assertSame(['-5000.00', '0.00'], [(string) $this->row($byPhone)['balance'], (string) $this->row($byTelegram)['balance']], 'the debt is carried once, to the first');
        foreach ([$byPhone, $byTelegram] as $account) {
            $this->assertTrue($markers->cashBanApplies($account->id));
            $this->assertSame(1, $markers->promoUses($account->id, $promo->id));
        }
        // Each key names one marker: the Telegram key was split off into a marker of its own, bound to the second
        $rows = DB::table('erased_account_markers')->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame([$markers->hmac('+998935551001'), null, $byPhone->id], [$rows[0]->phone_hmac, $rows[0]->telegram_hmac, (int) $rows[0]->applied_user_id]);
        $this->assertSame([null, $markers->telegramHmac('771001'), $byTelegram->id, '0.00', null], [$rows[1]->phone_hmac, $rows[1]->telegram_hmac, (int) $rows[1]->applied_user_id, (string) $rows[1]->debt, $rows[1]->debt_user_id]);
        $this->assertSame([$rows[0]->cash_ban_until, $rows[0]->promo_ids, $expires], [$rows[1]->cash_ban_until, $rows[1]->promo_ids, $rows[1]->expires_at]);

        // Again, at every sign-in of either: nothing more happens
        $markers->applyTo($byPhone, '+998935551001');
        $markers->applyTo($byTelegram, null, '771001');
        $this->assertSame(2, DB::table('erased_account_markers')->count());
        $this->assertSame(1, KeshbekTransfer::query()->where('reason', ErasedAccountMarkers::REASON_DEBT_CARRIED)->count());
    }

    public function test_a_marker_with_one_key_goes_to_the_account_that_holds_the_key_now(): void
    {
        config(['orders.cash_pickup_ban' => ['window_days' => 30, 'threshold' => 1]]);
        $markers = app(ErasedAccountMarkers::class);
        $banned = $this->telegramCustomer(['telegram_id' => '771002']);
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $banned->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'cancel_reason' => CancelReason::NO_SHOW->value, 'created_at' => now()->subDay()]);
        $request = $this->askDeletion($banned);
        $this->due($request);
        $this->runDailyJob();
        $this->travelBack();

        $first = $this->telegramCustomer(['telegram_id' => '771002']);
        $markers->applyTo($first, null, '771002');
        // The Telegram account moves to another users row (the accounts were joined): the key's holder is that row now
        DB::table('users')->where('id', $first->id)->update(['telegram_id' => null]);
        $second = $this->telegramCustomer(['telegram_id' => '771002']);
        $markers->applyTo($second, null, '771002');

        // The key names the second account's row now; the first keeps its ban on a row without a key (second review:
        // a key that moves strips nobody)
        $this->assertSame($second->id, (int) DB::table('erased_account_markers')->where('telegram_hmac', $markers->telegramHmac('771002'))->sole()->applied_user_id);
        $this->assertTrue($markers->cashBanApplies($second->id));
        $this->assertTrue($markers->cashBanApplies($first->id));
        $this->assertSame([null, null], array_values((array) DB::table('erased_account_markers')->where('applied_user_id', $first->id)->sole(['phone_hmac', 'telegram_hmac'])));
    }

    // ---- M4: a former employee ----

    public function test_a_former_employee_is_erased_except_the_name_the_store_s_money_records_show(): void
    {
        $former = $this->smsCustomer(0, ['name' => 'Kassir Sardor', 'telegram_id' => '771003', 'telegram_username' => 'sardor_k']);
        // Retired from the store (User::retireFromStore): a customer row with what they did at the till
        DB::table('cash_movements')->insert([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'store_id' => $this->store->id, 'branch_id' => $this->branch->id,
            'shift_id' => $this->openShiftId(), 'user_id' => $former->id, 'type' => 'pay_out', 'amount' => 50000, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertTrue(app(AccountEraser::class)->hasStaffHistory($former->id));

        $request = $this->askDeletion($former);
        $this->due($request);
        $this->assertSame(1, $this->runDailyJob()->result['erased']);

        $row = $this->row($former);
        $this->assertSame('Kassir Sardor', $row['name'], 'the shift and cash records still say who it was');
        $this->assertSame([null, null, null, null], [$row['phone'], $row['telegram_id'], $row['telegram_username'], $row['phone_verified_at']]);
        $this->assertNotNull($row['erased_at']);
        $this->assertTrue((bool) AuditLog::query()->where('action', 'account.erased')->latest('id')->firstOrFail()->payload_json['name_kept']);

        // A plain customer has no such records: the name goes
        $plain = $this->smsCustomer(0, ['name' => 'Oddiy Mijoz']);
        $this->assertFalse(app(AccountEraser::class)->hasStaffHistory($plain->id));
        $this->due($this->askDeletion($plain));
        $this->runDailyJob();
        $this->assertSame(StoreRating::DELETED_AUTHOR, $this->row($plain)['name']);
    }

    public function test_a_till_order_or_a_delivery_counts_as_staff_history(): void
    {
        $waiter = $this->smsCustomer();
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $waiter->id, 'channel' => OrderChannel::POS_HALL->value]);
        $courier = $this->smsCustomer();
        $this->makeOrder(OrderStatus::DELIVERED, ['courier_id' => $courier->id]);
        $customer = $this->smsCustomer();
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $customer->id]);

        $eraser = app(AccountEraser::class);
        $this->assertSame([true, true, false], [$eraser->hasStaffHistory($waiter->id), $eraser->hasStaffHistory($courier->id), $eraser->hasStaffHistory($customer->id)]);
    }

    private function openShiftId(): int
    {
        return (int) DB::table('pos_shifts')->insertGetId([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'store_id' => $this->store->id, 'branch_id' => $this->branch->id,
            'business_date' => now()->toDateString(), 'z_number' => 1, 'status' => 'open', 'opened_by' => $this->owner->id, 'opened_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ---- M5: the person is told ----

    public function test_a_telegram_account_is_told_at_the_request_and_two_days_before_the_day(): void
    {
        config(['services.telegram.bot_token' => '123456:deletion-test-token', 'services.telegram.webapp_url' => 'https://app.rizqim.example/']);
        Bus::fake([SendTelegramRequest::class]);
        $customer = $this->telegramCustomer();
        $chat = (string) $customer->telegram_id;

        $request = $this->askDeletion($customer);

        $day = $request->execute_after->copy()->timezone('Asia/Tashkent')->format('d.m.Y');
        Bus::assertDispatchedTimes(SendTelegramRequest::class, 1);
        Bus::assertDispatched(SendTelegramRequest::class, fn (SendTelegramRequest $job) => $job->method === 'sendMessage'
            && (string) $job->params['chat_id'] === $chat && str_contains($job->params['text'], $day) && str_contains($job->params['text'], 'Bekor qilish')
            && json_decode($job->params['reply_markup'], true)['inline_keyboard'][0][0]['web_app']['url'] === 'https://app.rizqim.example/');

        // The daily run three days before: nothing yet. Two days before: the reminder, once
        $this->travelTo($request->execute_after->copy()->subDays(3));
        $this->assertSame(0, $this->runDailyJob()->result['reminded']);
        $this->travelTo($request->execute_after->copy()->subDays(2)->addHour());
        $this->assertSame(1, $this->runDailyJob()->result['reminded']);
        $this->assertSame(0, $this->runDailyJob()->result['reminded']);
        Bus::assertDispatchedTimes(SendTelegramRequest::class, 2);
        Bus::assertDispatched(SendTelegramRequest::class, fn (SendTelegramRequest $job) => str_contains($job->params['text'], 'Eslatma') && str_contains($job->params['text'], $day));
        $this->assertNotNull($request->refresh()->reminded_at);

        // No name, no phone, no balance in either message
        Bus::assertNotDispatched(SendTelegramRequest::class, fn (SendTelegramRequest $job) => str_contains($job->params['text'], (string) $customer->name));
    }

    public function test_an_account_without_telegram_and_a_request_taken_back_get_no_message(): void
    {
        config(['services.telegram.bot_token' => '123456:deletion-test-token']);
        Bus::fake([SendTelegramRequest::class]);

        // No Telegram: the request was proved with an SMS code, and no SMS notice is sent
        $smsOnly = $this->smsCustomer();
        $request = $this->askDeletion($smsOnly);
        $this->travelTo($request->execute_after->copy()->subDay());
        $this->assertSame(0, $this->runDailyJob()->result['reminded']);
        $this->assertSame([], $this->sentSms);

        // Taken back: no reminder
        $this->travelBack();
        $telegram = $this->telegramCustomer();
        $taken = $this->askDeletion($telegram);
        $this->bearerJson('POST', '/api/v1/me/deletion/cancel', $this->tokenOf($telegram))->assertOk();
        $this->travelTo($taken->execute_after->copy()->subDay());
        $this->assertSame(0, $this->runDailyJob()->result['reminded']);
        Bus::assertDispatchedTimes(SendTelegramRequest::class, 1);
    }

    // ---- M7: the daily job cannot stall ----

    public function test_requests_that_fail_every_day_do_not_keep_the_others_from_being_erased(): void
    {
        config(['account_deletion.chunk' => 2]);
        $requests = [];
        foreach ([1, 2, 3] as $n) {
            $requests[] = $this->askDeletion($this->smsCustomer(-1000 * $n));
        }
        $this->travel(1)->hours();
        $clean = $this->smsCustomer();
        $last = $this->askDeletion($clean);
        // The key is gone: every debtor's erasure fails, every day
        config(['account_deletion.marker_key' => null]);

        $this->due($last);
        $job = $this->runDailyJob();

        $this->assertSame([1, 3], [$job->result['erased'], $job->result['failed']]);
        $this->assertNotNull($this->row($clean)['erased_at']);
        foreach ($requests as $request) {
            $this->assertSame(AccountDeletionRequest::PENDING, $request->refresh()->state);
        }
    }

    public function test_the_daily_job_is_unique_on_the_queue(): void
    {
        $job = new ErasePendingAccounts();
        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertGreaterThanOrEqual($job->timeout, $job->uniqueFor);
    }

    public function test_the_production_check_refuses_to_start_without_the_marker_key(): void
    {
        config(['app.env' => 'production', 'app.debug' => false, 'account_deletion.marker_key' => null]);
        $this->artisan('app:check-production')->expectsOutputToContain('ACCOUNT_DELETION_MARKER_KEY')->assertFailed();

        config(['account_deletion.marker_key' => 'short']);
        $this->artisan('app:check-production')->expectsOutputToContain('ACCOUNT_DELETION_MARKER_KEY')->assertFailed();

        config(['account_deletion.marker_key' => \Illuminate\Support\Str::random(40)]);
        $this->artisan('app:check-production')->doesntExpectOutputToContain('ACCOUNT_DELETION_MARKER_KEY');
    }

    // ---- minor 4, 5, 7 ----

    public function test_the_erased_row_keeps_who_referred_it_and_its_friends_lose_their_referrer(): void
    {
        $referrer = $this->smsCustomer();
        $customer = $this->smsCustomer();
        $friend = $this->smsCustomer();
        DB::table('users')->where('id', $customer->id)->update(['referred_by' => $referrer->id]);
        DB::table('users')->where('id', $friend->id)->update(['referred_by' => $customer->id]);

        $this->due($this->askDeletion($customer->refresh()));
        $this->assertSame(1, $this->runDailyJob()->result['erased']);

        // An id, not personal data: a refund of the erased customer's order still takes the referrer's bonus back
        $this->assertSame($referrer->id, (int) $this->row($customer)['referred_by']);
        $this->assertNull($this->row($friend)['referred_by']);
    }

    public function test_a_debt_nobody_came_back_for_is_written_off_with_a_record_when_its_marker_expires(): void
    {
        $debtor = $this->smsCustomer(-5000);
        $this->due($this->askDeletion($debtor));
        $this->runDailyJob();
        $expires = \Illuminate\Support\Carbon::parse(DB::table('erased_account_markers')->value('expires_at'));

        $this->travelTo($expires->copy()->addMinute());
        $job = $this->runDailyJob();

        $this->assertSame([1, 1], [$job->result['markers_purged'], $job->result['debts_written_off']]);
        $this->assertSame('0.00', (string) $this->row($debtor)['balance']);
        $record = KeshbekTransfer::query()->where('reason', ErasedAccountMarkers::REASON_DEBT_WRITTEN_OFF)->sole();
        $this->assertSame([$debtor->id, null, '-5000.00'], [$record->from_user_id, $record->to_user_id, (string) $record->amount]);
        // What left the ledger without a receiver, both ways: the number the keshbek report must count
        $this->assertSame('-5000.00', AccountEraser::leftTheLedgerTotal()->toString());
    }

    public function test_the_statements_of_the_eraser_have_their_indexes(): void
    {
        $indexes = collect(DB::select("SELECT tablename, indexdef FROM pg_indexes WHERE schemaname = current_schema() AND indexname LIKE '%account_deletion%'"))
            ->mapWithKeys(fn ($row) => [$row->tablename => $row->indexdef])->all();

        $this->assertStringContainsString('(user_id)', $indexes['addresses'] ?? '');
        $this->assertStringContainsString('(user_id)', $indexes['devices'] ?? '');
        $this->assertStringContainsString('(user_id)', $indexes['store_broadcast_recipients'] ?? '');
        $this->assertStringContainsString('(order_id)', $indexes['order_status_logs'] ?? '');
        $this->assertStringContainsString('(actor_type, actor_id)', $indexes['idempotency_keys'] ?? '');
    }

    // ---- support: clear a marker ----

    public function test_support_clears_a_marker_by_phone_or_by_telegram_id_with_an_audit_entry(): void
    {
        config(['orders.cash_pickup_ban' => ['window_days' => 30, 'threshold' => 1]]);
        $markers = app(ErasedAccountMarkers::class);
        $debtor = $this->smsCustomer(-5000, ['phone' => '+998935552001', 'telegram_id' => '772001']);
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $debtor->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'cancel_reason' => CancelReason::NO_SHOW->value, 'created_at' => now()->subDay()]);
        $this->due($this->askDeletion($debtor));
        $this->runDailyJob();
        $this->travelBack();

        // Nothing under another number; a reason is required
        $this->artisan('account-deletion:clear-marker', ['--phone' => '+998935559999', '--reason' => 'raqam yangi egasida', '--by' => 'operator'])->assertFailed();
        $this->artisan('account-deletion:clear-marker', ['--phone' => '+998935552001', '--by' => 'operator'])->assertFailed();
        $this->assertSame(1, DB::table('erased_account_markers')->count());

        // The number has a new holder (the operator reissued it): the phone key goes, the Telegram key stays
        $this->artisan('account-deletion:clear-marker', ['--phone' => '+998935552001', '--reason' => 'raqam yangi egasida', '--by' => 'operator'])->assertSuccessful();
        $marker = DB::table('erased_account_markers')->sole();
        $this->assertSame([null, $markers->telegramHmac('772001'), '5000.00'], [$marker->phone_hmac, $marker->telegram_hmac, (string) $marker->debt]);
        $stranger = $this->smsCustomer(0, ['phone' => '+998935552001']);
        $markers->applyTo($stranger, '+998935552001');
        $this->assertSame('0.00', (string) $this->row($stranger)['balance']);
        $this->assertFalse($markers->cashBanApplies($stranger->id));

        // The last key: the marker goes, and the debt it pointed at is written off with a record
        $this->artisan('account-deletion:clear-marker', ['--telegram' => '772001', '--reason' => 'egasi murojaat qildi', '--by' => 'operator'])->assertSuccessful();
        $this->assertSame(0, DB::table('erased_account_markers')->count());
        $this->assertSame('0.00', (string) $this->row($debtor)['balance']);
        $this->assertSame(1, KeshbekTransfer::query()->where('reason', ErasedAccountMarkers::REASON_DEBT_WRITTEN_OFF)->count());

        $entries = AuditLog::query()->where('action', 'account.marker_cleared')->orderBy('id')->get();
        $this->assertCount(2, $entries);
        $this->assertSame(['found_by' => 'phone', 'marker_deleted' => false, 'debt_written_off' => '0.00', 'reason' => 'raqam yangi egasida'], array_intersect_key($entries[0]->payload_json, array_flip(['found_by', 'marker_deleted', 'debt_written_off', 'reason'])));
        $this->assertSame(['found_by' => 'telegram', 'marker_deleted' => true, 'debt_written_off' => '5000.00'], array_intersect_key($entries[1]->payload_json, array_flip(['found_by', 'marker_deleted', 'debt_written_off'])));
        // Neither the number nor the id is written to the journal
        $this->assertStringNotContainsString('935552001', $entries->toJson());
        $this->assertStringNotContainsString('772001', $entries->toJson());
    }
}
