<?php

namespace Tests\Feature\Account\Deletion;

use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Domain\Account\Deletion\AccountEraser;
use App\Domain\Account\Deletion\DeletionNotices;
use App\Domain\Account\Deletion\ErasedAccountMarkers;
use App\Domain\Account\Deletion\HeldDeletionsSource;
use App\Domain\Account\Deletion\SendDeletionNotice;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\SendTelegramRequest;
use App\Models\AuditLog;
use App\Models\Complaint;
use App\Models\KeshbekTransfer;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\Admin\Attention\AttentionSource;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

/**
 * Phase 9, C0-S3, after the second review: money owed to the customer is never erased over (and is raised to
 * operations); a postponed erasure gets a fresh notice two days before its real day; a marker's ban and promo memory
 * are neither stripped nor double-counted when a key moves; support's clear-marker undoes what a stranger received;
 * a reminder is retried until it was handed over and checks the request again when it is sent.
 */
class AccountDeletionSecondReviewTest extends TestCase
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

    private function telegramOn(): void
    {
        config(['services.telegram.bot_token' => '123456:deletion-test-token']);
        Bus::fake([SendTelegramRequest::class]);
    }

    private function day(AccountDeletionRequest $request): string
    {
        return $request->refresh()->execute_after->copy()->timezone('Asia/Tashkent')->format('d.m.Y');
    }

    /** An erased account with a debt, a cash ban and one use of a once-per-customer promo code */
    private function eraseDebtor(string $phone, ?string $telegramId, int $debt = 5000): PromoCode
    {
        config(['orders.cash_pickup_ban' => ['window_days' => 30, 'threshold' => 1]]);
        $debtor = $this->smsCustomer(-$debt, ['phone' => $phone] + ($telegramId !== null ? ['telegram_id' => $telegramId] : []));
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $debtor->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'cancel_reason' => CancelReason::NO_SHOW->value, 'created_at' => now()->subDay()]);
        $promo = PromoCode::create(['code' => 'BIR' . substr($phone, -4), 'type' => 'fixed', 'value' => 5000, 'is_active' => true, 'per_user_limit' => 1]);
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $debtor->id, 'promo_code_id' => $promo->id]);
        $request = $this->askDeletion($debtor);
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->assertSame(1, $this->runDailyJob()->result['erased']);
        $this->travelBack();

        return $promo;
    }

    // ---- 3: owed money, and the fresh notice of a postponed erasure ----

    public function test_money_owed_to_the_customer_is_never_erased_over_and_is_raised_to_operations(): void
    {
        $this->telegramOn();
        $customer = $this->telegramCustomer();
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $customer->id, 'payment_method' => 'click', 'payment_status' => PaymentStatus::PAID->value]);
        $request = $this->askDeletion($customer);
        $due = $request->execute_after->copy();
        DB::table('orders')->where('id', $order->id)->update(['status' => OrderStatus::CANCELED->value]);
        $source = app(HeldDeletionsSource::class);

        // Past the 30 days of any other postponement: still not erased
        $this->travelTo($due->copy()->addDays(29));
        $this->assertSame(1, $this->runDailyJob()->result['postponed']);
        $this->assertSame(0, $source->collect(10)['count'], 'not yet a matter for operations');
        $this->travelTo($due->copy()->addDays(45));
        $this->assertSame([0, 1], [$this->runDailyJob()->result['erased'], $this->runDailyJob()->result['postponed']]);
        $this->assertNotNull($this->row($customer)['telegram_id']);

        // Operations see it among "Diqqat talab qiladi": the order that owes the money, no personal data
        $held = $source->collect(10);
        $this->assertSame(1, $held['count']);
        $item = $held['items'][0]->toArray();
        $this->assertSame(['account_deletion_held', '/orders/' . $order->uuid], [$item['kind'], $item['href']]);
        $this->assertStringContainsString('45 kun', (string) $item['subtitle']);
        $this->assertStringNotContainsString((string) $customer->name, json_encode($item));
        $this->assertContains(HeldDeletionsSource::class, array_map(fn (object $tagged) => $tagged::class, iterator_to_array(app()->tagged(AttentionSource::TAG))));

        // The money goes back: not erased at once on a date nobody was told, but in two days, with a fresh notice
        DB::table('orders')->where('id', $order->id)->update(['payment_status' => PaymentStatus::REFUNDED->value]);
        $now = now();
        $this->assertSame([0, 1], array_values(array_intersect_key($this->runDailyJob()->result, ['erased' => 0, 'scheduled' => 0])));
        $this->assertTrue($request->refresh()->execute_after->equalTo($now->copy()->addDays(2)));
        $day = $this->day($request);
        Bus::assertDispatched(SendTelegramRequest::class, fn (SendTelegramRequest $job) => str_contains($job->params['text'], $day) && str_contains($job->params['text'], 'Bekor qilish'));
        $this->assertSame(0, $source->collect(10)['count']);

        $this->travel(1)->days();
        $this->assertSame(0, $this->runDailyJob()->result['erased']);
        $this->travel(1)->days();
        $this->travel(1)->hours();
        $this->assertSame(1, $this->runDailyJob()->result['erased']);
        $this->assertNull($this->row($customer)['telegram_id']);
    }

    public function test_money_that_becomes_owed_again_after_the_fresh_notice_holds_the_erasure_again(): void
    {
        $customer = $this->smsCustomer();
        $order = $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $customer->id, 'payment_method' => 'click', 'payment_status' => PaymentStatus::REFUNDED->value]);
        $complaint = Complaint::create(['order_id' => $order->id, 'user_id' => $customer->id, 'type' => 'OTHER', 'description' => 'Pul kelmadi']);
        $request = $this->askDeletion($customer);
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->assertSame(1, $this->runDailyJob()->result['postponed']);
        $complaint->forceFill(['status' => 'closed'])->save();
        $this->assertSame(1, $this->runDailyJob()->result['scheduled']);

        // The refund turns out to have failed: the order is `paid` again and waits for support
        DB::table('orders')->where('id', $order->id)->update(['payment_status' => PaymentStatus::PAID->value]);
        $this->travel(3)->days();
        $this->assertSame([0, 1], [$this->runDailyJob()->result['erased'], $this->runDailyJob()->result['postponed']]);
        // And once it is returned, the day is announced anew
        DB::table('orders')->where('id', $order->id)->update(['payment_status' => PaymentStatus::REFUNDED->value]);
        $this->assertSame(1, $this->runDailyJob()->result['scheduled']);
        $this->travel(2)->days();
        $this->travel(1)->hours();
        $this->assertSame(1, $this->runDailyJob()->result['erased']);
    }

    public function test_an_open_complaint_holds_for_thirty_days_with_a_fresh_notice_and_the_audit_says_what_was_open(): void
    {
        $this->telegramOn();
        $customer = $this->telegramCustomer();
        $complaint = Complaint::create(['order_id' => $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $customer->id])->id, 'user_id' => $customer->id, 'type' => 'OTHER', 'description' => 'Javob yo\'q']);
        $request = $this->askDeletion($customer);
        $due = $request->execute_after->copy();
        $cap = $due->copy()->addDays((int) config('account_deletion.postpone_days'));

        $this->travelTo($due->copy()->addHour());
        $this->assertSame(1, $this->runDailyJob()->result['postponed']);
        $this->travelTo($cap->copy()->subDays(3));
        $this->assertSame([1, 0], [$this->runDailyJob()->result['postponed'], $this->runDailyJob()->result['scheduled']]);

        // Two days before the limit the real day is fixed and announced: the limit itself
        $this->travelTo($cap->copy()->subDays(2));
        $this->assertSame(1, $this->runDailyJob()->result['scheduled']);
        $this->assertTrue($request->refresh()->execute_after->equalTo($cap));
        $day = $this->day($request);
        Bus::assertDispatched(SendTelegramRequest::class, fn (SendTelegramRequest $job) => str_contains($job->params['text'], $day) && !str_contains($job->params['text'], $due->copy()->timezone('Asia/Tashkent')->format('d.m.Y')));

        $this->travelTo($cap->copy()->subHour());
        $this->assertSame(0, $this->runDailyJob()->result['erased']);
        $this->travelTo($cap->copy()->addHour());
        $this->assertSame(1, $this->runDailyJob()->result['erased']);
        $audit = AuditLog::query()->where('action', 'account.erased')->latest('id')->firstOrFail();
        $this->assertSame(['complaints' => [$complaint->id]], $audit->payload_json['open_at_erasure']);
    }

    // ---- 4: the staff-history questions are asked before the row is locked ----

    public function test_the_unindexed_staff_history_questions_run_before_the_account_row_is_locked(): void
    {
        $customer = $this->smsCustomer();
        $request = $this->askDeletion($customer);
        $this->travelTo($request->execute_after->copy()->addHour());
        $base = DB::transactionLevel();

        $seen = [];
        DB::listen(function (QueryExecuted $query) use (&$seen) {
            // pos_refunds by the member who made them: what the till owes the customer (TillMoney) goes by the indexed payment_id
            foreach (['cash_movements', 'from "pos_refunds" where "user_id"', 'pos_shifts', 'waiter_id', 'received_by'] as $mark) {
                if (str_contains($query->sql, $mark)) {
                    $seen[$mark][] = DB::transactionLevel();
                }
            }
        });
        $this->assertSame(AccountEraser::ERASED, app(AccountEraser::class)->erase($request));

        $this->assertCount(5, $seen);
        foreach ($seen as $mark => $levels) {
            $this->assertSame([$base], array_values(array_unique($levels)), "{$mark} was read inside the erasure's transaction");
        }
    }

    // ---- 5: a key that moves strips nobody and counts nobody twice ----

    public function test_a_key_proved_by_a_third_account_leaves_the_others_their_ban_and_counts_a_use_once(): void
    {
        $markers = app(ErasedAccountMarkers::class);
        $promo = $this->eraseDebtor('+998935553001', '773001');

        // A by the phone, B by the Telegram account (the marker is split)
        $a = $this->smsCustomer(0, ['phone' => '+998935553001']);
        $markers->applyTo($a, '+998935553001');
        $b = $this->telegramCustomer(['telegram_id' => '773001']);
        $markers->applyTo($b, null, '773001');
        // A gives the number up, C proves it
        DB::table('users')->where('id', $a->id)->update(['phone' => '+998935553999']);
        $c = $this->smsCustomer(0, ['phone' => '+998935553001']);
        $markers->applyTo($c, '+998935553001');

        foreach ([$a, $b, $c] as $account) {
            $this->assertTrue($markers->cashBanApplies($account->id));
            $this->assertSame(1, $markers->promoUses($account->id, $promo->id));
        }
        $this->assertSame(['-5000.00', '0.00', '0.00'], [(string) $this->row($a)['balance'], (string) $this->row($b)['balance'], (string) $this->row($c)['balance']]);

        // B proves the phone as well (C gave it up): B holds two keys of one marker, and still one use
        DB::table('users')->where('id', $c->id)->update(['phone' => '+998935553998']);
        $markers->applyTo($b, '+998935553001', '773001');
        $markers->applyTo($b, '+998935553001', '773001');
        foreach ([$a, $b, $c] as $account) {
            $this->assertTrue($markers->cashBanApplies($account->id));
            $this->assertSame(1, $markers->promoUses($account->id, $promo->id), 'one real use is one use for everybody');
        }
        $this->assertSame(1, DB::table('erased_account_markers')->where('applied_user_id', $b->id)->count());
        // Every key still names exactly one marker
        $this->assertSame([1, 1], [
            DB::table('erased_account_markers')->where('phone_hmac', $markers->hmac('+998935553001'))->count(),
            DB::table('erased_account_markers')->where('telegram_hmac', $markers->telegramHmac('773001'))->count(),
        ]);
        $this->assertSame(1, KeshbekTransfer::query()->where('reason', ErasedAccountMarkers::REASON_DEBT_CARRIED)->count());

        // B is erased in turn and comes back: still one use, the ban still there
        $request = $this->askDeletion($b->refresh());
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->assertSame(1, $this->runDailyJob()->result['erased']);
        $again = $this->telegramCustomer(['telegram_id' => '773001']);
        $markers->applyTo($again, null, '773001');
        $this->assertSame(1, $markers->promoUses($again->id, $promo->id));
    }

    // ---- 2: support's clear-marker undoes what a stranger received ----

    public function test_clearing_a_recycled_number_takes_the_carried_debt_the_ban_and_the_promo_use_off_the_stranger(): void
    {
        $markers = app(ErasedAccountMarkers::class);
        $promo = $this->eraseDebtor('+998935554001', null);
        // The operator gave the number to somebody else, who signs up and inherits everything
        $stranger = $this->smsCustomer(0, ['phone' => '+998935554001']);
        $markers->applyTo($stranger, '+998935554001');
        $this->assertSame('-5000.00', (string) $this->row($stranger)['balance']);
        // ...and has since earned 2000 of keshbek, which went into the debt
        // (with its record, as every keshbek movement has: the clearing reads how much of the debt still stands)
        DB::table('users')->where('id', $stranger->id)->increment('balance', 2000);
        KeshbekTransfer::create(['from_user_id' => $this->smsCustomer(0)->id, 'to_user_id' => $stranger->id, 'amount' => '2000.00', 'reason' => KeshbekTransfer::REASON_INVITE_MERGE]);

        $this->artisan('account-deletion:clear-marker', ['--phone' => '+998935554001', '--reason' => 'raqam yangi egasida', '--by' => 'operator Dilnoza'])
            ->expectsOutputToContain('3000.00')->expectsOutputToContain('2000.00')->assertSuccessful();

        // Only the debt still standing is taken off: never a gift above zero
        $this->assertSame('0.00', (string) $this->row($stranger)['balance']);
        $record = KeshbekTransfer::query()->where('reason', ErasedAccountMarkers::REASON_DEBT_WRITTEN_OFF)->sole();
        $this->assertSame([$stranger->id, null, '-3000.00'], [$record->from_user_id, $record->to_user_id, (string) $record->amount]);
        $this->assertFalse($markers->cashBanApplies($stranger->id));
        $this->assertSame(0, $markers->promoUses($stranger->id, $promo->id));
        $this->assertSame(0, DB::table('erased_account_markers')->count());
        $audit = AuditLog::query()->where('action', 'account.marker_cleared')->sole();
        $this->assertSame(['5000.00', '3000.00', '2000.00', $stranger->id, 'operator Dilnoza'], [
            $audit->payload_json['debt_carried'], $audit->payload_json['debt_taken_off'], $audit->payload_json['already_repaid'], $audit->payload_json['lifted_from_user_id'], $audit->payload_json['by'],
        ]);
    }

    public function test_clearing_one_key_leaves_the_account_that_came_by_the_other_key_as_it_is(): void
    {
        $markers = app(ErasedAccountMarkers::class);
        $this->eraseDebtor('+998935554002', '774002');
        // The person themselves, back by Telegram; the old number meanwhile has a new holder
        $person = $this->telegramCustomer(['telegram_id' => '774002']);
        $markers->applyTo($person, null, '774002');

        $this->artisan('account-deletion:clear-marker', ['--phone' => '+998935554002', '--reason' => 'raqam yangi egasida', '--by' => 'operator'])->assertSuccessful();

        $this->assertSame('-5000.00', (string) $this->row($person)['balance']);
        $this->assertTrue($markers->cashBanApplies($person->id));
        $marker = DB::table('erased_account_markers')->sole();
        $this->assertSame([null, $markers->telegramHmac('774002'), $person->id], [$marker->phone_hmac, $marker->telegram_hmac, (int) $marker->applied_user_id]);
        $stranger = $this->smsCustomer(0, ['phone' => '+998935554002']);
        $markers->applyTo($stranger, '+998935554002');
        $this->assertFalse($markers->cashBanApplies($stranger->id));
    }

    // ---- 7: the command ----

    public function test_clear_marker_needs_who_asked_audits_a_miss_and_takes_the_phone_at_a_prompt(): void
    {
        $this->eraseDebtor('+998935554003', null);

        $this->artisan('account-deletion:clear-marker', ['--phone' => '+998935554003', '--reason' => 'sabab'])->assertFailed();
        $this->assertSame(1, DB::table('erased_account_markers')->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'like', 'account.marker%')->count());

        // A miss is somebody probing whether a number has a marker: it is written down
        $this->artisan('account-deletion:clear-marker', ['--phone' => '+998935550000', '--reason' => 'sabab', '--by' => 'operator'])->assertFailed();
        $miss = AuditLog::query()->where('action', 'account.marker_clear_not_found')->sole();
        $this->assertSame(['phone', 'sabab', 'operator'], [$miss->payload_json['found_by'], $miss->payload_json['reason'], $miss->payload_json['by']]);
        $this->assertStringNotContainsString('935550000', $miss->toJson());

        // No key option: the number is asked for, so it stays out of the shell history
        $this->artisan('account-deletion:clear-marker', ['--reason' => 'sabab', '--by' => 'operator'])
            ->expectsQuestion(\App\Domain\Account\Deletion\Console\ClearErasedAccountMarker::ASK_PHONE, '+998935554003')
            ->assertSuccessful();
        $this->assertSame(0, DB::table('erased_account_markers')->count());
    }

    public function test_what_the_customer_app_keeps_of_the_account_goes_with_it(): void
    {
        $customer = $this->smsCustomer();
        DB::table('device_account_links')->insert(['user_id' => $customer->id, 'device_uuid_hash' => hash('sha256', 'device-1'), 'first_seen_at' => now(), 'last_seen_at' => now()]);
        DB::table('sign_in_notices')->insert(['public_id' => str_repeat('a', 22), 'user_id' => $customer->id, 'device_name' => 'Aziza Pixel', 'platform' => 'android', 'created_at' => now()]);
        $request = $this->askDeletion($customer);
        $this->travelTo($request->execute_after->copy()->addHour());

        $this->assertSame(1, $this->runDailyJob()->result['erased']);

        $this->assertSame([0, 0], [DB::table('device_account_links')->where('user_id', $customer->id)->count(), DB::table('sign_in_notices')->where('user_id', $customer->id)->count()]);
    }

    // ---- 6: the reminder ----

    public function test_a_reminder_that_could_not_be_handed_over_is_tried_again_the_next_day(): void
    {
        $this->telegramOn();
        $customer = $this->telegramCustomer();
        $request = $this->askDeletion($customer);
        $real = app(DeletionNotices::class);
        $failing = Mockery::mock(DeletionNotices::class);
        $failing->shouldReceive('reminder')->once()->andReturn(false);
        $this->app->instance(DeletionNotices::class, $failing);

        $this->travelTo($request->execute_after->copy()->subDays(2)->addHour());
        $this->assertSame(0, $this->runDailyJob()->result['reminded']);
        $this->assertNull($request->refresh()->reminded_at, 'not stamped: nothing was handed over');

        $this->app->instance(DeletionNotices::class, $real);
        $this->travel(1)->days();
        $this->assertSame(1, $this->runDailyJob()->result['reminded']);
        $this->assertNotNull($request->refresh()->reminded_at);
    }

    public function test_a_reminder_held_until_the_morning_checks_the_request_again_when_it_is_sent(): void
    {
        $this->telegramOn();
        $customer = $this->telegramCustomer();
        $request = $this->askDeletion($customer);
        Bus::assertDispatchedTimes(SendTelegramRequest::class, 1);
        $held = new SendDeletionNotice((int) $request->id, SendDeletionNotice::REMINDER, $request->executeAfterIso());

        // Sent while the request stands
        $held->handle(app(DeletionNotices::class));
        Bus::assertDispatchedTimes(SendTelegramRequest::class, 2);

        // Taken back in the night: the morning's message is not sent
        $this->bearerJson('POST', '/api/v1/me/deletion/cancel', $this->tokenOf($customer))->assertOk();
        $held->handle(app(DeletionNotices::class));
        Bus::assertDispatchedTimes(SendTelegramRequest::class, 2);

        // Asked again: another day, and a message naming the old one is not sent either
        $this->travel(1)->days();
        $again = $this->askDeletion($customer->refresh());
        Bus::assertDispatchedTimes(SendTelegramRequest::class, 3);
        (new SendDeletionNotice((int) $again->id, SendDeletionNotice::REMINDER, $request->executeAfterIso()))->handle(app(DeletionNotices::class));
        Bus::assertDispatchedTimes(SendTelegramRequest::class, 3);
    }
}
