<?php

namespace Tests\Feature\Auth\CustomerApp;

use App\Actions\Auth\GenerateAuthTokenAction;
use App\Domain\CustomerApp\Identity\DeviceAccountLink;
use App\Domain\CustomerApp\Identity\SignInNotice;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Phase 9, C0-S1 (PHASE9 plan 3.1; row C0-S1 points 24 and 25): the store reviewers' account, and the commands
 * customer:change-phone and customer-app:prune.
 */
class ReviewAndCommandsTest extends TestCase
{
    use CustomerAppFlow;
    use RefreshDatabase;

    private const REVIEW_PHONE = '+998900000077';
    private const REVIEW_CODE = '424242';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCustomerApp();
        config(['customer_app.review.phone' => self::REVIEW_PHONE, 'customer_app.review.code' => self::REVIEW_CODE]);
    }

    /** Point 24 */
    public function test_24_with_the_review_off_the_configured_code_is_an_ordinary_wrong_code(): void
    {
        config(['customer_app.review.enabled' => false]);

        $this->verify(self::REVIEW_PHONE, code: self::REVIEW_CODE)->assertStatus(422)->assertJsonPath('data', ['reason' => 'code_invalid']);
        $this->assertSame(0, User::where('phone', self::REVIEW_PHONE)->count());

        // The phone is like every other: a real code signs a real new customer in
        $response = $this->verify(self::REVIEW_PHONE)->assertOk();
        $this->assertFalse((bool) User::findOrFail($response->json('data.user.id'))->is_app_review);
    }

    /** Point 24 */
    public function test_24_with_the_review_on_the_phone_and_code_sign_in_to_the_review_account(): void
    {
        config(['customer_app.review.enabled' => true]);

        $response = $this->verify(self::REVIEW_PHONE, code: self::REVIEW_CODE)->assertOk();
        $this->assertMatchesFixture('verify.200.new.json', $response);
        $response->assertJsonPath('data.is_new_user', true);

        $account = User::where('phone', self::REVIEW_PHONE)->sole();
        $this->assertTrue($account->is_app_review);
        $this->assertSame(UserRole::CUSTOMER, $account->role);
        $this->assertNull($account->telegram_id);
        $this->assertStringNotContainsString('is_app_review', (string) $response->getContent());
        $this->assertSame([], $this->sms, 'no SMS for the review sign-in');

        // Again, from another install: the same account, no confirmation and no "existing account" screen
        $again = $this->verify(self::REVIEW_PHONE, $this->device(self::OTHER_DEVICE), self::REVIEW_CODE)->assertOk();
        $again->assertJsonPath('data.user.id', $account->id)->assertJsonPath('data.is_new_user', false);
        $this->assertStringNotContainsString('is_app_review', (string) $again->getContent());
        $this->assertSame(1, User::where('phone', self::REVIEW_PHONE)->count());
        $this->assertSame(0, SignInNotice::count());

        // A wrong code for the review phone
        $this->verify(self::REVIEW_PHONE, code: '424243')->assertStatus(422)->assertJsonPath('data', ['reason' => 'code_invalid']);
        // The app session works
        $this->as($again->json('data.token'), 'GET', '/me/sign-in-notice')->assertOk();
    }

    /** Point 24 */
    public function test_24_the_code_does_not_work_with_another_phone(): void
    {
        config(['customer_app.review.enabled' => true]);
        $this->customer();

        $this->verify(self::PHONE, code: self::REVIEW_CODE)->assertStatus(422);
        $this->verify('+998901239999', code: self::REVIEW_CODE)->assertStatus(422);
        $this->assertSame(0, User::where('is_app_review', true)->count());
    }

    /** Point 24 */
    public function test_24_the_review_phone_of_a_real_account_never_takes_the_review_code(): void
    {
        config(['customer_app.review.enabled' => true]);
        $real = $this->customer(self::REVIEW_PHONE);
        Log::spy();

        $this->verify(self::REVIEW_PHONE, code: self::REVIEW_CODE)->assertStatus(422)->assertJsonPath('data', ['reason' => 'code_invalid']);

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'customer_app.review') && !str_contains($message, self::REVIEW_PHONE));
        $this->assertSame(1, User::where('phone', self::REVIEW_PHONE)->count());
        $this->assertFalse((bool) $real->refresh()->is_app_review);

        // The real holder signs in the ordinary way: a real SMS and the steps of every account
        $this->verify(self::REVIEW_PHONE)->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');
    }

    /** Point 24: any role counts as "a real account" */
    public function test_24_the_review_phone_of_a_staff_row_never_takes_the_review_code(): void
    {
        config(['customer_app.review.enabled' => true]);
        $store = Store::create(['slug' => 'review-store', 'name' => 'Store', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
        $cashier = User::create(['name' => 'Kassir', 'store_id' => $store->id, 'role' => UserRole::CASHIER]);
        $cashier->forceFill(['phone' => self::REVIEW_PHONE, 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_VOUCHED])->save();

        $this->verify(self::REVIEW_PHONE, code: self::REVIEW_CODE)->assertStatus(422);
        $this->assertSame(0, User::where('is_app_review', true)->count());
    }

    /** Point 24: the review account is nobody's candidate once the review is over */
    public function test_24_the_review_account_is_never_a_real_holders_account(): void
    {
        config(['customer_app.review.enabled' => true]);
        $this->verify(self::REVIEW_PHONE, code: self::REVIEW_CODE)->assertOk();
        $account = User::where('is_app_review', true)->sole();

        config(['customer_app.review.enabled' => false]);
        $response = $this->verify(self::REVIEW_PHONE, $this->device(self::OTHER_DEVICE))->assertOk()->assertJsonPath('data.is_new_user', true);
        $this->assertNotSame($account->id, $response->json('data.user.id'));
    }

    /** Point 24: guesses at the fixed code are counted like guesses at an SMS code */
    public function test_24_guesses_at_the_review_code_run_out(): void
    {
        config(['customer_app.review.enabled' => true, 'auth.phone_verification.max_attempts_per_day' => 3]);

        foreach (['000001', '000002', '000003'] as $guess) {
            $this->verify(self::REVIEW_PHONE, code: $guess)->assertStatus(422);
        }
        $this->verify(self::REVIEW_PHONE, code: self::REVIEW_CODE)->assertStatus(422);
        $this->assertSame(0, User::where('is_app_review', true)->count());
        $this->assertSame(4, RateLimiter::attempts('otp-verify-day:' . \App\Services\Auth\PhoneOtpService::phoneKey(self::REVIEW_PHONE)));
    }

    /** Point 25 */
    public function test_25_change_phone_is_audited_and_ends_every_session(): void
    {
        $session = $this->verify()->assertOk()->json('data');
        $user = User::where('phone', self::PHONE)->sole();
        $miniApp = app(GenerateAuthTokenAction::class)->execute($user);

        $this->artisan('customer:change-phone', ['user_id' => $user->id, 'phone' => '+998907654321', '--reason' => 'SIM yo\'qolgan, pasport tekshirildi'])
            ->assertExitCode(0);

        $user->refresh();
        $this->assertSame('+998907654321', $user->phone);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertSame(User::PHONE_VIA_SMS, $user->phone_verified_via);
        $this->as($session['token'], 'GET', '/me/sign-in-notice')->assertStatus(401);
        $this->as($miniApp, 'GET', '/me/permissions')->assertStatus(401);
        $this->assertSame(0, DeviceAccountLink::where('user_id', $user->id)->whereNull('revoked_at')->count());

        $log = AuditLog::where('action', 'customer.phone_changed')->sole();
        $this->assertSame('support', $log->payload_json['via']);
        $this->assertSame('SIM yo\'qolgan, pasport tekshirildi', $log->payload_json['reason']);
        $this->assertSame($user->id, (int) $log->model_id);
        $this->assertNull($log->user_id);
        $this->assertStringNotContainsString('+998907654321', (string) json_encode($log->toArray()));
        $this->assertStringNotContainsString(self::PHONE, (string) json_encode($log->toArray()));

        // The new phone signs in to the account (as a new device: the installs were forgotten)
        $this->travel(2)->minutes();
        $this->verify('+998907654321')->assertStatus(202)->assertJsonPath('data.reason', 'existing_account');
    }

    /** Point 25 */
    public function test_25_change_phone_refuses_a_phone_another_customer_holds_and_anything_but_a_customer(): void
    {
        $user = $this->customer();
        $other = $this->customer('+998907654321');
        $store = Store::create(['slug' => 'cmd-store', 'name' => 'Store', 'commission_rate' => 10, 'status' => 'active', 'is_active' => true]);
        $cashier = User::create(['name' => 'Kassir', 'store_id' => $store->id, 'role' => UserRole::CASHIER]);
        $admin = User::create(['name' => 'Admin', 'role' => UserRole::SUPER_ADMIN]);

        $this->artisan('customer:change-phone', ['user_id' => $user->id, 'phone' => '+998907654321', '--reason' => 'x'])->assertExitCode(1);
        $this->artisan('customer:change-phone', ['user_id' => $user->id, 'phone' => '+998907654322'])->assertExitCode(1);
        $this->artisan('customer:change-phone', ['user_id' => $user->id, 'phone' => '998907654322', '--reason' => 'x'])->assertExitCode(1);
        $this->artisan('customer:change-phone', ['user_id' => $cashier->id, 'phone' => '+998907654322', '--reason' => 'x'])->assertExitCode(1);
        $this->artisan('customer:change-phone', ['user_id' => $admin->id, 'phone' => '+998907654322', '--reason' => 'x'])->assertExitCode(1);
        $this->artisan('customer:change-phone', ['user_id' => 999999, 'phone' => '+998907654322', '--reason' => 'x'])->assertExitCode(1);

        $this->assertSame(self::PHONE, $user->refresh()->phone);
        $this->assertNotNull($other->refresh()->phone_verified_at);
        $this->assertNull($cashier->refresh()->phone);
        $this->assertSame(0, AuditLog::where('action', 'customer.phone_changed')->count());
    }

    /** Point 25 */
    public function test_25_prune_deletes_notices_older_than_thirty_days(): void
    {
        $user = $this->customer();
        $make = fn (int $daysAgo, ?string $answer = null) => SignInNotice::create([
            'public_id' => \App\Domain\CustomerApp\Identity\Tokens::publicId(), 'user_id' => $user->id, 'device_name' => 'Pixel 8',
            'created_at' => now()->subDays($daysAgo), 'answered_at' => $answer ? now() : null, 'answer' => $answer,
        ]);
        $old = $make(31);
        $oldAnswered = $make(40, 'me');
        $kept = $make(29);

        $this->artisan('customer-app:prune')->assertExitCode(0);

        $this->assertSame([$kept->id], SignInNotice::orderBy('id')->pluck('id')->all());
        $this->assertNull(SignInNotice::find($old->id));
        $this->assertNull(SignInNotice::find($oldAnswered->id));
    }
}
