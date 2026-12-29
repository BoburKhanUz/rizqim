<?php

namespace Tests\Feature\CustomerApp;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 9, C0-F (PHASE9 plan 6.1, route 1): GET /app/config, the customer app's first request. No token, answered
 * whether the app is switched on or not: `enabled`, the release gate (`outdated`: the X-Rizqim-App-Version header is
 * a version below `release.min_version`) and the four links the app opens.
 */
class AppConfigTest extends TestCase
{
    private const HEADER = 'X-Rizqim-App-Version';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'customer_app.enabled' => true,
            'customer_app.release.min_version' => '1.0.0',
            'customer_app.release.latest' => '1.4.0',
            'customer_app.release.url' => 'https://play.google.com/store/apps/details?id=uz.rizqim.app',
            'services.site.url' => 'https://rizqim.uz',
            'services.telegram.bot_username' => 'rizqim_bot',
        ]);
    }

    public function test_without_the_header_the_state_is_ok_and_the_answer_is_the_fixture(): void
    {
        $this->getJson('/api/v1/app/config')->assertOk()
            ->assertExactJson(CustomerContractTest::fixture('app-config.ok.json'))
            ->assertJsonPath('data.release.state', 'ok');
    }

    public function test_a_version_below_the_minimum_is_outdated_and_the_answer_is_the_fixture(): void
    {
        $this->getJson('/api/v1/app/config', [self::HEADER => '0.9.0'])->assertOk()
            ->assertExactJson(CustomerContractTest::fixture('app-config.outdated.json'))
            ->assertJsonPath('data.release.state', 'outdated');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function versions(): array
    {
        return [
            'the minimum itself' => ['1.0.0', '1.0.0', 'ok'],
            'above the minimum' => ['1.4.0', '1.0.0', 'ok'],
            'below by the patch' => ['1.0.9', '1.0.10', 'outdated'],
            'numbers, not text: 1.10.0 is above 1.9.0' => ['1.10.0', '1.9.0', 'ok'],
            'below by the major' => ['1.99.99', '2.0.0', 'outdated'],
            'a pre-release or build suffix: its numbers decide' => ['0.9.0-beta.1+42', '1.0.0', 'outdated'],
            'a pre-release of the minimum is let in' => ['1.0.0-rc.1', '1.0.0', 'ok'],
            'broken: two parts' => ['0.9', '1.0.0', 'ok'],
            'broken: text' => ['old', '1.0.0', 'ok'],
            'broken: a leading v' => ['v0.9.0', '1.0.0', 'ok'],
            'broken: four parts' => ['0.9.0.1', '1.0.0', 'ok'],
            'broken: empty' => ['', '1.0.0', 'ok'],
            'broken: spaces inside' => ['0. 9.0', '1.0.0', 'ok'],
            'broken: numbers too long to compare' => ['0.99999999999999999999.0', '1.0.0', 'ok'],
            'no minimum set (0.0.0): nobody is outdated' => ['0.0.1', '0.0.0', 'ok'],
            'a broken minimum in the environment locks nobody out' => ['0.9.0', 'soon', 'ok'],
        ];
    }

    #[DataProvider('versions')]
    public function test_release_state(string $version, string $minimum, string $state): void
    {
        config(['customer_app.release.min_version' => $minimum]);

        $this->getJson('/api/v1/app/config', [self::HEADER => $version])->assertOk()->assertJsonPath('data.release.state', $state);
    }

    public function test_with_the_setting_off_it_still_answers_200_and_says_so(): void
    {
        config(['customer_app.enabled' => false]);

        $this->getJson('/api/v1/app/config', [self::HEADER => '0.9.0'])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.enabled', false)
            ->assertJsonPath('data.release.state', 'outdated')
            ->assertJsonPath('data.links.terms', 'https://rizqim.uz/shartlar');
    }

    public function test_the_links_are_the_four_addresses_built_from_the_site_and_the_bot(): void
    {
        config(['services.site.url' => 'https://example.test/', 'services.telegram.bot_username' => '@some_bot']);

        $this->assertSame([
            'terms' => 'https://example.test/shartlar',
            'privacy' => 'https://example.test/maxfiylik',
            'delete_account' => 'https://example.test/hisobni-ochirish',
            'support' => 'https://t.me/some_bot',
        ], $this->getJson('/api/v1/app/config')->assertOk()->json('data.links'));
    }

    public function test_the_defaults_are_off_and_no_minimum(): void
    {
        $config = require config_path('customer_app.php');

        // phpunit.xml and CI set none of the CUSTOMER_APP_* variables: these are the shipped defaults
        $this->assertFalse($config['enabled']);
        $this->assertSame(['min_version' => '0.0.0', 'latest' => '0.0.0', 'url' => ''], $config['release']);
        $this->assertSame(['per_day' => 300, 'per_minute' => 10, 'per_address_per_day' => 40, 'per_phone_per_day' => 5], $config['unknown_sms']);
        $this->assertSame(['ttl' => 600, 'per_hour' => 3, 'per_day' => 5, 'device_block_hours' => 24], $config['approval']);
        $this->assertSame(600, $config['claim']['ttl']);
        $this->assertSame(300, $config['selection']['ttl']);
        $this->assertSame(900, $config['phone_change']['ttl']);
        $this->assertSame(180, $config['proof_max_age_days']);
        $this->assertSame(30, $config['sign_in_notice']['keep_days']);
        $this->assertSame(['enabled' => false, 'phone' => null, 'code' => null], $config['review']);
        $this->assertArrayNotHasKey('links', $config, 'the links are computed, not configured');
    }

    /** By address alone, and a mobile operator puts many phones behind one: a wide ceiling, in a bucket of its own */
    public function test_it_takes_no_token_and_is_limited_to_600_a_minute_an_address(): void
    {
        $route = Route::getRoutes()->match(request()->create('/api/v1/app/config'));

        $this->assertSame(['api', 'throttle:customer-app-config'], array_values($route->gatherMiddleware()));

        $this->getJson('/api/v1/app/config')->assertOk()->assertHeader('X-RateLimit-Limit', '600');
    }
}
