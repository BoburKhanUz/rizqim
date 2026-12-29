<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Notify\StaffNotices;
use App\Enums\UserRole;
use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Courier\Cash\FoodFixtures;
use Tests\TestCase;

/**
 * Phase 7, K3-F2: where the numbered foods (K2-FM2: `food_no`, `food_gone_at`, `cash_held_by`) meet the map and the silence of K3. Food
 * is with a courier whose order it is not, or not any more; an order was given on, or its food written off: whose door may a customer
 * not see, and whose shift does not end.
 *
 * X is the neighbour's order, the one everything happens to; Y is the customer's, who looks at the map.
 */
class HeldFoodTrackingTest extends TestCase
{
    use DispatchMessageFixtures;
    use FoodFixtures;
    use RefreshDatabase;
    use TrackingFixtures;

    private const DOOR = [41.35, 69.35];

    private User $neighbour;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCash('1000000');
        $this->gps();
        $this->neighbour = User::factory()->create(['role' => UserRole::CUSTOMER]);
    }

    /** X with $phone's courier, on the way. @param array{}|array{float, float} $door */
    private function x(array $phone, array $door = self::DOOR): Delivery
    {
        return $this->away($phone, ['user_id' => $this->neighbour->id, 'shipping_address' => ['address' => 'Sergeli 1'] + ($door === [] ? [] : ['latitude' => $door[0], 'longitude' => $door[1]])]);
    }

    private function y(array $phone): Delivery
    {
        $this->travel(5)->seconds();

        return $this->away($phone, ['shipping_address' => ['address' => 'Amir Temur 1', 'latitude' => 41.311, 'longitude' => 69.2405]]);
    }

    /** The phone says where it is, after the time the way there takes (a jump is no way). */
    private function here(array $phone, float $lat, float $lng): void
    {
        $this->travel(20)->minutes();
        $this->locate($this->ingest($phone['user']), [$this->at($lat, $lng)])->assertOk();
    }

    /** @return array{0: string, 1: bool} the state of the order for its customer, and whether the courier's place is shown */
    private function sees(Delivery $delivery): array
    {
        $this->app['auth']->forgetGuards();
        $order = $delivery->order->refresh();
        $answer = $this->actingAs($order->user, 'sanctum')->getJson("/api/v1/orders/{$order->uuid}/tracking")->assertOk();

        return [$answer->json('data.state'), $answer->json('data.position') !== null];
    }

    /** Y's customer sees $phone's courier on the road, and not at X's door. */
    private function assertOnlyTheRoad(array $phone, Delivery $y, string $why): void
    {
        $this->here($phone, ...self::DOOR);
        $this->assertFalse($this->sees($y)[1], "{$why}: at the neighbour's door");
        $this->here($phone, 41.28433, 69.20518);
        $this->assertSame(['delivering', true], $this->sees($y), "{$why}: on the road");
    }

    /** Hours without a word of the phones of $silent. @return list<string> the couriers whose shift is still open */
    private function hoursOfSilence(array ...$silent): array
    {
        foreach ($silent as $phone) {
            $this->here($phone, 41.28433, 69.20518);
        }
        foreach (range(1, 40) as $_) {
            $this->travel(60)->seconds();
            // Somebody gets through: it is their silence, not ours
            Device::query()->updateOrCreate(['uuid' => '0b7f2c1e-55b1-4b0e-9d6c-3a1f6f0d7a12'], ['store_id' => $this->store->id, 'type' => 'pos', 'name' => 'Kassa', 'last_seen_at' => now()]);
            $this->artisan('courier:signals-sweep')->assertSuccessful();
        }

        return array_values(array_filter(array_map(fn (array $phone) => $this->shiftOf($phone['user'])->isOpen() ? ($phone === $this->phone ? 'first' : 'second') : null, $silent)));
    }

    /** B's food stays with B: A found the one written off, and the customer has it. */
    private function leftWithTheSecond(): Delivery
    {
        $x = $this->x($this->phone);
        $this->lose($this->phone, $x);
        $this->giveTo($this->second, $x);
        $this->take($this->theirs, $x);
        $this->travel(2)->seconds();
        $this->act($this->phone, 'delivered', $x, [], null, true);
        $this->decide($x, 'mark_delivered', $this->courier)->assertOk();
        $this->assertTrue($x->refresh()->isLeftWith($this->second->id));

        return $x;
    }

    // --- the map

    /** The courier said "it is back" long ago, the staff have not looked yet: that food is in no bag, and X's door on no way. */
    public function test_food_that_was_back_before_the_pickup_hides_nothing(): void
    {
        $x = $this->x($this->phone, []);
        $this->applied($this->phone, 'arrived', $x);
        $this->travel(601)->seconds();
        $this->applied($this->phone, 'failed', $x, ['reason' => 'absent']);
        $this->travel(1201)->seconds();
        $this->applied($this->phone, 'returned', $x);
        $this->assertSame($this->courier->id, $x->refresh()->cash_held_by, 'theirs on paper until the staff have it');
        $y = $this->y($this->phone);
        $this->here($this->phone, 41.28433, 69.20518);
        $this->assertSame(['delivering', true], $this->sees($y));
    }

    /** Brought back while Y was in the bag: X was of this way, and nobody knows where its door is. */
    public function test_food_that_came_back_on_this_way_counts(): void
    {
        $x = $this->x($this->phone, []);
        $y = $this->y($this->phone);
        $this->applied($this->phone, 'arrived', $x);
        $this->travel(601)->seconds();
        $this->applied($this->phone, 'failed', $x, ['reason' => 'absent']);
        $this->travel(1201)->seconds();
        $this->applied($this->phone, 'returned', $x);
        $this->here($this->phone, 41.28433, 69.20518);
        $this->assertSame(['delivering', false], $this->sees($y));
    }

    public function test_an_order_delivered_with_another_couriers_food_is_a_door_of_whoever_holds_theirs(): void
    {
        $this->leftWithTheSecond();
        $y = $this->y($this->theirs);
        $this->assertOnlyTheRoad($this->theirs, $y, 'the food is in their bag');
    }

    public function test_a_hand_over_that_is_not_confirmed_is_a_door_of_both(): void
    {
        $x = $this->x($this->phone);
        $first = $this->y($this->phone);
        $second = $this->y($this->theirs);
        $this->giveTo($this->second, $x);
        $this->assertSame([true, $this->courier->id], [$x->refresh()->handover_pending, $x->cash_held_by]);
        $this->assertOnlyTheRoad($this->phone, $first, 'the food is in the bag');
        $this->assertOnlyTheRoad($this->theirs, $second, 'the order is theirs');
        $this->assertSame(['waiting', false], $this->sees($x));
    }

    /** The other courier came for it to the very door: the one who gave it is at that door yet. */
    public function test_an_order_given_on_during_the_way_stays_a_door_of_that_way(): void
    {
        $x = $this->x($this->phone);
        $y = $this->y($this->phone);
        $this->giveTo($this->second, $x);
        $this->take($this->theirs, $x);
        $this->assertSame($this->second->id, $x->refresh()->cash_held_by);
        $this->assertOnlyTheRoad($this->phone, $y, 'given on');
        // The way after it is another one: X was somebody else's before it began
        $this->applied($this->phone, 'delivered', $y);
        $next = $this->y($this->phone);
        $this->here($this->phone, ...self::DOOR);
        $this->assertSame(['delivering', true], $this->sees($next));
    }

    public function test_an_order_whose_food_was_lost_on_the_way_and_that_went_to_somebody_else_stays_a_door_of_it(): void
    {
        $x = $this->x($this->phone);
        $y = $this->y($this->phone);
        $this->lose($this->phone, $x);
        $this->assertOnlyTheRoad($this->phone, $y, 'lost');
        $this->giveTo($this->second, $x);
        $this->assertNull($x->refresh()->cash_held_by);
        $this->assertOnlyTheRoad($this->phone, $y, 'lost and given on');
    }

    /** Given again to the one who lost it: nothing to follow until they say that they have food, and their door all the same. */
    public function test_an_order_given_again_to_who_lost_its_food(): void
    {
        $x = $this->x($this->phone);
        $y = $this->y($this->phone);
        $this->lose($this->phone, $x);
        $this->giveTo($this->courier, $x);
        $this->assertSame([true, null, $this->courier->id], [$x->refresh()->handover_pending, $x->cash_held_by, $x->courier_id]);
        $this->assertOnlyTheRoad($this->phone, $y, 'theirs again');
        $this->assertSame(['waiting', false], $this->sees($x));
        $this->take($this->phone, $x);
        $this->here($this->phone, 41.28433, 69.20518);
        $this->assertNotSame('waiting', $this->sees($x)[0]);
        $this->assertSame(['first'], $this->hoursOfSilence($this->phone));
    }

    // --- the silence

    public function test_food_left_with_a_courier_keeps_their_shift_until_they_bring_it_back(): void
    {
        $x = $this->leftWithTheSecond();
        // A has nothing any more
        $this->assertSame(['second'], $this->hoursOfSilence($this->phone, $this->theirs));
        $this->applied($this->theirs, 'returned', $x);
        $this->assertSame([], $this->hoursOfSilence($this->theirs));
    }

    /** The order goes on with B, who lost the first food and says nothing of another one; the food A took since is A's. */
    public function test_food_beside_an_order_that_goes_on_without_it_keeps_the_shift(): void
    {
        $x = $this->x($this->phone);
        $this->giveTo($this->second, $x);
        $this->take($this->theirs, $x);
        $this->lose($this->theirs, $x);
        $this->giveTo($this->courier, $x);
        $this->take($this->phone, $x);
        $this->giveTo($this->second, $x);
        $this->applied($this->theirs, 'arrived', $x);
        $this->assertSame([false, $this->courier->id, $this->second->id], [$x->refresh()->handover_pending, $x->cash_held_by, $x->courier_id]);
        $this->assertSame(['first', 'second'], $this->hoursOfSilence($this->phone, $this->theirs));
    }

    /** Written off, the food is in nobody's hands: the order holds whose it is now, not who lost it. */
    public function test_whoever_lost_the_food_of_an_order_given_on_has_nothing_in_hand(): void
    {
        $x = $this->x($this->phone);
        $this->lose($this->phone, $x);
        $this->giveTo($this->second, $x);
        $this->assertSame(['second'], $this->hoursOfSilence($this->phone, $this->theirs));
    }

    /** The staff read whose food it is: the notice says something for whoever only holds it. */
    public function test_the_notice_names_the_food_that_is_not_theirs_to_deliver(): void
    {
        $x = $this->leftWithTheSecond();
        $this->setUpMessages();
        $this->manager->update(['telegram_id' => '5001']);
        $this->forgetMessages();
        app(StaffNotices::class)->courierSilent((int) $this->shiftOf($this->second)->id);
        $said = $this->telegram('sendMessage', '5001');
        $this->assertCount(1, $said);
        $this->assertStringContainsString("Ovqati unda qolgan buyurtmalar: #{$x->order->short_code}.", $said[0]['text']);
        $this->assertStringNotContainsString("Yo'ldagi", $said[0]['text']);
        $this->assertNamesNoCustomer($x->order, $said);

        $this->forgetMessages();
        $this->applied($this->theirs, 'returned', $x);
        app(StaffNotices::class)->courierSilent((int) $this->shiftOf($this->second)->id);
        $this->assertSame([], $this->telegram('sendMessage', '5001'));
    }
}
