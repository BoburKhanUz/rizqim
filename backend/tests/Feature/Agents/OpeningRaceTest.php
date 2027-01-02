<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Opening\FinishTestOrder;
use App\Domain\Agents\Opening\OpeningTest;
use App\Enums\OrderStatus;
use App\Models\District;
use App\Models\IdempotencyKey;
use App\Models\Order;
use App\Models\Product;
use App\Models\Region;
use App\Models\StoreApplication;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AdminFixtures;
use Tests\Feature\Fleet\FleetRaces;
use Tests\TestCase;

/** Two taps at one moment, each on a connection of its own. */
class OpeningRaceTest extends TestCase
{
    use AdminFixtures;
    use AgentFixtures;
    use FleetRaces;
    use SentPlaces;

    private AgentPlace $place;

    private int $storeId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRaces(function () {
            Queue::fake([FinishTestOrder::class]);
            $this->prepareSentPlaces();
            $this->place = $this->approvedPlace($this->makeAgent());
            $this->storeId = $this->storeOf($this->place)->id;
        });
    }

    protected function tearDown(): void
    {
        if (isset($this->place)) {
            $people = User::query()->whereNull('store_id')->pluck('id')->all();
            $categories = Product::query()->where('store_id', $this->storeId)->pluck('category_id')->unique()->all();
            DB::table('agent_place_events')->delete();
            DB::table('agent_places')->delete();
            DB::table('agents')->delete();
            StoreApplication::query()->whereKey($this->place->application_id)->delete();
            IdempotencyKey::query()->delete();
            DB::table('personal_access_tokens')->delete();
            DB::table('features')->delete();
            $this->purgeStores([$this->storeId], $people);
            DB::table('categories')->whereIn('id', $categories)->delete();
            District::query()->whereKey($this->district->id)->delete();
            Region::query()->whereKey($this->region->id)->delete();
        }
        $this->tearDownRaces();
        parent::tearDown();
    }

    public function test_two_test_orders_at_one_moment(): void
    {
        $results = $this->race(2, fn () => $this->send(), $this->hold(...));
        sort($results);
        $this->assertSame(['test_running', 'waiting'], $results);
        $this->assertSame(1, Order::withTrashed()->where('store_id', $this->storeId)->count());
    }

    public function test_two_openings_at_one_moment(): void
    {
        $this->send();
        $this->moveOrder($this->staffOf($this->place, 'manager'), $this->order(), 'accepted')->assertOk();
        $this->place->refresh()->forceFill(['staff_trained_at' => now(), 'stand_photo_path' => 'agents/s.jpg', 'stand_photo_at' => now()])->save();
        $results = $this->race(2, fn () => (string) ($this->open()->json('data.reason') ?? $this->place->refresh()->step()->value), $this->hold(...));
        sort($results);
        $this->assertSame(['already_open', 'open'], $results);
        $this->assertSame(1, $this->place->events()->where('kind', 'opened')->count());
    }

    /** The staff say yes in the moment its time is up: it is passed and taken back, or refused to them; never left behind. */
    public function test_an_acceptance_and_the_end_of_the_waiting(): void
    {
        $this->send();
        $manager = $this->staffOf($this->place, 'manager');
        $order = $this->order();
        config(['agents.test_order_minutes' => 0]);
        $results = $this->race(2, function (int $i) use ($manager, $order) {
            if ($i === 0) {
                try {
                    app(OrderStatusService::class)->transition($order, OrderStatus::ACCEPTED, $manager);

                    return 'accepted';
                } catch (OrderTransitionException) {
                    return 'late';
                }
            }
            app(OpeningTest::class)->settle($this->place->id);

            return 'settled';
        }, fn () => Order::query()->whereKey($order->id)->lockForUpdate()->first());
        $this->assertSame('settled', $results[1]);
        $passed = $this->place->refresh()->test_passed_at !== null;
        $this->assertSame($results[0] === 'accepted', $passed, json_encode($results) ?: '');
        $this->assertSame(OrderStatus::CANCELED, $order->refresh()->status);
    }

    private function hold(): void
    {
        Agents::rows(fn () => AgentPlace::query()->whereKey($this->place->id)->lockForUpdate()->first());
    }

    private function send(): string
    {
        $answer = $this->agentJson($this->place->agent, 'POST', "places/{$this->place->uuid}/test-order");

        return (string) ($answer->json('data.reason') ?? $answer->json('data.state'));
    }

    private function open(): TestResponse
    {
        return $this->agentJson($this->place->agent, 'POST', "places/{$this->place->uuid}/open");
    }

    private function order(): Order
    {
        return Order::query()->findOrFail($this->place->refresh()->test_order_id);
    }
}
