<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentPlaceRelease;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PlatformRole;
use App\Enums\StoreApplicationStage;
use App\Enums\StoreStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AdminFixtures;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** The four checks, and the opening once they are all true. */
class OpenPlaceTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use RefreshDatabase;
    use SentPlaces;

    private const ALL = ['staff_trained', 'alarm', 'stand', 'test_order'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->prepareSentPlaces();
    }

    /** Stopped by the office before it was opened: it waits for its agent again, hidden as it was. */
    public function test_a_restaurant_stopped_before_its_opening_goes_back_to_waiting(): void
    {
        $place = $this->approvedPlace($this->makeAgent());
        $store = $this->storeOf($place);
        $token = $this->confirmedSession($this->makeMember(PlatformRole::SALES));
        $does = fn (string $what) => $this->adminJson('POST', "/stores/{$store->id}/{$what}", $token, ['reason' => 'Tekshiruv']);
        $does('suspend')->assertOk()->assertJsonPath('data.actions.activate', true);
        $this->act($place, 'checks', ['staff_trained' => true])->assertStatus(409)->assertJsonPath('data.reason', 'not_approved');

        // Not while the agents are off: then it is a restaurant as any other in the pipeline
        config(['agents.enabled' => false]);
        $does('activate')->assertStatus(422)->assertJsonPath('code', 'use_pipeline');
        $this->assertFalse($this->adminJson('GET', "/stores/{$store->id}", $token)->assertOk()->json('data.actions.activate'));
        config(['agents.enabled' => true]);

        $does('activate')->assertOk()->assertJsonPath('data.profile.status', 'pending')->assertJsonPath('data.profile.is_active', false)->assertJsonPath('data.actions.activate', false);
        $this->assertSame(StoreApplicationStage::TRAINING, $place->application->refresh()->stage);
        $this->act($place, 'checks', ['staff_trained' => true])->assertOk();
        // One that only waits is opened by nobody but the agent
        $does('activate')->assertStatus(422)->assertJsonPath('code', 'use_pipeline');
    }

    public function test_from_approved_to_open(): void
    {
        $agent = $this->makeAgent();
        $place = $this->approvedPlace($agent);
        $store = $this->storeOf($place);

        $refused = $this->act($place, 'open');
        AgentContract::assertAnswers('agents.open.422.checks_missing', $refused);
        $this->assertSame(self::ALL, $this->missing($refused));

        $ticked = $this->act($place, 'checks', ['staff_trained' => true]);
        AgentContract::assertAnswers('agents.checks', $ticked);
        $ticked->assertJsonPath('data.staff_trained', ['done' => true, 'at' => now()->toIso8601String()])->assertJsonPath('data.can_open', false)->assertJsonPath('data.alarm', ['done' => false, 'staff_name' => 'Dilnoza']);
        $this->act($place, 'checks', ['staff_trained' => false])->assertJsonPath('data.staff_trained', ['done' => false, 'at' => null]);
        $this->act($place, 'checks', [])->assertStatus(422);
        $this->act($place, 'checks', ['staff_trained' => true])->assertOk();
        $this->assertSame(['alarm', 'stand', 'test_order'], $this->missing($this->act($place, 'open')));

        // The alarm was heard on the phone of the one who works there, and not blocked since
        $phone = $this->phoneOf($place);
        $this->assertSame(['alarm', 'stand', 'test_order'], $this->missing($this->act($place, 'open')));
        $phone->forceFill(['alert_ready_at' => now()])->save();
        $this->assertSame(['stand', 'test_order'], $this->missing($this->act($place, 'open')));
        $phone->forceFill(['alert_blocked_at' => now()])->save();
        $this->assertSame(['alarm', 'stand', 'test_order'], $this->missing($this->act($place, 'open')));
        $phone->forceFill(['alert_blocked_at' => null])->save();

        $place->refresh()->forceFill(['stand_photo_path' => 'agents/s.jpg', 'stand_photo_at' => now()])->save();
        $this->passTest($place);
        $this->assertSame([StoreStatus::PENDING, false], [$store->refresh()->status, (bool) $store->is_active]);

        $opened = $this->act($place, 'open');
        AgentContract::assertAnswers('agents.open', $opened);
        $opened->assertJsonPath('data.step', 'open');
        $this->assertSame([StoreStatus::ACTIVE, true], [$store->refresh()->status, (bool) $store->is_active]);
        $application = $place->application()->firstOrFail();
        $this->assertSame([AgentPlaceStep::OPEN, StoreApplicationStage::ACTIVE], [$place->refresh()->step(), $application->stage]);
        $this->assertSame(['approved', 'test_passed', 'opened'], $place->events()->pluck('kind')->map(fn ($kind) => $kind->value)->all());
        $audit = AuditLog::query()->where('action', 'agents.place_opened')->sole();
        $this->assertSame([$store->id, $agent->user_id], [(int) $audit->store_id, (int) $audit->user_id]);

        // Once: no second opening, and nothing of the way before it is open again
        foreach (['open' => [], 'test-order' => [], 'checks' => ['staff_trained' => false]] as $path => $body) {
            $this->act($place, $path, $body)->assertStatus(409)->assertJsonPath('data.reason', 'already_open');
        }
        AgentContract::assertAnswers('agents.open.409.already_open', $this->act($place, 'open'));
        $this->assertSame(1, $place->events()->where('kind', 'opened')->count());
    }

    /** Nobody has the app: they work in Telegram, and that the test order was taken on there shows it reaches them. */
    public function test_a_restaurant_that_works_in_telegram(): void
    {
        $place = $this->readyPlace(alarm: false);
        $this->act($place, 'open')->assertOk()->assertJsonPath('data.step', 'open');

        // With the app on a phone it has to ring there
        $place = $this->readyPlace(alarm: false);
        $this->phoneOf($place);
        $this->assertSame(['alarm'], $this->missing($this->act($place, 'open')));
    }

    public function test_who_cannot_open(): void
    {
        $agent = $this->makeAgent();
        $ready = $this->readyPlace($agent);
        // Somebody else's, one not approved, one given up
        $this->agentJson($this->makeAgent(), 'POST', "places/{$ready->uuid}/open")->assertNotFound();
        $this->act($this->sentPlace($agent), 'open')->assertStatus(409)->assertJsonPath('data.reason', 'not_approved');
        AgentContract::assertAnswers('agents.checks.409.not_approved', $this->act($this->sentPlace($agent), 'checks', ['staff_trained' => true]));
        $this->act($this->sentPlace($agent, ['released_at' => now(), 'release_reason' => AgentPlaceRelease::OFFICE]), 'open')->assertStatus(409)->assertJsonPath('data.reason', 'not_approved');

        // The office has stopped the restaurant, or rejected the application, after all the checks
        $store = $this->storeOf($ready);
        $store->forceFill(['status' => StoreStatus::SUSPENDED])->save();
        $this->act($ready, 'open')->assertStatus(409)->assertJsonPath('data.reason', 'not_approved');
        $this->assertSame([StoreStatus::SUSPENDED, false], [$store->refresh()->status, (bool) $store->is_active]);
        $store->forceFill(['status' => StoreStatus::PENDING])->save();

        config(['agents.enabled' => false]);
        foreach (['open', 'test-order', 'checks'] as $path) {
            $this->act($ready, $path, ['staff_trained' => true])->assertNotFound();
        }
        $this->assertSame(StoreStatus::PENDING, $store->refresh()->status);
    }

    /** Opened for cash alone; the owner turns Click on later, where the settings are, and customers pay by it. */
    public function test_the_owner_turns_click_and_payme_on_later(): void
    {
        config(['services.click.merchant_id' => '111', 'services.click.service_id' => '222', 'services.payme.merchant_id' => 'aaa']);
        $place = $this->readyPlace();
        $this->act($place, 'open')->assertOk();
        $store = $this->storeOf($place);
        $owner = $this->staffOf($place);
        $this->order($store, 'click')->assertStatus(400);

        $settings = $this->panel($owner, 'GET')->assertOk()->json('data');
        $this->assertSame([['cash', 'click', 'payme'], false], [array_values(array_intersect(['cash', 'click', 'payme'], $settings['allowed_methods'])), $settings['payment_settings']['click']['enabled']]);
        $sent = ['is_open' => true, 'payment_settings' => array_replace_recursive($settings['payment_settings'], ['click' => ['enabled' => true], 'payme' => ['enabled' => true]])];
        $this->panel($owner, 'POST', $sent)->assertOk();

        $store->refresh();
        $this->assertSame([true, true, true], array_map(fn (string $method) => $store->payment_settings[$method]['enabled'], ['cash', 'click', 'payme']));
        $this->assertSame(['platform_account', false], [$store->payment_account_type, $store->collectsOwnPayments('click')]);
        foreach (['click', 'payme', 'cash'] as $method) {
            $this->order($store, $method)->assertSuccessful();
            $this->assertEquals([$method, OrderStatus::NEW, PaymentStatus::PENDING], array_values(Order::query()->where('store_id', $store->id)->latest('id')->firstOrFail()->only('payment_method', 'status', 'payment_status')));
        }
    }

    private function readyPlace(?Agent $agent = null, bool $alarm = true): AgentPlace
    {
        $place = $this->approvedPlace($agent ?? $this->makeAgent());
        $place->forceFill(['staff_trained_at' => now(), 'stand_photo_path' => 'agents/s.jpg', 'stand_photo_at' => now()])->save();
        if ($alarm) {
            $this->phoneOf($place)->forceFill(['alert_ready_at' => now()])->save();
        }
        $this->passTest($place);

        return $place;
    }

    private function passTest(AgentPlace $place): void
    {
        $this->act($place, 'test-order')->assertOk();
        $this->moveOrder($this->staffOf($place, 'manager'), Order::query()->findOrFail($place->refresh()->test_order_id), 'accepted')->assertOk();
        $this->assertNotNull($place->refresh()->test_passed_at);
    }

    private function phoneOf(AgentPlace $place): Device
    {
        $manager = $this->staffOf($place, 'manager');

        return Device::create(['user_id' => $manager->id, 'store_id' => $manager->store_id, 'type' => DeviceType::PARTNER_MOBILE, 'name' => 'Telefon', 'platform' => 'android', 'push_token' => "fcm-{$manager->id}"])->refresh();
    }

    private function act(AgentPlace $place, string $path, array $body = []): TestResponse
    {
        return $this->agentJson($place->agent, 'POST', "places/{$place->uuid}/{$path}", $body);
    }

    /** @return list<string> */
    private function missing(TestResponse $answer): array
    {
        return array_column($answer->assertStatus(422)->json('data.missing'), 'key');
    }

    private function panel(User $owner, string $method, array $body = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->withToken($owner->createToken('panel')->plainTextToken)->json($method, '/api/v1/owner/settings', $body);
    }

    private function order(Store $store, string $method): TestResponse
    {
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $dish = ProductVariant::query()->whereRelation('product', 'store_id', $store->id)->firstOrFail();
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->withToken($customer->createToken('x')->plainTextToken)->postJson('/api/v1/orders', [
            'store_id' => $store->id, 'branch_id' => Branch::query()->where('store_id', $store->id)->value('id'), 'type' => 'pickup', 'payment_method' => $method,
            'items' => [['variant_id' => $dish->uuid, 'quantity' => 1]],
        ]);
    }
}
