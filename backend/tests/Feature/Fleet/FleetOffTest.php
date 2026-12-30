<?php

namespace Tests\Feature\Fleet;

use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\Enums\FleetOffer;
use App\Domain\Fleet\Models\FleetAssignment;
use App\Enums\OrderStatus;
use App\Services\Admin\Stores\StoreProvisioner;
use App\Services\Auth\StaffPhoneLoginService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** FLEET_ENABLED off, the default: the routes are not there, nobody is asked, and a store's own courier works as before. */
class FleetOffTest extends TestCase
{
    use FleetFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFleet();
    }

    public function test_off_is_the_default(): void
    {
        $this->assertFalse((require config_path('fleet.php'))['enabled']);
    }

    /** 404 for everybody, signed in or not: before the token is looked at. */
    public function test_off_the_routes_are_not_there(): void
    {
        config(['fleet.enabled' => false]);
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (!str_starts_with($route->uri(), 'api/v1/fleet/')) {
                continue;
            }
            foreach ([$this->rizqimPhone['token'], $this->courier->createToken('t')->plainTextToken, null] as $token) {
                $this->app['auth']->forgetGuards();
                $this->flushHeaders();
                $this->json($route->methods()[0], '/' . str_replace('{uuid}', (string) Str::uuid(), $route->uri()), [], array_filter(['Authorization' => $token !== null ? "Bearer {$token}" : null]))
                    ->assertNotFound()->assertJsonPath('data.reason', 'not_found');
            }
        }
        $this->app['auth']->forgetGuards();
        $this->withToken($this->rizqimPhone['token'])->postJson('/api/v1/auth/logout')->assertStatus(401);
    }

    public function test_off_nobody_is_asked(): void
    {
        $this->work()->assertOk();
        config(['fleet.enabled' => false]);
        $order = $this->rizqimOrder();
        $this->assertSame(FleetOffer::ORDER_REFUSED, $this->offer($order));
        $this->assertSame([null, 0], [$this->deliveryOf($order), FleetAssignment::query()->count()]);
    }

    /** The whole way of a store's own courier asks the platform's tables nothing, on or off. */
    public function test_a_stores_own_courier_is_as_before(): void
    {
        $asked = [];
        DB::listen(function ($query) use (&$asked) {
            if (preg_match('/fleet_(couriers|shifts|assignments|ops)/', $query->sql) === 1) {
                $asked[] = $query->sql;
            }
        });
        config(['fleet.enabled' => false]);
        app(StaffPhoneLoginService::class)->vouch($this->courier, '+998931234567');
        $phone = $this->phone($this->courier->refresh());
        $this->startShift($phone)->assertOk();
        $off = $this->brought($phone);
        $answer = $this->api($phone, 'GET', "deliveries/{$off->uuid}")->assertOk()->json('data');
        $this->api($phone, 'POST', 'shift/end')->assertOk();
        $this->assertSame([], $asked);
        $this->assertArrayNotHasKey('store', $answer);

        config(['fleet.enabled' => true]);
        $this->startShift($phone)->assertOk();
        // Of the platform only: is this person on shift there
        $this->assertCount(1, $asked, implode("\n", $asked));
        $on = $this->brought($phone);
        $same = $this->api($phone, 'GET', "deliveries/{$on->uuid}")->assertOk()->json('data');
        $this->assertSame(array_keys($answer), array_keys($same));
        $this->assertSame(['delivered', 'own', $this->events($off)], [$on->state->value, $on->courier_kind->value, $this->events($on)]);
        $this->assertCount(1, $asked, implode("\n", $asked));
        $this->assertSame(0, FleetAssignment::query()->count());
    }

    /** @param array{device: \App\Models\Device, token: string, user: \App\Models\User} $phone */
    private function brought(array $phone): Delivery
    {
        $delivery = $this->bring($phone, $this->assigned(), 'at_customer');
        $this->assertSame('applied', $this->act($phone, 'delivered', $delivery)['status']);

        return $delivery->refresh();
    }

    /** What a store reads of its orders says nothing of who brings them, on or off (2C shows it). */
    public function test_the_orders_a_store_reads_have_no_new_field(): void
    {
        $order = $this->rizqimOrder(OrderStatus::READY);
        $this->assertArrayNotHasKey('delivery_by', $order->toArray());
        $this->assertStringNotContainsString('delivery_by', (string) $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/orders')->assertOk()->getContent());
    }

    /** The accounts stay when the switch goes off: a store may still take on a person under the same phone. */
    public function test_off_the_phone_of_a_rizqim_courier_is_free_for_a_store(): void
    {
        config(['fleet.enabled' => false]);
        $this->assertFalse(StoreProvisioner::phoneTaken((string) $this->rizqim->phone));
        app(StaffPhoneLoginService::class)->vouch($this->owner, '+998931234567');
        $this->assertTrue(StoreProvisioner::phoneTaken('+998931234567'));
    }

    public function test_the_clock_runs_only_when_on(): void
    {
        $entry = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'fleet:tick'));
        $this->assertNotNull($entry);
        $this->assertTrue($entry->filtersPass($this->app));
        config(['fleet.enabled' => false]);
        $this->assertFalse($entry->filtersPass($this->app));
    }
}
