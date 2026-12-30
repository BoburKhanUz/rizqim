<?php

namespace Tests\Feature\SelfDelivery;

use App\Enums\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\TestCase;

/** Delivery stage 1 (4.4): `delivery_by` is `delivery_enabled` in words; both are answered and either is understood. */
class DeliveryBySettingTest extends TestCase
{
    use OrderLifecycleFixtures;
    use RefreshDatabase;
    use SelfDeliveryFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    private function save(array $settings): TestResponse
    {
        $this->owner->unsetRelation('store');

        return $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/owner/settings', ['is_open' => true, 'payment_settings' => $settings + ['pickup_enabled' => true]]);
    }

    private function settings(): array
    {
        $this->owner->unsetRelation('store');

        return $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/owner/settings')->assertOk()->json('data.payment_settings');
    }

    public function test_either_word_changes_the_one_switch(): void
    {
        $this->selfDelivery();
        $now = fn () => array_intersect_key($this->settings(), ['delivery_by' => 1, 'delivery_enabled' => 1]);
        $this->assertEquals(['delivery_by' => 'store', 'delivery_enabled' => true], $now());

        $this->save(['delivery_by' => 'none'])->assertOk();
        $this->assertEquals(['delivery_by' => 'none', 'delivery_enabled' => false], $now());
        $this->assertArrayNotHasKey('delivery_by', $this->store->fresh()->payment_settings);
        $this->save(['delivery_by' => 'store'])->assertOk();
        $this->assertEquals(['delivery_by' => 'store', 'delivery_enabled' => true], $now());

        // A client of before: its own switch, and the whole form back with the word it does not know
        $this->save(['delivery_enabled' => false])->assertOk();
        $this->assertEquals(['delivery_by' => 'none', 'delivery_enabled' => false], $now());
        $this->save(['delivery_enabled' => true, 'delivery_by' => 'none'])->assertOk();
        $this->assertEquals(['delivery_by' => 'store', 'delivery_enabled' => true], $now());
        // A new one that sends the old switch back beside its word
        $this->save(['delivery_enabled' => true, 'delivery_by' => 'none'])->assertOk();
        $this->assertEquals(['delivery_by' => 'none', 'delivery_enabled' => false], $now());
        $this->save([])->assertOk();
        $this->assertEquals(['delivery_by' => 'none', 'delivery_enabled' => false], $now());

        // Out: orders in hand are not touched, and may still be carried
        $order = $this->makeOrder(OrderStatus::READY);
        $this->press($order, $this->manager)->assertOk();
    }

    public function test_rizqim_cannot_be_chosen_yet(): void
    {
        $this->selfDelivery();
        $this->save(['delivery_by' => 'rizqim'])->assertStatus(422)
            ->assertJsonPath('errors', ['payment_settings.delivery_by' => ["RIZQIM kuryerlari hali ishlamayapti: hozircha buni tanlab bo'lmaydi."]]);
        $this->save(['delivery_by' => 'taxi'])->assertStatus(422);
        $this->assertTrue($this->store->fresh()->payment_settings['delivery_enabled']);
    }

    public function test_without_the_flag_there_is_no_such_word(): void
    {
        $this->assertArrayNotHasKey('delivery_by', $this->settings());
        $this->save(['delivery_by' => 'none', 'delivery_enabled' => true])->assertOk();
        $this->save(['delivery_by' => 'rizqim'])->assertOk();
        $this->assertTrue($this->store->fresh()->payment_settings['delivery_enabled']);
        $this->assertArrayNotHasKey('delivery_by', $this->store->fresh()->payment_settings);
    }
}
