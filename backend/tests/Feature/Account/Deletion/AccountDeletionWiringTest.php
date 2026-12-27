<?php

namespace Tests\Feature\Account\Deletion;

use App\Domain\Account\Deletion\AccountDeletion;
use App\Domain\Account\Deletion\AccountDeletionException;
use App\Domain\Account\Deletion\AccountDeletionServiceProvider;
use App\Domain\Account\Deletion\ErasePendingAccounts;
use App\Domain\Account\Deletion\Http\EnsureAccountDeletionEnabled;
use App\Domain\Account\Deletion\Http\RefuseWhilePendingDeletion;
use App\Domain\CustomerApp\Identity\IdentityServiceProvider;
use App\Domain\CustomerApp\Identity\KnownDevices;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Complaint;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\Promo\InvalidPromoCodeException;
use App\Services\Promo\PromoCodeService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Feature\Auth\CustomerApp\CustomerAppFlow;
use Tests\Feature\CustomerApp\CustomerContractTest;
use Tests\TestCase;

/**
 * Phase 9, C0-I1: account deletion and the customer app's sign-in wired into the application: the providers, the
 * routes, the schedules and the off-by-default switch are the application's own (nothing is registered by this test),
 * a waiting account reads its state in every sign-in answer and cannot write, what an erased account left comes back
 * at every proof, checkout meets it, and a held erasure never shows a date that has passed.
 */
class AccountDeletionWiringTest extends TestCase
{
    use CustomerAppFlow;
    use DeletionFixtures;
    use RefreshDatabase;

