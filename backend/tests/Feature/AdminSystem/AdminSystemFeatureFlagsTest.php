<?php

namespace Tests\Feature\AdminSystem;

use App\Enums\PlatformRole;
use App\Features\Features;
use App\Models\AuditLog;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\TestCase;

/**
 * P4-31 Tizim → Funksiyalar: the Pennant flags per store, switched and reset as the old superadmin page did, audited.
 */
class AdminSystemFeatureFlagsTest extends TestCase
{
    use RefreshDatabase;
    use AdminSystemFixtures;

    private const FLAG = Features::NEW_CHECKOUT_COPY;

    private Store $pilot;

    private Store $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pilot = Store::create(['name' => 'Pilot Store', 'slug' => 'pilot-store', 'commission_rate' => 10, 'status' => 'active']);
        $this->other = Store::create(['name' => 'Other Store', 'slug' => 'other-store', 'commission_rate' => 10, 'status' => 'active']);
    }

    public function test_the_flags_and_the_stores_are_listed_without_storing_anything(): void
    {
        Feature::for($this->pilot)->activate(self::FLAG);
        $token = $this->signIn($this->makeMember(PlatformRole::SUPERADMIN));

        $flag = $this->adminJson('GET', '/system/feature-flags', $token)->assertOk()->json('data.flags.0');
        $this->assertSame([self::FLAG, false, 1, 1, 2], [$flag['name'], $flag['default'], $flag['stores_on'], $flag['stores_off'], $flag['stores_total']]);
        $this->assertSame(Features::FLAGS[self::FLAG]['description'], $flag['description']);

        $page = $this->adminJson('GET', '/system/feature-flags/stores', $token)->assertOk()->json('data');
        $this->assertSame(['Other Store', 'Pilot Store'], array_column(array_column($page['data'], 'store'), 'name'));
        $this->assertSame(['active' => false, 'stored' => false], $page['data'][0]['flags'][self::FLAG]);
        $this->assertSame(['active' => true, 'stored' => true], $page['data'][1]['flags'][self::FLAG]);
        $this->assertSame(2, $page['total']);
        // Reading stored nothing for the other store
        $this->assertSame(1, DB::table('features')->count());

        $this->assertSame(['Pilot Store'], array_column(array_column($this->adminJson('GET', '/system/feature-flags/stores?q=pilot', $token)->json('data.data'), 'store'), 'name'));

        foreach ([PlatformRole::VIEWER, PlatformRole::OPERATOR, PlatformRole::SALES] as $role) {
            $this->adminJson('GET', '/system/feature-flags', $this->signIn($this->makeMember($role)))->assertForbidden();
        }
    }

    public function test_a_flag_is_switched_for_one_store_with_a_step_up_and_a_reason(): void
    {
        $uri = '/system/feature-flags/' . self::FLAG . "/stores/{$this->pilot->id}";
        $this->assertGuardedWrite('PUT', $uri, ['active' => true, 'reason' => 'Pilot ovqatxona']);
        $this->assertFalse(Feature::for($this->pilot)->active(self::FLAG));

        $this->adminJson('PUT', $uri, $this->superToken(), ['active' => true, 'reason' => 'Pilot ovqatxona'])->assertOk()
            ->assertJsonPath('data.flags.' . self::FLAG, ['active' => true, 'stored' => true])->assertJsonPath('message', 'Funksiya yoqildi.');
        Feature::flushCache();
        $this->assertTrue(Feature::for($this->pilot)->active(self::FLAG));
        $this->assertFalse(Feature::for($this->other)->active(self::FLAG));

        $audit = AuditLog::where('action', 'admin.system.feature_flag_set')->sole();
        $this->assertSame([['active' => false], ['active' => true], self::FLAG, $this->pilot->id, 'Pilot ovqatxona'], [$audit->before, $audit->after, $audit->payload_json['flag'], $audit->store_id, $audit->payload_json['reason']]);

        // Already on: nothing new in the audit
        $this->adminJson('PUT', $uri, $this->superToken(), ['active' => true, 'reason' => 'Yana'])->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'admin.system.feature_flag_set')->count());

        $this->adminJson('PUT', '/system/feature-flags/no-such-flag/stores/' . $this->pilot->id, $this->superToken(), ['active' => true, 'reason' => 'Sinov'])->assertNotFound();
        $this->adminJson('PUT', '/system/feature-flags/' . self::FLAG . '/stores/999999', $this->superToken(), ['active' => true, 'reason' => 'Sinov'])->assertNotFound();
        $this->adminJson('PUT', $uri, $this->superToken(), ['reason' => 'Sinov'])->assertStatus(422)->assertJsonValidationErrors('active');
    }

    public function test_the_alarm_on_the_shared_queue_is_warned_of(): void
    {
        $uri = '/system/feature-flags/' . Features::PARTNER_APP . "/stores/{$this->pilot->id}";
        $set = fn (bool $active) => $this->adminJson('PUT', $uri, $this->superToken(), ['active' => $active, 'reason' => 'Pilot ovqatxona'])->assertOk()->json('data');

        config(['partner.alerts.queue' => 'default']);
        $answer = $set(true);
        $this->assertTrue($answer['flags'][Features::PARTNER_APP]['active']);
        $this->assertStringContainsString('PARTNER_ALERTS_QUEUE=alerts', $answer['warning'] ?? '');
        $rows = $this->adminJson('GET', '/system/feature-flags/stores', $this->superToken())->assertOk()->json('data.data');
        $this->assertSame([false, true], array_map(fn (array $row) => array_key_exists('warning', $row), $rows), 'the other store has no alarm');
        $this->assertArrayNotHasKey('warning', $set(false));

        config(['partner.alerts.queue' => 'alerts']);
        $this->assertArrayNotHasKey('warning', $set(true));
    }

    public function test_a_store_that_prices_by_the_kilometre_is_warned_of_the_fee_without_the_flag(): void
    {
        $flag = Features::DELIVERY_BY_DISTANCE;
        $uri = "/system/feature-flags/{$flag}/stores/{$this->pilot->id}";
        $set = fn (bool $active) => $this->adminJson('PUT', $uri, $this->superToken(), ['active' => $active, 'reason' => 'Pilot ovqatxona'])->assertOk()->json('data');
        $reset = fn () => $this->adminJson('DELETE', "/system/feature-flags/stores/{$this->pilot->id}", $this->superToken(), ['reason' => 'Pilot tugadi'])->assertOk()->json('data');
        $set(true);
        $this->assertArrayNotHasKey('warning', $set(false), 'it chose nothing');

        $branch = \App\Models\Branch::create(['store_id' => $this->pilot->id, 'name' => 'Filial', 'latitude' => 41.3, 'longitude' => 69.2, 'radius_km' => 5, 'status' => 'active']);
        $this->pilot->forceFill(['delivery_pricing_mode' => 'distance'])->save();
        $this->assertArrayNotHasKey('warning', $set(false), 'kilometres without numbers were never in force');
        \App\Models\BranchDeliveryTariff::create(['store_id' => $this->pilot->id, 'branch_id' => $branch->id, 'version' => 1, 'base_fee' => 8000, 'included_km' => 2, 'per_km_fee' => 1500, 'max_fee' => 30000]);

        $this->assertArrayNotHasKey('warning', $set(true));
        $this->assertStringContainsString('BEPUL', $set(false)['warning'] ?? '');
        $set(true);
        $this->assertStringContainsString('BEPUL', $reset()['warning'] ?? '');
        $this->pilot->forceFill(['payment_settings' => ['delivery_fee' => 12000]])->save();
        $set(true);
        $this->assertStringContainsString("12 000 so'm", $set(false)['warning'] ?? '');
        $rows = $this->adminJson('GET', '/system/feature-flags/stores', $this->superToken())->assertOk()->json('data.data');
        $this->assertSame([false, true], array_map(fn (array $row) => array_key_exists('warning', $row), $rows));

        \App\Models\DeliveryZone::create(['store_id' => $this->pilot->id, 'name' => 'Markaz', 'delivery_price' => 5000, 'min_order_amount' => 0,
            'polygon' => ['type' => 'Polygon', 'coordinates' => [[[69.26, 41.30], [69.30, 41.30], [69.30, 41.32], [69.26, 41.32], [69.26, 41.30]]]]]);
        $this->assertStringContainsString('hududlar', $set(false)['warning'] ?? '');

        // Both warnings at once: neither hides the other
        config(['partner.alerts.queue' => 'default']);
        Feature::for($this->pilot)->activate(Features::PARTNER_APP);
        $both = $set(false)['warning'];
        $this->assertStringContainsString('PARTNER_ALERTS_QUEUE=alerts', $both);
        $this->assertStringContainsString('hududlar', $both);
    }

    public function test_a_store_goes_back_to_the_defaults(): void
    {
        Feature::for($this->pilot)->activate(self::FLAG);
        $uri = "/system/feature-flags/stores/{$this->pilot->id}";
        $this->assertGuardedWrite('DELETE', $uri, ['reason' => 'Pilot tugadi']);

        $this->adminJson('DELETE', $uri, $this->superToken(), ['reason' => 'Pilot tugadi'])->assertOk()->assertJsonPath('data.flags.' . self::FLAG, ['active' => false, 'stored' => false]);
        $this->assertSame(0, DB::table('features')->count());
        $this->assertSame([self::FLAG], AuditLog::where('action', 'admin.system.feature_flags_reset')->sole()->payload_json['flags']);

        // Nothing stored: nothing to audit
        $this->adminJson('DELETE', $uri, $this->superToken(), ['reason' => 'Yana'])->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'admin.system.feature_flags_reset')->count());
    }
}
