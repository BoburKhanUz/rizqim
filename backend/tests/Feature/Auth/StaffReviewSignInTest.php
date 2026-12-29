<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AccessFixtures;
use Tests\TestCase;

/**
 * H3-F: the store reviewers of the partner and the courier app (docs/PLAY_CONSOLE.md, "App access"): one configured
 * phone and code per app, for one prepared account of the one store named in the configuration, in that app only.
 */
class StaffReviewSignInTest extends TestCase
{
    use AccessFixtures;
    use RefreshDatabase;

    private const PARTNER_PHONE = '+998900000071';

    private const COURIER_PHONE = '+998900000072';

    private const PARTNER_CODE = '580317';

    private const COURIER_CODE = '926405';

    /** @var list<array{0: string, 1: string}> */
    private array $sms = [];

    private User $reviewManager;

    private User $reviewCourier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(SmsServiceInterface::class)->shouldReceive('send')->andReturnUsing(function (string $phone, string $text) {
            $this->sms[] = [$phone, $text];

            return true;
        });
        $this->setUpLifecycleStore();
        $this->reviewManager = $this->prepared(UserRole::MANAGER, self::PARTNER_PHONE);
        $this->reviewCourier = $this->prepared(UserRole::COURIER, self::COURIER_PHONE);
        config([
            'staff_review.store_id' => (string) $this->store->id,
            'staff_review.apps.partner' => ['enabled' => true, 'phone' => self::PARTNER_PHONE, 'code' => self::PARTNER_CODE],
            'staff_review.apps.courier' => ['enabled' => true, 'phone' => self::COURIER_PHONE, 'code' => self::COURIER_CODE],
        ]);
    }

    /** An account as the store's owner makes it for the reviewers: no Telegram, the phone written by the store. */
    private function prepared(UserRole $role, string $phone, ?\App\Models\Store $store = null): User
    {
        $user = $this->makeStaff($role, null, $store, ['phone' => null, 'telegram_id' => null]);
        app(StaffPhoneLoginService::class)->vouch($user, $phone);

        return $user->refresh();
    }

    private function enter(string $phone = self::PARTNER_PHONE, string $code = self::PARTNER_CODE, string $device = 'partner_mobile', string $account = 'staff'): TestResponse
    {
        return $this->withBearer(null)->postJson('/api/v1/auth/phone/verify', [
            'phone' => $phone, 'code' => $code, 'account' => $account,
            'device' => ['type' => $device, 'uuid' => (string) \Illuminate\Support\Str::uuid(), 'name' => 'Pixel 8', 'platform' => 'android'],
        ]);
    }

    private function assertRefusedAsAnyWrongCode(TestResponse $response): void
    {
        $response->assertStatus(422)->assertExactJson(['success' => false, 'message' => \App\Services\Auth\PhoneOtpService::SIGN_IN_REFUSAL, 'data' => []]);
    }

    public function test_nothing_is_on_by_default(): void
    {
        $defaults = require base_path('config/staff_review.php');
        $this->assertFalse($defaults['apps']['partner']['enabled']);
        $this->assertFalse($defaults['apps']['courier']['enabled']);
        $this->assertNull($defaults['store_id']);

        config(['staff_review' => $defaults]);
        $this->assertRefusedAsAnyWrongCode($this->enter());
        $this->assertRefusedAsAnyWrongCode($this->enter(self::COURIER_PHONE, self::COURIER_CODE, 'courier'));
    }

    public function test_the_configured_phone_and_code_sign_in_to_the_prepared_account_of_each_app(): void
    {
        $partner = $this->enter()->assertOk();
        $partner->assertJsonPath('data.user.id', $this->reviewManager->id)->assertJsonPath('data.store.id', $this->store->id)
            ->assertJsonPath('data.device.type', 'partner_mobile')->assertJsonPath('data.is_new_user', false);
        $courier = $this->enter(self::COURIER_PHONE, self::COURIER_CODE, 'courier')->assertOk();
        $courier->assertJsonPath('data.user.id', $this->reviewCourier->id)->assertJsonPath('data.device.type', 'courier');

        foreach ([$partner, $courier] as $answer) {
            $this->assertStringNotContainsString('is_app_review', (string) $answer->getContent());
            $this->bearerJson('GET', '/api/v1/me/permissions', $answer->json('data.token'))->assertOk();
        }
        // Again, another reviewer's phone
        $this->enter()->assertOk()->assertJsonPath('data.user.id', $this->reviewManager->id);
        $this->assertSame([], $this->sms);
    }

    public function test_the_sign_in_is_audited_without_the_phone_and_the_code(): void
    {
        $this->enter()->assertOk();

        $log = AuditLog::where('action', 'staff.signed_in')->sole();
        $this->assertSame('review', $log->payload_json['via']);
        $this->assertSame($this->store->id, (int) $log->store_id);
        $this->assertSame($this->reviewManager->id, (int) $log->user_id);
        $this->assertNotNull($log->device_id);
        $row = (string) json_encode($log->toArray());
        $this->assertStringNotContainsString(self::PARTNER_PHONE, $row);
        $this->assertStringNotContainsString(self::PARTNER_CODE, $row);
    }

    public function test_no_sms_goes_to_the_review_phones(): void
    {
        foreach ([false, true] as $everybodyIsTexted) {
            config(['auth.phone_login.sms_to_unknown_phones' => $everybodyIsTexted]);
            foreach ([self::PARTNER_PHONE, self::COURIER_PHONE] as $phone) {
                $this->travel(61)->seconds();
                $this->withBearer(null)->postJson('/api/v1/auth/phone/send-code', ['phone' => $phone])->assertOk()
                    ->assertExactJson(['success' => true, 'message' => 'Tasdiqlash kodi yuborildi.', 'data' => ['code' => null]]);
            }
        }
        $this->assertSame([], $this->sms);

        // Any other member of the same store is texted as ever
        config(['auth.phone_login.sms_to_unknown_phones' => false]);
        app(StaffPhoneLoginService::class)->vouch($this->manager, '+998901112233');
        $this->travel(61)->seconds();
        $this->withBearer(null)->postJson('/api/v1/auth/phone/send-code', ['phone' => '+998901112233'])->assertOk();
        $this->assertCount(1, $this->sms);
    }

    public function test_each_code_works_with_its_own_phone_in_its_own_app_only(): void
    {
        foreach ([
            // The other app, the panel
            [self::PARTNER_PHONE, self::PARTNER_CODE, 'courier'],
            [self::PARTNER_PHONE, self::PARTNER_CODE, 'web'],
            [self::COURIER_PHONE, self::COURIER_CODE, 'partner_mobile'],
            [self::COURIER_PHONE, self::COURIER_CODE, 'web'],
            // The other app's code
            [self::PARTNER_PHONE, self::COURIER_CODE, 'partner_mobile'],
            [self::COURIER_PHONE, self::PARTNER_CODE, 'courier'],
            // Another phone: nobody's, the owner's
            ['+998900000099', self::PARTNER_CODE, 'partner_mobile'],
            [(string) $this->owner->phone, self::PARTNER_CODE, 'partner_mobile'],
        ] as [$phone, $code, $device]) {
            $this->travel(2)->minutes();
            $this->assertRefusedAsAnyWrongCode($this->enter($phone, $code, $device));
        }
        $this->assertSame(0, Device::where('user_id', $this->reviewManager->id)->count());

        // The customer app does not know the phone and code either
        config(['customer_app.enabled' => true]);
        $this->travel(2)->minutes();
        $this->enter(self::PARTNER_PHONE, self::PARTNER_CODE, 'customer_mobile', 'customer')->assertStatus(422);
        $this->assertSame(0, User::where('role', UserRole::CUSTOMER->value)->where('phone', self::PARTNER_PHONE)->count());
    }

    /**
     * @return array<string, array{0: \Closure(self): void}>
     */
    public static function notTheReviewersAccount(): array
    {
        return [
            'an account of another store' => [function (self $t) {
                $other = $t->makeStore('Haqiqiy oshxona');
                $t->reviewManager->forceFill(['store_id' => $other->id, 'branch_id' => null])->save();
            }],
            'the owner of the store' => [fn (self $t) => $t->reviewManager->forceFill(['role' => UserRole::OWNER])->save()],
            'another role of the store' => [fn (self $t) => $t->reviewManager->forceFill(['role' => UserRole::CASHIER])->save()],
            'a member of the RIZQIM team has the phone too' => [fn (self $t) => User::create(['name' => 'Admin', 'role' => UserRole::SUPER_ADMIN])->forceFill(['phone' => self::PARTNER_PHONE])->save()],
            'an employee of another store has the phone too' => [function (self $t) {
                $other = $t->makeStore('Haqiqiy oshxona');
                app(StaffPhoneLoginService::class)->vouch($t->makeStaff(UserRole::OWNER, null, $other, ['phone' => null]), self::PARTNER_PHONE);
            }],
            'a customer has the phone too' => [fn (self $t) => User::create(['name' => 'Mijoz', 'role' => UserRole::CUSTOMER])->forceFill(['phone' => self::PARTNER_PHONE])->save()],
            'the phone was proved by its holder' => [fn (self $t) => $t->reviewManager->forceFill(['phone_verified_via' => User::PHONE_VIA_SMS])->save()],
            'the account belongs to a person with Telegram' => [fn (self $t) => $t->reviewManager->forceFill(['telegram_id' => '700123456'])->save()],
            'the store took the phone from the account' => [fn (self $t) => app(StaffPhoneLoginService::class)->vouch($t->reviewManager, null)],
            'the account is blocked' => [fn (self $t) => $t->reviewManager->forceFill(['blocked_at' => now()])->save()],
            'no store is configured' => [fn (self $t) => config(['staff_review.store_id' => null])],
            'both apps have one phone' => [fn (self $t) => config(['staff_review.apps.courier.phone' => self::PARTNER_PHONE])],
            'the customer app\'s review has the phone' => [fn (self $t) => config(['customer_app.review.phone' => self::PARTNER_PHONE])],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('notTheReviewersAccount')]
    public function test_it_is_never_anybody_elses_account(\Closure $change): void
    {
        $change($this);

        $this->assertRefusedAsAnyWrongCode($this->enter());
        $this->assertSame(0, User::where('is_app_review', true)->count());
        $this->assertSame(0, RefreshToken::count());
    }

    public function test_a_code_that_is_easy_to_guess_opens_nothing(): void
    {
        foreach (['123456', '777777', '240240', '000071'] as $weak) {
            config(['staff_review.apps.partner.code' => $weak]);
            $this->assertRefusedAsAnyWrongCode($this->enter(code: $weak));
        }
    }

    public function test_a_real_employee_who_ever_signed_in_with_a_code_is_not_the_reviewers_account(): void
    {
        config(['staff_review.apps.partner.enabled' => false]);
        $this->travel(61)->seconds();
        $this->withBearer(null)->postJson('/api/v1/auth/phone/send-code', ['phone' => self::PARTNER_PHONE])->assertOk();
        preg_match('/\d{6}/', $this->sms[0][1], $sent);
        $this->enter(code: $sent[0])->assertOk();

        config(['staff_review.apps.partner.enabled' => true]);
        $this->assertRefusedAsAnyWrongCode($this->enter());
        // They sign in the ordinary way as before
        $this->travel(61)->seconds();
        $this->withBearer(null)->postJson('/api/v1/auth/phone/send-code', ['phone' => self::PARTNER_PHONE])->assertOk();
        preg_match('/\d{6}/', $this->sms[1][1], $sent);
        $this->enter(code: $sent[0])->assertOk();
    }

    public function test_guesses_run_out_as_for_an_sms_code_and_are_not_in_the_log(): void
    {
        config(['auth.phone_verification.max_attempts_per_day' => 3]);
        $logged = [];
        Log::listen(function ($message) use (&$logged) {
            $logged[] = $message->message . json_encode($message->context);
        });

        foreach (['000001', '000002', '000003', self::PARTNER_CODE] as $guess) {
            $this->assertRefusedAsAnyWrongCode($this->enter(code: $guess));
        }
        $this->assertSame(0, RefreshToken::count());
        // Said once per guess, and nothing that helps the next one
        $this->assertNotSame([], $logged);
        foreach ($logged as $line) {
            $this->assertStringNotContainsString(self::PARTNER_CODE, $line);
            $this->assertStringNotContainsString('000001', $line);
            $this->assertStringNotContainsString(self::PARTNER_PHONE, $line);
        }

        $this->travel(25)->hours();
        $this->enter()->assertOk();
    }

    public function test_a_wrong_code_answers_and_costs_as_for_any_other_phone(): void
    {
        $this->assertRefusedAsAnyWrongCode($this->enter(code: '111119'));
        $this->assertRefusedAsAnyWrongCode($this->enter('+998900000098', '111119'));
        $hashes = 0;
        \Illuminate\Support\Facades\Hash::partialMock()->shouldReceive('make')->andReturnUsing(function () use (&$hashes) {
            $hashes++;

            return 'x';
        });
        $this->enter(code: '111119');
        $this->assertSame(1, $hashes, 'a bcrypt as for every refused code: the time does not name the phone');
        $this->enter(code: '111119', device: 'web');
        $this->assertSame(2, $hashes);
    }

    /** Off means off: also for the sessions the reviewers opened, and for whoever kept one. */
    public function test_switching_it_off_ends_the_sessions(): void
    {
        $session = $this->enter()->assertOk()->json('data');
        $this->bearerJson('GET', '/api/v1/me/permissions', $session['token'])->assertOk();

        config(['staff_review.apps.partner.enabled' => false]);
        $this->bearerJson('GET', '/api/v1/me/permissions', $session['token'])->assertUnauthorized();
        $refresh = ['refresh_token' => $session['refresh_token'], 'device_uuid' => $session['device']['uuid']];
        $this->withBearer(null)->postJson('/api/v1/auth/refresh', $refresh)->assertUnauthorized();

        // The next review does not bring that session back, and an SMS does not open the account in between
        $this->travel(61)->seconds();
        $this->withBearer(null)->postJson('/api/v1/auth/phone/send-code', ['phone' => self::PARTNER_PHONE])->assertOk();
        $this->assertSame([], $this->sms);
        config(['staff_review.apps.partner.enabled' => true]);
        $this->withBearer(null)->postJson('/api/v1/auth/refresh', $refresh)->assertUnauthorized();
        $this->enter()->assertOk();
    }

    /** The store's owner needs no server for it: the phone taken from the account in the staff list. */
    public function test_taking_the_phone_from_the_account_ends_it_at_once(): void
    {
        $session = $this->enter()->assertOk()->json('data');
        $this->withBearer(app(\App\Actions\Auth\GenerateAuthTokenAction::class)->execute($this->owner))
            ->patchJson('/api/v1/owner/staff/' . $this->reviewManager->id, ['phone' => null])->assertOk();

        $this->bearerJson('GET', '/api/v1/me/permissions', $session['token'])->assertUnauthorized();
        $this->assertRefusedAsAnyWrongCode($this->enter());
    }

    public function test_the_account_cannot_be_carried_away_to_another_phone(): void
    {
        $token = $this->enter()->assertOk()->json('data.token');
        $attacker = '+998901234567';

        // A code the attacker got honestly for their own phone, with their own account
        $own = app(\App\Actions\Auth\GenerateAuthTokenAction::class)->execute($this->customer);
        $this->travel(61)->seconds();
        $this->bearerJson('POST', '/api/v1/phone/send-code', $own, ['phone' => $attacker])->assertOk();
        preg_match('/\d{6}/', $this->sms[0][1], $sent);
        $this->bearerJson('POST', '/api/v1/phone/verify-code', $token, ['phone' => $attacker, 'code' => $sent[0]])->assertStatus(422);

        // The profile form, without SMS verification too
        $this->bearerJson('POST', '/api/v1/user/profile', $token, ['name' => 'Menejer', 'phone' => $attacker])->assertStatus(422);
        $this->assertSame(self::PARTNER_PHONE, $this->reviewManager->refresh()->phone);
        $this->assertNotNull($this->reviewManager->phone_verified_at);
        // Its name is its own to change
        $this->bearerJson('POST', '/api/v1/user/profile', $token, ['name' => 'Reviewer'])->assertOk();
        // And it texts nobody
        $this->travel(61)->seconds();
        $this->bearerJson('POST', '/api/v1/phone/send-code', $token, ['phone' => '+998907777777'])->assertOk();
        $this->assertCount(1, $this->sms);
    }

    /** What the store let its managers do does not count: an account whose code is written in a console leaves nothing behind. */
    public function test_the_account_does_what_the_app_does_and_leaves_no_way_back(): void
    {
        $permissions = app(\App\Services\Auth\PermissionService::class);
        foreach ([\App\Enums\Permission::FINANCE_VIEW, \App\Enums\Permission::COSTS_VIEW] as $granted) {
            $permissions->setOverride($this->store, UserRole::MANAGER, $granted, true);
        }
        $token = $this->enter()->assertOk()->json('data.token');

        $this->bearerJson('GET', '/api/v1/me/permissions', $token)->assertOk()->assertJsonPath('data.permissions', [
            'orders.view', 'orders.manage', 'orders.cancel', 'orders.assign_courier', 'kitchen.manage', 'menu.view', 'stoplist.manage', 'reports.view', 'branches.manage',
        ]);
        // A colleague with a phone of the attacker's, a till of their own, a PIN, a bigger role, money
        $this->bearerJson('POST', '/api/v1/owner/staff', $token, ['name' => 'X', 'role' => 'cashier', 'phone' => '+998901234567'])->assertForbidden();
        $this->bearerJson('GET', '/api/v1/owner/staff', $token)->assertForbidden();
        $this->bearerJson('POST', '/api/v1/owner/devices/pairing-codes', $token, ['type' => 'pos'])->assertForbidden();
        $this->bearerJson('PUT', "/api/v1/owner/staff/{$this->reviewCourier->id}/pin", $token, ['pin' => '4831'])->assertForbidden();
        $this->bearerJson('PUT', "/api/v1/owner/staff/{$this->reviewManager->id}/role", $token, ['role' => 'owner'])->assertForbidden();
        $this->bearerJson('GET', '/api/v1/owner/finance', $token)->assertForbidden();
        // The managers of the store keep what they were granted
        $this->assertTrue($permissions->has($this->manager, \App\Enums\Permission::FINANCE_VIEW));

        $courier = $this->enter(self::COURIER_PHONE, self::COURIER_CODE, 'courier')->assertOk()->json('data.token');
        $this->bearerJson('GET', '/api/v1/me/permissions', $courier)->assertOk()->assertJsonPath('data.permissions', ['deliveries.manage']);
    }

    /** No SMS proves nothing: other stores' alarms are tied to phones by it (SmsSessionProof). */
    public function test_the_sign_in_is_no_proof_of_the_phone(): void
    {
        $device = $this->enter()->assertOk()->json('data.device.uuid');

        $this->assertNull(Device::where('uuid', $device)->sole()->sms_proof);
        $this->assertNull($this->reviewManager->refresh()->phone_sms_proof);
        $this->assertSame(User::PHONE_VIA_VOUCHED, $this->reviewManager->phone_verified_via);
    }

    public function test_the_customers_review_sign_in_never_opens_a_staff_account(): void
    {
        $this->enter()->assertOk();
        config(['staff_review.apps.partner.enabled' => false, 'customer_app.enabled' => true,
            'customer_app.review' => ['enabled' => true, 'phone' => self::PARTNER_PHONE, 'code' => self::PARTNER_CODE]]);

        $this->enter(self::PARTNER_PHONE, self::PARTNER_CODE, 'customer_mobile', 'customer')->assertStatus(422);
        $this->assertSame(1, RefreshToken::count());
    }
}