    private const BOT = 'rizqim_wiring_bot';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        // The app on, Telegram and SMS faked; account deletion switched on, with a marker key. NOT setUpDeletion():
        // the provider and the routes must be the application's own
        $this->setUpCustomerApp();
        config(['account_deletion.enabled' => true, 'account_deletion.marker_key' => Str::random(48), 'services.telegram.bot_username' => self::BOT]);
    }

    // ---- what the application itself registers ----

    public function test_the_application_registers_the_providers_the_routes_and_the_schedules(): void
    {
        $this->assertTrue($this->app->providerIsLoaded(AccountDeletionServiceProvider::class));
        $this->assertTrue($this->app->providerIsLoaded(IdentityServiceProvider::class));

        $routes = collect(Route::getRoutes()->getRoutes())->keyBy(fn ($route) => implode('|', array_diff($route->methods(), ['HEAD'])) . ' ' . $route->uri());
        foreach (['GET api/v1/me/deletion', 'POST api/v1/me/deletion/code', 'POST api/v1/me/deletion', 'POST api/v1/me/deletion/cancel'] as $name) {
            $this->assertTrue($routes->has($name), "$name is not routed");
            $middleware = $routes[$name]->gatherMiddleware();
            // Its own switch, and not the customer app's: the Mini App reaches it while the mobile app is off
            $this->assertContains(EnsureAccountDeletionEnabled::class, $middleware, $name);
            $this->assertNotContains('customer-app', $middleware, $name);
            $this->assertContains('auth:sanctum', $middleware, $name);
        }

        // The write refusal sits on exactly the routes of the list (REPORT_C0S3 5.4), after the token check
        $guarded = $routes->filter(fn ($route) => in_array(RefuseWhilePendingDeletion::class, $route->gatherMiddleware(), true))->keys()->sort()->values()->all();
        $this->assertSame([
            'DELETE api/v1/addresses/{id}', 'POST api/v1/addresses', 'POST api/v1/me/phone-change', 'POST api/v1/me/phone-change/finish',
            'POST api/v1/me/phone-change/prove', 'POST api/v1/orders', 'POST api/v1/phone/send-code', 'POST api/v1/phone/verify-code',
            'POST api/v1/promo/validate', 'POST api/v1/user/profile', 'PUT api/v1/addresses/{id}',
        ], $guarded);
        foreach ($guarded as $name) {
            $middleware = $routes[$name]->gatherMiddleware();
            $this->assertLessThan(array_search(RefuseWhilePendingDeletion::class, $middleware, true), array_search('auth:sanctum', $middleware, true), $name);
        }

        $events = collect(app(Schedule::class)->events());
        $prune = $events->first(fn ($event) => str_ends_with((string) $event->command, 'customer-app:prune'));
        $this->assertNotNull($prune, 'customer-app:prune is not scheduled');
        $this->assertSame('50 4 * * *', $prune->expression);
        $daily = $events->first(fn ($event) => $event->description === 'account-deletion-daily');
        $this->assertNotNull($daily, 'the daily job of account deletion is not scheduled');
        $this->assertSame(['10 4 * * *', 'Asia/Tashkent'], [$daily->expression, (string) $daily->timezone]);

        // On the reports queue, with a time budget inside that worker's limit
        \Illuminate\Support\Facades\Queue::fake();
        $daily->run($this->app);
        \Illuminate\Support\Facades\Queue::assertPushedOn('reports', ErasePendingAccounts::class);
        $this->assertLessThanOrEqual(120, (int) config('account_deletion.run_seconds'));
        $this->assertSame(30, (int) config('customer_app.proof_return_days'));
    }

    // ---- the switch ----

    public function test_asking_is_closed_until_switched_on_and_a_waiting_account_is_never_stranded(): void
    {
        $this->assertFalse((bool) (require config_path('account_deletion.php'))['enabled'], 'off by default');
        config(['account_deletion.enabled' => false]);
        $customer = $this->smsCustomer();
        $token = $this->tokenOf($customer);

        foreach (['/api/v1/me/deletion/code' => [], '/api/v1/me/deletion' => ['code' => '123456']] as $uri => $body) {
            $refused = $this->bearerJson('POST', $uri, $token, $body)->assertStatus(403)->assertJsonPath('data.reason', 'account_deletion_off');
            $this->assertSame(CustomerContractTest::fixture('deletion.403.account_deletion_off.json'), $refused->json());
            $this->bearerJson('POST', $uri, null, $body)->assertUnauthorized();
        }
        $this->assertSame([], $this->sms, 'no SMS while asking is closed');
        $this->assertSame(0, DB::table('account_deletion_requests')->count());
        // The state and the cancellation answer whatever the switch says
        $this->bearerJson('GET', '/api/v1/me/deletion', $token)->assertOk()->assertJsonPath('data.state', 'none');
        $this->bearerJson('POST', '/api/v1/me/deletion/cancel', $token)->assertStatus(409)->assertJsonPath('data.reason', 'not_requested');
        $this->bearerJson('GET', '/api/v1/me/deletion', null)->assertUnauthorized();

        // Switched on, a request is made; switched off again, the account still reads it, is still refused its
        // writes, can still take it back, and the daily job still erases what is due
        config(['account_deletion.enabled' => true]);
        $this->askDeletion($customer);
        $other = $this->smsCustomer();
        $due = $this->askDeletion($other);
        config(['account_deletion.enabled' => false]);

        $token = $this->tokenOf($customer);
        $this->bearerJson('GET', '/api/v1/me/deletion', $token)->assertOk()->assertJsonPath('data.state', 'pending');
        $this->bearerJson('POST', '/api/v1/addresses', $token, [])->assertStatus(409)->assertJsonPath('data.reason', 'deletion_pending');
        $this->bearerJson('POST', '/api/v1/me/deletion/cancel', $token)->assertOk()->assertJsonPath('data.state', 'none');
        $this->bearerJson('GET', '/api/v1/me/deletion', $token)->assertOk()->assertJsonPath('data.state', 'none');

        $this->travelTo($due->execute_after->copy()->addHour());
        $this->assertSame(1, $this->runDailyJob()->result['erased']);
        $this->assertNotNull(DB::table('users')->where('id', $other->id)->value('erased_at'));
    }

    public function test_the_marker_key_is_required_only_once_deletion_is_switched_on(): void
    {
        config(['app.env' => 'production', 'app.debug' => false, 'telegram.allow_mock_auth' => false, 'services.telegram.webhook_secret' => 'valid_secret-1',
            'services.telegram.webapp_url' => 'https://rizqim.example/', 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);

        // The owner has not set the key and has not switched deletion on, nor the customer app: the deploy goes through
        config(['customer_app.enabled' => false, 'account_deletion.enabled' => false, 'account_deletion.marker_key' => null]);
        $this->artisan('app:check-production')->doesntExpectOutputToContain('ACCOUNT_DELETION_MARKER_KEY')->assertSuccessful();
        config(['account_deletion.marker_key' => '']);
        $this->artisan('app:check-production')->doesntExpectOutputToContain('ACCOUNT_DELETION_MARKER_KEY')->assertSuccessful();

        // Switched on without the key: stopped, and told what to set
        config(['account_deletion.enabled' => true]);
        $this->artisan('app:check-production')->expectsOutputToContain('ACCOUNT_DELETION_MARKER_KEY')->assertFailed();
        config(['account_deletion.marker_key' => Str::random(12)]);
        $this->artisan('app:check-production')->expectsOutputToContain('ACCOUNT_DELETION_MARKER_KEY')->assertFailed();
        config(['account_deletion.marker_key' => Str::random(48)]);
        $this->artisan('app:check-production')->doesntExpectOutputToContain('ACCOUNT_DELETION_MARKER_KEY')->assertSuccessful();

        // A key that is set is checked even while the switch is off: a short one must not key the first markers
        config(['account_deletion.enabled' => false, 'account_deletion.marker_key' => Str::random(12)]);
        $this->artisan('app:check-production')->expectsOutputToContain('ACCOUNT_DELETION_MARKER_KEY')->assertFailed();

        // Third review, M1: the customer app works without it, only "not mine" then remembers no ban: said, not refused
        config(['customer_app.enabled' => true, 'account_deletion.marker_key' => null]);
        $this->artisan('app:check-production')->expectsOutputToContain('ACCOUNT_DELETION_MARKER_KEY')->assertSuccessful();
    }

    // ---- a waiting account ----

    public function test_a_waiting_account_reads_its_state_in_every_sign_in_answer_and_cannot_write(): void
    {
        // A customer of both worlds: Telegram and a proved phone
        $customer = $this->customer('+998901234567', '8800001');
        $this->assertNull($this->telegramSignIn(8800001)->assertOk()->json('data.deletion'));
        $request = $this->askDeletion($customer);
        $expected = ['state' => 'pending', 'execute_after' => $request->executeAfterIso()];

        // The Mini App: the Telegram sign-in and GET /user
        $miniApp = $this->telegramSignIn(8800001)->assertOk();
        $this->assertSame($expected, $miniApp->json('data.deletion'));
        $this->assertSame($expected, $this->as($miniApp->json('data.token'), 'GET', '/user')->assertOk()->json('data.deletion'));

        // The mobile app: the install is new again (the request forgot it), so Telegram confirms, then "mine"
        $app = $this->signInWithTelegram('8800001');
        $this->assertSame($expected, $app['deletion']);
        // Neither answer shows the columns behind it
        $this->assertArrayNotHasKey('deletion_requested_at', $app['user']);
        $this->assertArrayNotHasKey('erased_at', $miniApp->json('data.user'));

        // Writes that would tie something new to the account are refused, with the frozen answer
        $address = \App\Models\Address::forceCreate(['user_id' => $customer->id, 'title' => 'Uy', 'address' => 'Chilonzor 1', 'latitude' => 41.3, 'longitude' => 69.2])->id;
        $writes = [
            ['POST', '/orders'], ['POST', '/addresses'], ['PUT', "/addresses/{$address}"], ['DELETE', "/addresses/{$address}"],
            ['POST', '/user/profile'], ['POST', '/promo/validate'], ['POST', '/phone/send-code'], ['POST', '/phone/verify-code'],
            ['POST', '/me/phone-change'], ['POST', '/me/phone-change/prove'], ['POST', '/me/phone-change/finish'],
        ];
        foreach ($writes as [$method, $uri]) {
            $refused = $this->as($app['token'], $method, $uri)->assertStatus(409);
            $this->assertSame(['reason' => 'deletion_pending', 'execute_after' => $request->executeAfterIso()], $refused->json('data'), "$method $uri");
            $this->assertMatchesFixture('write.409.deletion_pending.json', $refused);
        }
        $this->assertSame(1, DB::table('addresses')->where('user_id', $customer->id)->count());
        $this->assertSame(0, Order::query()->where('user_id', $customer->id)->count());

        // Reading works, and so does the way back
        $this->as($app['token'], 'GET', '/orders')->assertOk();
        $this->as($app['token'], 'GET', '/addresses')->assertOk();
        $this->as($app['token'], 'POST', '/me/deletion/cancel')->assertOk();
        $this->assertNull($this->telegramSignIn(8800001)->assertOk()->json('data.deletion'));
        $this->as($app['token'], 'POST', '/addresses', [])->assertStatus(422);
    }

    public function test_a_request_forgets_the_installs_the_account_was_known_on(): void
    {
        $customer = $this->customer('+998901234567');
        $first = $this->signInAsMine();
        $this->assertTrue(app(KnownDevices::class)->knows($customer, hash('sha256', self::DEVICE)));

        $this->as($first['token'], 'POST', '/me/deletion', ['code' => $this->liveCode($customer->refresh())])->assertOk();

        // The same install is asked "is this account yours" again instead of walking straight in
        $this->assertFalse(app(KnownDevices::class)->knows($customer, hash('sha256', self::DEVICE)));
        $this->verify()->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');
    }

    // ---- a held erasure never shows a date that has passed ----

    public function test_a_held_erasure_is_answered_as_held_with_a_general_reason_and_no_date(): void
    {
        $customer = $this->customer('+998901234567', '8800002');
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $customer->id, 'payment_method' => 'click', 'payment_status' => PaymentStatus::PAID->value]);
        DB::table('users')->where('id', $customer->id)->update(['balance' => 15000]);
        $request = $this->askDeletion($customer, ['forfeit_keshbek' => true]);
        $due = $request->execute_after->copy();
        $token = fn () => $this->telegramSignIn(8800002)->assertOk()->json('data.token');

        // During the wait, and on the day itself before the night's job: pending, with the date
        $pending = $this->as($token(), 'GET', '/me/deletion')->assertOk();
        $this->assertSame(['state' => 'pending', 'execute_after' => $request->executeAfterIso(), 'keshbek_at_stake' => '15000.00'], $pending->json('data'));
        $this->assertMatchesFixture('deletion.get.pending.json', $pending);

        // The order is cancelled and its money not returned: the erasure is held
        DB::table('orders')->where('id', $order->id)->update(['status' => OrderStatus::CANCELED->value]);
        $this->travelTo($due->copy()->addDays(3));
        $this->assertSame(1, $this->runDailyJob()->result['postponed']);

        $held = $this->as($token(), 'GET', '/me/deletion')->assertOk();
        $this->assertSame(['state' => 'held', 'held_reason' => 'refund_due', 'keshbek_at_stake' => '15000.00'], $held->json('data'));
        $this->assertMatchesFixture('deletion.get.held.json', $held);
        $this->assertStringNotContainsString($due->toIso8601ZuluString(), (string) $held->getContent());

        // The same in the sign-in answers, GET /user and the refusal of a write: held, never the passed date
        $signIn = $this->telegramSignIn(8800002)->assertOk();
        $this->assertSame(['state' => 'held', 'held_reason' => 'refund_due'], $signIn->json('data.deletion'));
        $this->assertSame(['state' => 'held', 'held_reason' => 'refund_due'], $this->as($signIn->json('data.token'), 'GET', '/user')->json('data.deletion'));
        $this->assertSame(['state' => 'held', 'held_reason' => 'refund_due'], $this->signInWithTelegram('8800002')['deletion']);
        $refused = $this->as($signIn->json('data.token'), 'POST', '/addresses')->assertStatus(409);
        $this->assertSame(['reason' => 'deletion_pending', 'held_reason' => 'refund_due'], $refused->json('data'));
        $this->assertMatchesFixture('write.409.deletion_pending.held.json', $refused);

        // Money returned, a complaint still open: the general reason follows what holds it now
        DB::table('orders')->where('id', $order->id)->update(['payment_status' => PaymentStatus::REFUNDED->value]);
        $complaint = Complaint::create(['order_id' => $order->id, 'user_id' => $customer->id, 'type' => 'OTHER', 'description' => 'Pul kelmadi']);
        $this->assertSame('open_complaint', $this->as($token(), 'GET', '/me/deletion')->json('data.held_reason'));
        $open = $this->makeOrder(OrderStatus::PREPARING, ['user_id' => $customer->id]);
        $this->assertSame('open_order', $this->as($token(), 'GET', '/me/deletion')->json('data.held_reason'));
        DB::table('orders')->where('id', $open->id)->update(['status' => OrderStatus::DELIVERED->value]);
        $complaint->forceFill(['status' => 'closed'])->save();
        // Nothing holds it any more and the night's job has not fixed the new day yet: still no false date
        $this->assertSame(['state' => 'held', 'held_reason' => 'new_date_pending', 'keshbek_at_stake' => '15000.00'], $this->as($token(), 'GET', '/me/deletion')->json('data'));

        // The job fixes the real day two days ahead: pending again, with that date
        $now = now();
        $this->assertSame(1, $this->runDailyJob()->result['scheduled']);
        $this->assertSame(['state' => 'pending', 'execute_after' => $now->copy()->addDays(2)->toIso8601ZuluString(), 'keshbek_at_stake' => '15000.00'], $this->as($token(), 'GET', '/me/deletion')->json('data'));

        // Held or not, it can be taken back
        $this->as($token(), 'POST', '/me/deletion/cancel')->assertOk();
    }

    // ---- what an erased account left comes back at every proof ----

    public function test_an_erased_debtor_who_registers_again_by_phone_in_the_app_opens_with_the_debt(): void
    {
        $promo = $this->eraseDebtor('+998901234567', null);

        $data = $this->verify()->assertOk()->assertJsonPath('data.is_new_user', true)->json('data');

        $this->assertSame('-5000.00', (string) DB::table('users')->where('id', $data['user']['id'])->value('balance'));
        $this->assertChecksOutAsTheDebtor((int) $data['user']['id'], $promo);
    }

    public function test_an_erased_telegram_account_that_signs_in_again_with_the_same_telegram_id_gets_the_ban_and_the_debt_back(): void
    {
        $promo = $this->eraseDebtor('+998901234567', '8800003');

        // No phone proved: the Telegram id alone finds the marker
        $data = $this->telegramSignIn(8800003)->assertOk()->json('data');

        $this->assertNull($data['user']['phone'] ?? null);
        $this->assertSame('-5000.00', (string) DB::table('users')->where('id', $data['user']['id'])->value('balance'));
        $this->assertChecksOutAsTheDebtor((int) $data['user']['id'], $promo);
    }

    public function test_the_mini_app_phone_proof_the_bot_contact_and_a_phone_change_all_meet_the_marker(): void
    {
        // The Mini App's phone proof (POST /phone/verify-code)
        $first = $this->eraseDebtor('+998901230001', null);
        $fresh = $this->telegramCustomer();
        $this->liveCode($fresh->forceFill(['phone' => '+998901230001']), '135790');
        $this->bearerJson('POST', '/api/v1/phone/verify-code', $this->tokenOf($fresh), ['phone' => '+998901230001', 'code' => '135790'])->assertOk();
        $this->assertChecksOutAsTheDebtor((int) $fresh->id, $first);

        // The sender's own contact shared in the bot
        $second = $this->eraseDebtor('+998901230002', null);
        $this->postJson('/api/v1/telegram/webhook', ['update_id' => 1, 'message' => [
            'message_id' => 1, 'from' => ['id' => 8800004, 'first_name' => 'Aziz'], 'chat' => ['id' => 8800004],
            'contact' => ['phone_number' => '998901230002', 'user_id' => 8800004],
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'customer-app-secret'])->assertOk();
        $this->assertChecksOutAsTheDebtor((int) User::where('telegram_id', '8800004')->sole()->id, $second);

        // A phone change in the app to the erased account's phone
        $third = $this->eraseDebtor('+998901230003', null);
        $mover = $this->customer('+998901230009');
        $session = $this->signInAsMine('+998901230009');
        $step = $this->as($session['token'], 'POST', '/me/phone-change', ['new_phone' => '+998901230003'])->assertOk()->json('data');
        $this->as($session['token'], 'POST', '/me/phone-change/prove', ['change_token' => $step['change_token'], 'code' => end($this->sms['+998901230009'])])->assertOk()->assertJsonPath('data.state', 'proved');
        $this->as($session['token'], 'POST', '/me/phone-change/finish', ['change_token' => $step['change_token'], 'code' => end($this->sms['+998901230003'])])->assertOk();
        $this->assertChecksOutAsTheDebtor((int) $mover->id, $third);

        // Support's phone change
        $fourth = $this->eraseDebtor('+998901230004', null);
        $moved = $this->customer('+998901230008');
        $this->artisan('customer:change-phone', ['user_id' => $moved->id, 'phone' => '+998901230004', '--reason' => 'SIM almashdi'])->assertSuccessful();
        $this->assertChecksOutAsTheDebtor((int) $moved->id, $fourth);
    }

    public function test_a_token_of_an_erased_account_opens_nothing(): void
    {
        $customer = $this->smsCustomer();
        $request = $this->askDeletion($customer);
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->assertSame(1, $this->runDailyJob()->result['erased']);

        // Minted while the erasure ran (after its token sweep)
        $late = User::query()->whereKey($customer->id)->firstOrFail()->createToken('mobile-api')->plainTextToken;
        $this->bearerJson('GET', '/api/v1/user', $late)->assertUnauthorized();
        $this->bearerJson('GET', '/api/v1/me/deletion', $late)->assertUnauthorized();
    }

    // ---- the frozen answers ----

    public function test_every_refusal_of_account_deletion_is_its_fixture(): void
    {
        $cases = [
            'deletion.409.active_orders.json' => AccountDeletionException::activeOrders(),
            'deletion.409.staff_account.json' => AccountDeletionException::staffAccount(),
            'deletion.409.not_requested.json' => AccountDeletionException::notRequested(),
            'deletion.422.code_invalid.json' => AccountDeletionException::codeInvalid(),
            'deletion.422.keshbek_confirmation_required.json' => AccountDeletionException::keshbekConfirmationRequired('15000.00'),
            'deletion.422.phone_not_verified.json' => AccountDeletionException::phoneNotVerified(),
            'deletion.403.reauth_required.json' => AccountDeletionException::reauthRequired(),
            'deletion.503.sms_failed.json' => AccountDeletionException::smsFailed(),
            'write.409.deletion_pending.json' => AccountDeletionException::deletionPending('2027-01-29T10:00:00Z'),
            'write.409.deletion_pending.held.json' => AccountDeletionException::deletionPending(null, 'refund_due'),
            'write.401.account_erased.json' => AccountDeletionException::accountErased(),
        ];
        foreach ($cases as $file => $refusal) {
            $answer = $refusal->render();
            $this->assertSame(CustomerContractTest::FIXTURES[$file][0], $answer->getStatusCode(), $file);
            $this->assertSame(CustomerContractTest::fixture($file), $answer->getData(true), $file);
        }
        $this->assertSame(CustomerContractTest::fixture('deletion.403.account_deletion_off.json'), EnsureAccountDeletionEnabled::refusal()->getData(true));

        // Every reason the feature can refuse with has its fixture (a new reason fails here until it gets one)
        $reasons = array_values(array_filter((new \ReflectionClass(AccountDeletionException::class))->getConstants(), 'is_string'));
        sort($reasons);
        $covered = array_map(fn (AccountDeletionException $refusal) => $refusal->reason, array_values($cases));
        $covered = array_values(array_unique($covered));
        sort($covered);
        $this->assertSame($reasons, $covered);
    }

    public function test_the_real_answers_are_the_fixtures(): void
    {
        $customer = $this->smsCustomer(15000);
        $token = $this->tokenOf($customer);

        $this->assertSame(CustomerContractTest::fixture('deletion.get.none.json'), $this->bearerJson('GET', '/api/v1/me/deletion', $token)->assertOk()->json());
        $this->assertSame(CustomerContractTest::fixture('deletion.code.json'), $this->bearerJson('POST', '/api/v1/me/deletion/code', $token)->assertOk()->json());
        $this->assertSame(CustomerContractTest::fixture('deletion.422.keshbek_confirmation_required.json'), $this->bearerJson('POST', '/api/v1/me/deletion', $token, ['code' => $this->liveCode($customer)])->assertStatus(422)->json());
        $this->assertSame(CustomerContractTest::fixture('deletion.422.code_invalid.json'), $this->bearerJson('POST', '/api/v1/me/deletion', $token, ['code' => '000000', 'forfeit_keshbek' => true])->assertStatus(422)->json());
        $this->assertSame(CustomerContractTest::fixture('deletion.409.not_requested.json'), $this->bearerJson('POST', '/api/v1/me/deletion/cancel', $token)->assertStatus(409)->json());

        $this->travelTo('2027-01-15 10:00:00');
        $asked = $this->bearerJson('POST', '/api/v1/me/deletion', $token, ['code' => $this->liveCode($customer), 'forfeit_keshbek' => true])->assertOk();
        $this->assertSame(CustomerContractTest::fixture('deletion.post.pending.json'), $asked->json());
        $token = $this->tokenOf($customer);
        $this->assertSame(CustomerContractTest::fixture('deletion.get.pending.json'), $this->bearerJson('GET', '/api/v1/me/deletion', $token)->assertOk()->json());
        $this->assertSame(CustomerContractTest::fixture('write.409.deletion_pending.json'), $this->bearerJson('POST', '/api/v1/addresses', $token)->assertStatus(409)->json());
        $this->assertSame(CustomerContractTest::fixture('deletion.cancel.json'), $this->bearerJson('POST', '/api/v1/me/deletion/cancel', $token)->assertOk()->json());

        $this->makeOrder(OrderStatus::PREPARING, ['user_id' => $customer->id]);
        $this->assertSame(CustomerContractTest::fixture('deletion.409.active_orders.json'), $this->bearerJson('POST', '/api/v1/me/deletion', $token, ['code' => $this->liveCode($customer), 'forfeit_keshbek' => true])->assertStatus(409)->json());
        $this->assertSame(CustomerContractTest::fixture('deletion.409.staff_account.json'), $this->bearerJson('POST', '/api/v1/me/deletion', $this->tokenOf($this->manager), [])->assertStatus(409)->json());
    }

    // ---- helpers ----

    private function telegramSignIn(int $telegramId): \Illuminate\Testing\TestResponse
    {
        $fields = ['auth_date' => (string) time(), 'user' => json_encode(['id' => $telegramId, 'first_name' => 'Aziz'])];
        ksort($fields);
        $check = collect($fields)->map(fn ($value, $key) => "{$key}={$value}")->implode("\n");
        $fields['hash'] = hash_hmac('sha256', $check, hash_hmac('sha256', (string) config('services.telegram.bot_token'), 'WebAppData', true));

        return $this->anonymous('/auth/telegram', ['initData' => http_build_query($fields), 'bot_username' => self::BOT]);
    }

    /** An erased account that owed 5000, was banned from cash pickup and used a once-per-customer promo code */
    private function eraseDebtor(string $phone, ?string $telegramId): PromoCode
    {
        config(['orders.cash_pickup_ban' => ['window_days' => 30, 'threshold' => 1]]);
        $debtor = $this->smsCustomer(0, ['phone' => $phone] + ($telegramId !== null ? ['telegram_id' => $telegramId] : []));
        DB::table('users')->where('id', $debtor->id)->update(['balance' => -5000]);
        $this->makeOrder(OrderStatus::CANCELED, ['user_id' => $debtor->id, 'order_type' => 'pickup', 'payment_method' => 'cash', 'cancel_reason' => CancelReason::NO_SHOW->value, 'created_at' => now()->subDay()]);
        $promo = PromoCode::create(['code' => 'BIR' . substr($phone, -4), 'type' => 'fixed', 'value' => 5000, 'is_active' => true, 'per_user_limit' => 1]);
        $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $debtor->id, 'promo_code_id' => $promo->id]);
        $request = $this->askDeletion($debtor->refresh());
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->assertSame(1, $this->runDailyJob()->result['erased']);
        $this->travelBack();

        return $promo;
    }

    /** Checkout treats the account as the erased one: no cash at pickup, the once-per-customer code is used up */
    private function assertChecksOutAsTheDebtor(int $userId, PromoCode $promo): void
    {
        $this->assertTrue(Order::cashPickupBanApplies($userId), 'the cash ban did not come back');
        try {
            app(PromoCodeService::class)->discountFor($promo->refresh(), $this->store->id, 100000, $userId);
            $this->fail('the once-per-customer promo code works again');
        } catch (InvalidPromoCodeException $e) {
            $this->assertStringContainsString('foydalanib', $e->getMessage());
        }
        // And somebody the marker does not name is not touched
        $this->assertFalse(Order::cashPickupBanApplies($this->customer->id));
        $this->assertNotNull(app(PromoCodeService::class)->discountFor($promo, $this->store->id, 100000, $this->customer->id));
        $this->assertNotNull(app(AccountDeletion::class));
    }
}
