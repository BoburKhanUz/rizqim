<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\Delivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 7, K1-S1 review (docs/PHASE7_PLAN.md Z4): `app:check-production` says that COURIER_CODE_KEY is missing before the
 * couriers find out at the customer's door.
 */
class CourierCodeKeyCheckTest extends TestCase
{
    use RefreshDatabase;
    use CourierAppFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.env' => 'staging', 'app.debug' => false, 'telegram.allow_mock_auth' => false, 'services.telegram.webhook_secret' => 'valid_secret-1',
            'services.telegram.webapp_url' => 'https://staging.rizqim.example/', 'app.key' => 'base64:' . base64_encode(str_repeat('k', 32)),
            'courier.confirmation.code_key' => '']);
    }

    public function test_nothing_is_said_while_no_store_with_the_app_asks_for_a_code(): void
    {
        $this->artisan('app:check-production')->doesntExpectOutputToContain('COURIER_CODE_KEY')->assertSuccessful();
        $this->setUpCourierApp();
        $this->artisan('app:check-production')->doesntExpectOutputToContain('COURIER_CODE_KEY')->assertSuccessful();
        $this->settings(['confirmation' => 'code']);
        $this->courierApp(false);
        $this->artisan('app:check-production')->doesntExpectOutputToContain('COURIER_CODE_KEY')->assertSuccessful();
    }

    public function test_a_store_that_chose_the_code_is_a_warning(): void
    {
        $this->setUpCourierApp(['confirmation' => 'code']);
        $this->artisan('app:check-production')->expectsOutputToContain('COURIER_CODE_KEY')->assertSuccessful();
        config(['courier.confirmation.code_key' => 'test-only']);
        $this->artisan('app:check-production')->doesntExpectOutputToContain('COURIER_CODE_KEY')->assertSuccessful();
    }

    public function test_a_lost_key_with_deliveries_that_wait_for_a_code_refuses_the_start(): void
    {
        config(['courier.confirmation.code_key' => 'test-only']);
        $this->setUpCourierApp(['confirmation' => 'code']);
        $delivery = $this->assigned();
        $this->assertSame('code', $delivery->confirm_mode->value);
        $this->artisan('app:check-production')->doesntExpectOutputToContain('COURIER_CODE_KEY')->assertSuccessful();

        config(['courier.confirmation.code_key' => null]);
        $this->artisan('app:check-production')->expectsOutputToContain('COURIER_CODE_KEY')->assertFailed();
        $this->courierApp(false);
        $this->artisan('app:check-production')->assertSuccessful();
        $this->courierApp(true);
        $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
        $this->assertNotNull(Delivery::query()->sole()->ended_at);
        $this->artisan('app:check-production')->assertSuccessful();
    }
}
