<?php

namespace Tests\Feature\CustomerApp;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 9, C1-I: the customer app's page lives at https://localhost inside the phone. With the app switched on and that
 * address missing on the server every request of the app (or its socket, or its pictures) is refused by the phone's own
 * browser and nothing on the server shows it: app:check-production says so. A warning, never a refusal: Telegram and the
 * other apps work without it, and their deploy must not be stopped by the app's list.
 */
class CustomerAppAddressesCheckTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.env' => 'production', 'app.debug' => false, 'telegram.allow_mock_auth' => false,
            'services.telegram.webhook_secret' => 'valid_secret-1',
            'services.telegram.webapp_url' => 'https://rizqim.example/', 'app.key' => 'base64:' . base64_encode(random_bytes(32)),
            'app.url' => 'https://rizqim.example', 'menu.images.disk' => 'public',
            'filesystems.disks.public.url' => 'https://rizqim.example/storage',
            'customer_app.enabled' => true,
            'cors.allowed_origins' => ['https://panel.rizqim.example', 'https://localhost'],
            'broadcasting.default' => 'reverb',
            'reverb.apps.apps.0.allowed_origins' => ['rizqim.example', 'localhost'],
        ]);
        foreach (['app_id', 'key', 'secret'] as $key) {
            config(["broadcasting.connections.reverb.{$key}" => Str::random(24)]);
        }
    }

    private function check(): string
    {
        $status = Artisan::call('app:check-production');
        $output = Artisan::output();
        $this->assertSame(0, $status, $output);

        return $output;
    }

    public function test_nothing_is_said_when_the_apps_addresses_are_there(): void
    {
        $output = $this->check();
        $this->assertStringNotContainsString('CORS_ALLOWED_ORIGINS', $output);
        $this->assertStringNotContainsString('REVERB_ALLOWED_ORIGINS', $output);
        $this->assertStringNotContainsString('CUSTOMER_APP_IMAGE_ORIGINS', $output);
    }

    public function test_the_app_without_its_address_in_cors_is_said_plainly(): void
    {
        // Near misses: the page's origin has no port, and http is another origin
        config(['cors.allowed_origins' => ['https://panel.rizqim.example', 'http://localhost', 'https://localhost:3000']]);
        $output = $this->check();
        $this->assertStringContainsString('CORS_ALLOWED_ORIGINS', $output);
        $this->assertStringContainsString('https://localhost', $output);

        config(['cors.allowed_origins' => ['*']]);
        $this->assertStringNotContainsString('CORS_ALLOWED_ORIGINS', $this->check());
    }

    public function test_the_app_without_its_host_at_the_socket_is_said_plainly(): void
    {
        // The socket compares hosts: with https:// in front it matches nothing
        config(['reverb.apps.apps.0.allowed_origins' => ['rizqim.example', 'https://localhost']]);
        $this->assertStringContainsString('REVERB_ALLOWED_ORIGINS', $this->check());

        config(['reverb.apps.apps.0.allowed_origins' => ['rizqim.example', 'localhost']]);
        $this->assertStringNotContainsString('REVERB_ALLOWED_ORIGINS', $this->check());

        // No socket, nothing to allow
        config(['reverb.apps.apps.0.allowed_origins' => ['rizqim.example'], 'broadcasting.default' => 'null']);
        $this->assertStringNotContainsString('REVERB_ALLOWED_ORIGINS', $this->check());
    }

    public function test_pictures_kept_on_another_host_are_named_for_the_apps_build(): void
    {
        config(['filesystems.disks.public.url' => 'https://media.rizqim.example/storage']);
        $output = $this->check();
        $this->assertStringContainsString('CUSTOMER_APP_IMAGE_ORIGINS', $output);
        $this->assertStringContainsString('https://media.rizqim.example', $output);
    }

    public function test_with_the_app_off_none_of_it_is_asked(): void
    {
        config(['customer_app.enabled' => false, 'cors.allowed_origins' => [], 'reverb.apps.apps.0.allowed_origins' => ['rizqim.example'],
            'filesystems.disks.public.url' => 'https://media.rizqim.example/storage']);
        $output = $this->check();
        foreach (['CORS_ALLOWED_ORIGINS', 'REVERB_ALLOWED_ORIGINS', 'CUSTOMER_APP_IMAGE_ORIGINS'] as $name) {
            $this->assertStringNotContainsString($name, $output);
        }
    }
}
