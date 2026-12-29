<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Services\Auth\StaffPhoneLoginService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\TestCase;

/**
 * H3-F: `app:check-production` and the reviewers' sign-in of the staff apps: a warning while it is on, a refusal of what
 * is easy to guess or belongs to nothing; neither the phone nor the code in the output.
 */
class StaffReviewProductionCheckTest extends TestCase
{
    use OrderLifecycleFixtures;
    use RefreshDatabase;

    private const PHONE = '+998900000071';

    private const CODE = '580317';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $user = $this->makeStaff(UserRole::MANAGER, null, null, ['phone' => null, 'telegram_id' => null]);
        app(StaffPhoneLoginService::class)->vouch($user, self::PHONE);
        config(['app.env' => 'staging', 'app.debug' => false, 'telegram.allow_mock_auth' => false, 'services.telegram.webhook_secret' => 'valid_secret-1',
            'services.telegram.webapp_url' => 'https://staging.rizqim.example/', 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32)),
            'staff_review.store_id' => (string) $this->store->id,
            'staff_review.apps.partner' => ['enabled' => true, 'phone' => self::PHONE, 'code' => self::CODE]]);
    }

    /** @return array{0: int, 1: string} */
    private function check(): array
    {
        $exit = Artisan::call('app:check-production');
        $output = Artisan::output();
        $this->assertStringNotContainsString(self::PHONE, $output);
        $this->assertStringNotContainsString((string) config('staff_review.apps.partner.code'), $output);

        return [$exit, $output];
    }

    public function test_off_says_nothing_whatever_is_left_in_the_file(): void
    {
        config(['staff_review.apps.partner' => ['enabled' => false, 'phone' => 'x', 'code' => '111111']]);
        [$exit, $output] = $this->check();
        $this->assertSame(0, $exit);
        $this->assertStringNotContainsString('_APP_REVIEW', $output);
    }

    public function test_on_is_a_warning(): void
    {
        [$exit, $output] = $this->check();
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('PARTNER_APP_REVIEW_ENABLED=true', $output);
        $this->assertStringNotContainsString('COURIER_APP_REVIEW', $output);
    }

    public function test_an_account_that_is_not_ready_is_said_and_stops_no_deploy(): void
    {
        \App\Models\User::where('phone', self::PHONE)->update(['phone' => null]);
        [$exit, $output] = $this->check();
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('tekshiruvchi kira olmaydi', $output);
    }

    public function test_weak_or_broken_values_are_refused(): void
    {
        foreach (['111111', '123456', '654321', '890123', '121212', '123123', '112233', '424242', '000071', '58031', 'abcdef', '', null] as $code) {
            config(['staff_review.apps.partner.code' => $code]);
            $exit = Artisan::call('app:check-production');
            $output = Artisan::output();
            $this->assertSame(1, $exit, "code: {$code}");
            $this->assertStringContainsString('PARTNER_APP_REVIEW_CODE', $output);
        }
        config(['staff_review.apps.partner.code' => self::CODE]);

        config(['staff_review.apps.partner.phone' => '900000071']);
        $this->assertSame(1, Artisan::call('app:check-production'));
        $this->assertStringContainsString('PARTNER_APP_REVIEW_PHONE', Artisan::output());
        config(['staff_review.apps.partner.phone' => self::PHONE]);

        foreach ([null, '', '0', 'abc', '99999999'] as $store) {
            config(['staff_review.store_id' => $store]);
            $this->assertSame(1, Artisan::call('app:check-production'), "store: {$store}");
            $this->assertStringContainsString('STAFF_APP_REVIEW_STORE_ID', Artisan::output());
        }
        config(['staff_review.store_id' => (string) $this->store->id]);

        // One code or one phone for two apps, the customer app's among them
        config(['staff_review.apps.courier' => ['enabled' => true, 'phone' => '+998900000072', 'code' => self::CODE]]);
        $this->assertSame(1, Artisan::call('app:check-production'));
        config(['staff_review.apps.courier' => ['enabled' => false, 'phone' => null, 'code' => null], 'customer_app.review' => ['enabled' => false, 'phone' => self::PHONE, 'code' => null]]);
        $this->assertSame(1, Artisan::call('app:check-production'));
        config(['customer_app.review' => ['enabled' => false, 'phone' => null, 'code' => null]]);
        $this->assertSame(0, Artisan::call('app:check-production'));
    }
}
