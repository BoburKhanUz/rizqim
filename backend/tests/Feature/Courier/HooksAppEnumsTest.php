<?php

namespace Tests\Feature\Courier;

use App\Domain\ClientErrors\ClientErrorApp;
use App\Enums\DeviceApp;
use App\Enums\DeviceType;
use App\Models\ClientErrorGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Wave K0 (docs/PHASE7_PLAN.md 6): the courier app among the apps the server knows: DeviceApp::COURIER (a person's own
 * install, never a paired terminal) and ClientErrorApp::COURIER (it reports its errors with the user's token through
 * POST /client-errors, like the web apps; never through the terminals' POST /pos/client-errors).
 */
class HooksAppEnumsTest extends TestCase
{
    use RefreshDatabase;
    use HooksFixtures;

    /** A request with this bearer token only (no user left over from an earlier request of the test). */
    private function withBearer(?string $token): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $token === null ? $this : $this->withToken($token);
    }

    public function test_the_courier_app_is_a_personal_install(): void
    {
        $this->assertSame('courier', DeviceApp::COURIER->value);
        $this->assertSame(DeviceType::COURIER, DeviceApp::COURIER->deviceType());
        $this->assertFalse(DeviceApp::COURIER->deviceType()->isTerminal());
    }

    public function test_a_pairing_code_never_makes_a_terminal_the_courier_app(): void
    {
        $this->setUpLifecycleStore();
        $code = $this->actingAs($this->owner, 'sanctum')
            ->postJson('/api/v1/owner/devices/pairing-codes', ['type' => 'pos', 'branch_id' => $this->branch->id])
            ->assertCreated()->json('data.code');

        $this->withBearer(null)->postJson('/api/v1/devices/pair', ['code' => $code, 'app' => 'courier', 'name' => 'Till'])->assertCreated();

        $device = \App\Models\Device::query()->latest('id')->firstOrFail();
        $this->assertSame(DeviceType::POS, $device->type);
        $this->assertNull($device->app);
    }

    public function test_the_courier_app_reports_errors_through_the_user_endpoint_only(): void
    {
        $this->setUpLifecycleStore();
        $this->assertSame('courier', ClientErrorApp::COURIER->value);
        $this->assertFalse(ClientErrorApp::COURIER->isPos());
        $this->assertContains(ClientErrorApp::COURIER, ClientErrorApp::web());
        $this->assertNotContains(ClientErrorApp::COURIER, ClientErrorApp::pos());
        $this->assertNotSame('', ClientErrorApp::COURIER->label());

        $report = ['app' => 'courier', 'type' => 'StateError', 'message' => 'Navbat fayli ochilmadi', 'release' => '1.0.0+1', 'platform' => 'android 14'];
        $this->withBearer($this->courier->createToken('courier-app')->plainTextToken)->postJson('/api/v1/client-errors', ['reports' => [$report]])
            ->assertStatus(202)->assertJsonPath('data.accepted', 1);
        // A terminal's endpoint takes the POS apps only
        $this->assertNotContains('courier', array_map(fn (ClientErrorApp $app) => $app->value, ClientErrorApp::pos()));

        $this->assertSame('courier', ClientErrorGroup::query()->sole()->app);
    }
}
