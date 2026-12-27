<?php

namespace Tests\Feature\Account\Deletion;

use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Domain\Account\Deletion\Http\RefuseWhilePendingDeletion;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Phase 9, C0-S3 (docs/PHASE9 plan 3.1 "Hisobni o'chirish", contract 6.1): asking for the deletion, the 14-day wait
 * and taking it back. Nothing of the account is erased here: that is the daily job (AccountErasureTest).
 */
class AccountDeletionRequestTest extends TestCase
{
    use RefreshDatabase;
    use DeletionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->setUpDeletion();
    }

    public function test_a_customer_with_an_unfinished_order_is_refused_and_asked_again_once_it_is_finished(): void
    {
        $customer = $this->smsCustomer();
        $order = $this->makeOrder(OrderStatus::PREPARING, ['user_id' => $customer->id]);

        $this->bearerJson('POST', '/api/v1/me/deletion/code', $this->tokenOf($customer))
            ->assertStatus(409)->assertJsonPath('data.reason', 'active_orders')->assertJsonPath('success', false);
        $this->assertSame([], $this->sentSms, 'no SMS is paid for a request that will be refused');
        $this->bearerJson('POST', '/api/v1/me/deletion', $this->tokenOf($customer), ['code' => $this->liveCode($customer)])
            ->assertStatus(409)->assertJsonPath('data.reason', 'active_orders');
        $this->assertSame(0, AccountDeletionRequest::query()->count());
        $this->assertNull(DB::table('users')->where('id', $customer->id)->value('deletion_requested_at'));

        // Another store's order of the same customer blocks as well: the customer is one person at every store
        $other = $this->makeStore('Boshqa do\'kon');
        $order->update(['status' => OrderStatus::DELIVERED]);
        $second = $this->makeOrder(OrderStatus::NEW, ['user_id' => $customer->id, 'store_id' => $other->id, 'branch_id' => $this->makeBranch($other, 'B')->id]);
        $this->bearerJson('POST', '/api/v1/me/deletion', $this->tokenOf($customer), ['code' => self::CODE])
            ->assertStatus(409)->assertJsonPath('data.reason', 'active_orders');

        $second->update(['status' => OrderStatus::CANCELED]);
        $this->bearerJson('POST', '/api/v1/me/deletion', $this->tokenOf($customer), ['code' => self::CODE])->assertOk();
    }

    public function test_a_staff_account_is_refused_also_when_the_person_has_a_customer_row_of_their_own(): void
    {
        foreach ([UserRole::OWNER, UserRole::MANAGER, UserRole::COURIER, UserRole::CASHIER] as $role) {
            $staff = $this->makeStaff($role, $this->branch);
            $staff->forceFill(['phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();
            $this->bearerJson('POST', '/api/v1/me/deletion/code', $this->tokenOf($staff))->assertStatus(409)->assertJsonPath('data.reason', 'staff_account');
            $this->bearerJson('POST', '/api/v1/me/deletion', $this->tokenOf($staff), ['code' => $this->liveCode($staff)])
                ->assertStatus(409)->assertJsonPath('data.reason', 'staff_account');
        }
        $this->assertSame(0, AccountDeletionRequest::query()->count());

        // The same person's customer row (the same Telegram id, no store) is an account of its own and may go;
        // the staff row is not touched by it
        $waiter = $this->makeStaff(UserRole::WAITER, $this->branch, null, ['telegram_id' => '990000001', 'name' => 'Ofitsiant Ali']);
        $own = $this->telegramCustomer(['telegram_id' => '990000001']);
        $this->bearerJson('POST', '/api/v1/me/deletion', $this->tokenOf($own))->assertOk()->assertJsonPath('data.state', 'pending');
        $this->assertNull(DB::table('users')->where('id', $waiter->id)->value('deletion_requested_at'));
    }

    public function test_the_request_needs_the_sms_code_closes_every_session_and_reads_pending(): void
    {
        $customer = $this->smsCustomer();
        $device = Device::create(['user_id' => $customer->id, 'type' => 'customer_mobile', 'name' => 'Redmi', 'platform' => 'android', 'push_token' => 'push-1']);
        $pair = app(\App\Services\Auth\TokenService::class)->issuePair($customer, $device);
        $miniApp = $this->tokenOf($customer);

        $this->bearerJson('GET', '/api/v1/me/deletion', $miniApp)->assertOk()->assertExactJson(['success' => true, 'message' => '', 'data' => ['state' => 'none']]);

        $this->bearerJson('POST', '/api/v1/me/deletion/code', $miniApp)->assertOk()->assertJsonPath('data', []);
        $this->assertCount(1, $this->sentSms);
        $this->assertSame($customer->phone, $this->sentSms[0]['phone']);
        preg_match('/\d{6}/', $this->sentSms[0]['text'], $match);

        $this->bearerJson('POST', '/api/v1/me/deletion', $miniApp, [])->assertStatus(422)->assertJsonPath('data.reason', 'code_invalid');
        $wrong = $match[0] === '111111' ? '222222' : '111111';
        $this->bearerJson('POST', '/api/v1/me/deletion', $miniApp, ['code' => $wrong])->assertStatus(422)->assertJsonPath('data.reason', 'code_invalid');
        $this->assertSame(0, AccountDeletionRequest::query()->count());

        $this->travelTo(now()->startOfSecond());
        // Asked from the mobile app's own session (a device-bound token): via = app
        $response = $this->bearerJson('POST', '/api/v1/me/deletion', $pair->accessToken, ['code' => $match[0]])->assertOk();
        $executeAfter = now()->addDays(14)->toIso8601ZuluString();
        $response->assertExactJson(['success' => true, 'message' => $response->json('message'), 'data' => ['state' => 'pending', 'execute_after' => $executeAfter]]);

        // Every session, refresh token and push token is closed at once; the device row waits for the erasure
        $this->assertSame(0, $customer->tokens()->count());
        $this->assertSame(0, RefreshToken::where('user_id', $customer->id)->whereNull('revoked_at')->count());
        $this->assertNull($device->fresh()->push_token);
        $this->bearerJson('GET', '/api/v1/me/deletion', $miniApp)->assertStatus(401);
        $this->bearerJson('GET', '/api/v1/me/deletion', $pair->accessToken)->assertStatus(401);

        // Signing in again is allowed during the wait and shows the pending state
        $this->bearerJson('GET', '/api/v1/me/deletion', $this->tokenOf($customer))->assertOk()
            ->assertExactJson(['success' => true, 'message' => '', 'data' => ['state' => 'pending', 'execute_after' => $executeAfter, 'keshbek_at_stake' => '0.00']]);
        $this->assertSame(['state' => 'pending', 'execute_after' => $executeAfter], app(\App\Domain\Account\Deletion\AccountDeletion::class)->signInState($customer->fresh()));
        $this->assertNull(app(\App\Domain\Account\Deletion\AccountDeletion::class)->signInState($this->smsCustomer()));

        $row = AccountDeletionRequest::query()->sole();
        $this->assertSame(['pending', 'app'], [$row->state, $row->via]);
        $this->assertNull($row->keshbek_forfeited, 'nothing is forfeited at the request');
    }

    public function test_a_balance_needs_the_explicit_confirmation_and_is_not_touched_by_the_request_or_its_cancellation(): void
    {
        $customer = $this->smsCustomer(12500);
        $token = $this->tokenOf($customer);
        $code = $this->liveCode($customer);

        $this->bearerJson('POST', '/api/v1/me/deletion', $token, ['code' => $code])
            ->assertStatus(422)->assertJsonPath('data.reason', 'keshbek_confirmation_required')->assertJsonPath('data.balance', '12500.00');
        $this->bearerJson('POST', '/api/v1/me/deletion', $token, ['code' => $code, 'forfeit_keshbek' => false])->assertStatus(422);
        // The refusal did not spend the code
        $this->bearerJson('POST', '/api/v1/me/deletion', $token, ['code' => $code, 'forfeit_keshbek' => true])->assertOk();

        $token = $this->tokenOf($customer);
        $this->bearerJson('GET', '/api/v1/me/deletion', $token)->assertJsonPath('data.keshbek_at_stake', '12500.00');
        $this->assertSame('12500.00', (string) DB::table('users')->where('id', $customer->id)->value('balance'));
        $this->assertSame(0, DB::table('keshbek_transfers')->count());

        $this->bearerJson('POST', '/api/v1/me/deletion/cancel', $token)->assertOk()->assertJsonPath('data', ['state' => 'none']);
        $this->assertSame('12500.00', (string) DB::table('users')->where('id', $customer->id)->value('balance'), 'coming back within the wait loses nothing');
        $this->assertSame(0, DB::table('keshbek_transfers')->count());
        $this->assertNull(DB::table('users')->where('id', $customer->id)->value('deletion_requested_at'));
        $this->assertSame('canceled', AccountDeletionRequest::query()->sole()->state);
        $this->bearerJson('GET', '/api/v1/me/deletion', $token)->assertJsonPath('data', ['state' => 'none']);
        $this->bearerJson('POST', '/api/v1/me/deletion/cancel', $token)->assertStatus(409)->assertJsonPath('data.reason', 'not_requested');

        // The daily job, run after the wait would have ended, finds nothing to erase
        $this->travel($this->waitDays() + 1)->days();
        $this->runDailyJob();
        $this->assertSame($customer->name, DB::table('users')->where('id', $customer->id)->value('name'));
        $this->assertSame('12500.00', (string) DB::table('users')->where('id', $customer->id)->value('balance'));
    }

    public function test_a_debt_does_not_need_the_keshbek_confirmation(): void
    {
        $debtor = $this->smsCustomer(-5000);
        $this->bearerJson('POST', '/api/v1/me/deletion', $this->tokenOf($debtor), ['code' => $this->liveCode($debtor)])->assertOk();
        $this->bearerJson('GET', '/api/v1/me/deletion', $this->tokenOf($debtor))->assertJsonPath('data.keshbek_at_stake', '0.00');
    }

    public function test_a_telegram_account_without_a_proved_phone_confirms_with_a_sign_in_of_the_last_five_minutes(): void
    {
        $customer = $this->telegramCustomer(['phone' => '+998901234567']);
        $this->bearerJson('POST', '/api/v1/me/deletion/code', $this->tokenOf($customer))
            ->assertStatus(422)->assertJsonPath('data.reason', 'phone_not_verified');
        $this->assertSame([], $this->sentSms, 'a phone nobody proved gets no code');

        $old = $customer->createToken('mobile-api');
        $old->accessToken->forceFill(['created_at' => now()->subMinutes(6)])->save();
        $this->bearerJson('POST', '/api/v1/me/deletion', $old->plainTextToken)->assertStatus(403)->assertJsonPath('data.reason', 'reauth_required');
        $this->assertSame(0, AccountDeletionRequest::query()->count());

        $this->bearerJson('POST', '/api/v1/me/deletion', $this->tokenOf($customer))->assertOk()->assertJsonPath('data.state', 'pending');
        $this->assertSame('miniapp', AccountDeletionRequest::query()->sole()->via);
    }

    public function test_a_second_request_answers_the_same_pending_state_and_makes_no_second_row(): void
    {
        $customer = $this->smsCustomer();
        $first = $this->askDeletion($customer);

        $this->travel(2)->days();
        // No code and no confirmation are asked again: nothing new would happen
        $this->bearerJson('POST', '/api/v1/me/deletion', $this->tokenOf($customer))->assertOk()
            ->assertJsonPath('data.execute_after', $first->execute_after->toIso8601ZuluString());
        $this->assertSame(1, AccountDeletionRequest::query()->count());

        // The database refuses a second pending row of one account whatever the code does (two requests at once)
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        AccountDeletionRequest::query()->create(['user_id' => $customer->id, 'via' => 'app', 'state' => 'pending', 'requested_at' => now(), 'execute_after' => now()->addDays(14)]);
    }

    public function test_writes_are_refused_during_the_wait_and_reads_and_the_cancellation_work(): void
    {
        Route::middleware(['api', 'auth:sanctum', RefuseWhilePendingDeletion::class])->group(function () {
            Route::post('api/test-deletion/write', fn () => response()->json(['success' => true]));
        });
        Route::middleware(['api', 'auth:sanctum'])->get('api/test-deletion/read', fn () => response()->json(['success' => true]));

        $customer = $this->smsCustomer();
        $this->bearerJson('POST', '/api/test-deletion/write', $this->tokenOf($customer))->assertOk();

        $request = $this->askDeletion($customer);
        $token = $this->tokenOf($customer);
        $this->bearerJson('POST', '/api/test-deletion/write', $token)->assertStatus(409)
            ->assertJsonPath('success', false)->assertJsonPath('data.reason', 'deletion_pending')
            ->assertJsonPath('data.execute_after', $request->execute_after->toIso8601ZuluString());
        $this->bearerJson('GET', '/api/test-deletion/read', $token)->assertOk();
        $this->bearerJson('GET', '/api/v1/user', $token)->assertOk();
        // Another customer is not affected
        $this->bearerJson('POST', '/api/test-deletion/write', $this->tokenOf($this->smsCustomer()))->assertOk();

        $this->bearerJson('POST', '/api/v1/me/deletion/cancel', $token)->assertOk();
        $this->bearerJson('POST', '/api/test-deletion/write', $token)->assertOk();
    }

    public function test_a_staff_pin_session_and_a_guest_get_nothing(): void
    {
        $this->getJson('/api/v1/me/deletion')->assertStatus(401);
        $this->postJson('/api/v1/me/deletion')->assertStatus(401);
        $this->assertSame(0, AccountDeletionRequest::query()->count());
    }
}
