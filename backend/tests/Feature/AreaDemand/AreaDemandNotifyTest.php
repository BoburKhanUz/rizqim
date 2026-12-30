<?php

namespace Tests\Feature\AreaDemand;

use App\Domain\AreaDemand\AreaDemandServiceProvider;
use App\Enums\NotificationChannel;
use App\Enums\NotificationType;
use App\Jobs\NotifyAreaDemand;
use App\Models\AreaDemandRequest;
use App\Models\Branch;
use App\Models\DeliveryZone;
use App\Models\NotificationPreference;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Marketplace\MarketplaceFixtures;
use Tests\TestCase;

/**
 * Wave X7: when a store's delivery area starts covering a stored request, the customer gets one Telegram message and
 * the request is fulfilled; a request the area does not reach stays open; a customer who switched the bot's messages
 * off (or is blocked) is not written to.
 */
class AreaDemandNotifyTest extends TestCase
{
    use RefreshDatabase;
    use MarketplaceFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.telegram.bot_token' => '123456:area-demand-token',
            'services.telegram.webapp_url' => 'https://app.rizqim.test',
        ]);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => true])]);
    }

    private function customer(string $telegramId, string $phone): User
    {
        $user = User::create(['name' => 'Mijoz', 'phone' => $phone, 'password' => bcrypt('x')]);
        $user->forceFill(['telegram_id' => $telegramId])->save();

        return $user;
    }

    private function ask(User $user, float $lat, float $lng): AreaDemandRequest
    {
        return AreaDemandRequest::create(['user_id' => $user->id, 'lat' => $lat, 'lng' => $lng, 'status' => 'open']);
    }

    /** @return list<array<string, mixed>> */
    private function sent(): array
    {
        return Http::recorded(fn ($request) => str_ends_with($request->url(), '/sendMessage'))
            ->map(fn ($pair) => $pair[0]->data())->values()->all();
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    private function markup(array $message): array
    {
        $markup = $message['reply_markup'];

        return is_string($markup) ? json_decode($markup, true) : $markup;
    }

    public function test_a_new_branch_that_covers_a_request_tells_the_customer_once(): void
    {
        $inside = $this->ask($this->customer('7001', '+998901110081'), 40.800, 72.300);
        $outside = $this->ask($this->customer('7002', '+998901110082'), 40.900, 72.600);

        $store = $this->marketStore('Andijon kabob', 40.7900, 72.3100, 3);

        $messages = $this->sent();
        $this->assertCount(1, $messages);
        $this->assertSame('7001', (string) $messages[0]['chat_id']);
        $this->assertStringContainsString("Hududingizda yangi restoran ochildi: Andijon kabob. Buyurtma berish uchun bosing.", $messages[0]['text']);
        $this->assertSame('https://app.rizqim.test/store/'.$store->uuid, $this->markup($messages[0])['inline_keyboard'][0][0]['web_app']['url']);

        $inside->refresh();
        $this->assertSame('fulfilled', $inside->status);
        $this->assertNotNull($inside->notified_at);
        $this->assertNotNull($inside->closed_at);
        $this->assertSame('open', $outside->refresh()->status);

        // Running it again, and saving the branch again, sends nothing more
        NotifyAreaDemand::dispatchSync($store->id);
        Branch::where('store_id', $store->id)->firstOrFail()->update(['radius_km' => 4]);
        $this->assertCount(1, $this->sent());
    }

    public function test_a_wider_radius_a_moved_branch_and_a_store_going_live_are_noticed(): void
    {
        $radius = $this->ask($this->customer('7003', '+998901110083'), 40.800, 72.300);
        $store = $this->marketStore('Kichik doira', 40.7900, 72.3100, 0.5);
        $this->assertSame('open', $radius->refresh()->status);
        Branch::where('store_id', $store->id)->firstOrFail()->update(['radius_km' => 5]);
        $this->assertSame('fulfilled', $radius->refresh()->status);

        $live = $this->ask($this->customer('7004', '+998901110084'), 41.500, 70.000);
        $hidden = $this->marketStore('Hali ochilmagan', 41.5000, 70.0100, 3, ['is_active' => false]);
        $this->assertSame('open', $live->refresh()->status);
        Store::findOrFail($hidden->id)->update(['is_active' => true]);
        $this->assertSame('fulfilled', $live->refresh()->status);

        $this->assertCount(2, $this->sent());
    }

    public function test_a_store_that_left_its_zones_for_the_kilometre_covers_its_radius(): void
    {
        $user = $this->customer('5050', '+998901110055');
        $request = $this->ask($user, 40.783, 72.344);
        $store = $this->marketStore('Km osh', 40.784, 72.345, 0.05);
        DeliveryZone::create(['store_id' => $store->id, 'name' => 'Uzoqda', 'polygon' => $this->box(72.60, 41.10, 72.65, 41.15), 'delivery_price' => 5000, 'min_order_amount' => 0]);
        $branch = Branch::where('store_id', $store->id)->firstOrFail();
        $branch->update(['radius_km' => 5]);
        $this->assertSame('open', $request->fresh()->status, 'outside every zone');

        \Laravel\Pennant\Feature::for($store)->activate(\App\Features\Features::DELIVERY_BY_DISTANCE);
        $numbers = ['base_fee' => '8000.00', 'included_km' => '2.0', 'per_km_fee' => '1500.00', 'max_fee' => '30000.00'];
        app(\App\Domain\Delivery\DeliveryPricingSettings::class)->save($store, \App\Domain\Delivery\DeliveryPricingMode::DISTANCE, [['branch' => $branch, 'numbers' => $numbers]]);
        $this->assertSame('fulfilled', $request->fresh()->status);
    }

    public function test_in_a_store_with_zones_a_branch_switched_off_still_counts(): void
    {
        $request = $this->ask($this->customer('5052', '+998901110057'), 40.783, 72.344);
        $store = $this->marketStore('Zonali osh', 40.784, 72.345, 5);
        Branch::where('store_id', $store->id)->firstOrFail()->update(['status' => 'inactive']);
        Branch::create(['store_id' => $store->id, 'name' => 'Uzoqdagi', 'latitude' => 41.0, 'longitude' => 72.345, 'radius_km' => 5, 'status' => 'active']);
        $this->assertSame('fulfilled', $request->fresh()->status, 'the branch as it was opened');
        $request->fresh()->update(['status' => 'open']);
        \App\Models\DeliveryZone::create(['store_id' => $store->id, 'name' => 'Markaz', 'delivery_price' => 5000, 'min_order_amount' => 0,
            'polygon' => ['type' => 'Polygon', 'coordinates' => [[[72.33, 40.77], [72.36, 40.77], [72.36, 40.80], [72.33, 40.80], [72.33, 40.77]]]]]);
        $this->assertSame('fulfilled', $request->fresh()->status);
    }

    public function test_a_branch_switched_off_covers_nobody_and_a_paused_one_does(): void
    {
        $request = $this->ask($this->customer('5051', '+998901110056'), 40.783, 72.344);
        $store = $this->marketStore('Yopiq osh', 41.5, 60.5, 5);
        $branch = Branch::where('store_id', $store->id)->firstOrFail();
        $second = Branch::create(['store_id' => $store->id, 'name' => 'Ikkinchi', 'latitude' => 40.784, 'longitude' => 72.345, 'radius_km' => 5, 'status' => 'inactive']);
        $second->update(['radius_km' => 6]);
        $second->update(['status' => 'active', 'is_active' => false]);
        $branch->update(['radius_km' => 6]);
        $this->artisan('area-demand:sweep')->assertSuccessful();
        $this->assertSame(['open', []], [$request->fresh()->status, $this->sent()]);
        $second->update(['status' => 'temporarily_closed', 'is_active' => true]);
        $this->assertSame('fulfilled', $request->fresh()->status);
    }

    public function test_a_store_with_zones_covers_only_what_its_zones_contain(): void
    {
        $request = $this->ask($this->customer('7009', '+998901110089'), 40.800, 72.300);
        $store = $this->marketStore('Zonali', 40.7900, 72.3100, 0.1);
        // A zone north of the point; then the branch radius grows to reach it: inside the circle, outside every zone
        $zone = DeliveryZone::create([
            'store_id' => $store->id, 'name' => 'Shimol', 'delivery_price' => 5000, 'min_order_amount' => 0,
            'polygon' => $this->box(72.25, 40.85, 72.40, 40.95),
        ]);
        Branch::where('store_id', $store->id)->firstOrFail()->update(['radius_km' => 5]);
        $this->artisan('area-demand:sweep')->assertSuccessful();
        $this->assertSame('open', $request->refresh()->status);
        $this->assertSame([], $this->sent());

        // The zone is redrawn over the point
        $zone->update(['polygon' => $this->box(72.25, 40.75, 72.40, 40.95)]);

        $this->assertSame('fulfilled', $request->refresh()->status);
        $this->assertCount(1, $this->sent());
    }

    /** @return array{type: string, coordinates: list<mixed>} */
    private function box(float $minLng, float $minLat, float $maxLng, float $maxLat): array
    {
        return ['type' => 'Polygon', 'coordinates' => [[[$minLng, $minLat], [$maxLng, $minLat], [$maxLng, $maxLat], [$minLng, $maxLat], [$minLng, $minLat]]]];
    }

    public function test_an_opted_out_or_blocked_customer_is_not_written_to(): void
    {
        $optedOut = $this->customer('7005', '+998901110085');
        NotificationPreference::create([
            'user_id' => $optedOut->id, 'type' => NotificationType::ORDER_UPDATES->value,
            'channel' => NotificationChannel::TELEGRAM->value, 'enabled' => false,
        ]);
        $blocked = $this->customer('7006', '+998901110086');
        $blocked->forceFill(['blocked_at' => now()])->save();
        $first = $this->ask($optedOut, 40.800, 72.300);
        $second = $this->ask($blocked, 40.801, 72.301);

        $this->marketStore('Andijon kabob', 40.7900, 72.3100, 3);

        $this->assertSame([], $this->sent());
        // The area is served now, so the request is closed; nobody was told
        foreach ([$first, $second] as $request) {
            $this->assertSame('fulfilled', $request->refresh()->status);
            $this->assertNull($request->notified_at);
        }
    }

    public function test_the_job_is_queued_after_commit_only_when_someone_waits_and_the_sweep_catches_the_rest(): void
    {
        Queue::fake([NotifyAreaDemand::class]);
        $this->marketStore('Hech kim kutmaydi', 41.0, 69.0, 3);
        Queue::assertNotPushed(NotifyAreaDemand::class);

        $request = $this->ask($this->customer('7007', '+998901110087'), 40.800, 72.300);
        $store = $this->marketStore('Andijon kabob', 40.7900, 72.3100, 3);
        Queue::assertPushed(NotifyAreaDemand::class, fn (NotifyAreaDemand $job) => $job->storeId === $store->id);
        // The job never ran (a lost queue, a bulk update without model events): the nightly sweep finds the request
        $this->assertSame('open', $request->refresh()->status);

        $this->artisan('area-demand:sweep')->assertSuccessful();

        $this->assertSame('fulfilled', $request->refresh()->status);
        $this->assertCount(1, $this->sent());
        $this->artisan('area-demand:sweep')->assertSuccessful();
        $this->assertCount(1, $this->sent());
    }

    public function test_the_hooks_run_no_query_and_a_lost_flag_comes_back_with_the_sweep(): void
    {
        Queue::fake([NotifyAreaDemand::class]);
        $this->ask($this->customer('7010', '+998901110090'), 40.800, 72.300);
        $store = $this->marketStore('Uzoqda', 41.0, 69.0, 3);
        Queue::assertPushed(NotifyAreaDemand::class, 1);

        // The hook reads a cache flag, never the table: nothing of it shows in another endpoint's queries. One job
        // per store waits in the queue however often the branch is saved
        $branch = Branch::where('store_id', $store->id)->firstOrFail();
        $tables = $this->tablesRead(fn () => $branch->update(['radius_km' => 4]));
        $this->assertNotContains('area_demand_requests', $tables);
        Queue::assertPushed(NotifyAreaDemand::class, 1);

        // A flushed cache: the hooks stay quiet until the sweep restores the flag from the table
        Cache::forget(AreaDemandServiceProvider::WAITING);
        $other = $this->marketStore('Yana uzoqda', 41.2, 69.2, 3);
        Queue::assertPushed(NotifyAreaDemand::class, 1);
        $this->artisan('area-demand:sweep')->assertSuccessful();
        Branch::where('store_id', $other->id)->firstOrFail()->update(['radius_km' => 6]);
        Queue::assertPushed(NotifyAreaDemand::class, fn (NotifyAreaDemand $job) => $job->storeId === $other->id);
    }

    /**
     * Review of X7: a customer who pinned a few points of one neighbourhood (up to five open requests) got a message
     * for each. One run writes to a customer once; their other covered requests are closed all the same.
     */
    public function test_a_customer_with_several_covered_requests_is_written_to_once_per_run(): void
    {
        $many = $this->customer('7020', '+998901110120');
        $rows = [$this->ask($many, 40.800, 72.300), $this->ask($many, 40.801, 72.301), $this->ask($many, 40.802, 72.302)];
        $far = $this->ask($many, 41.900, 60.000);
        $one = $this->ask($this->customer('7021', '+998901110121'), 40.803, 72.303);

        $this->marketStore('Andijon kabob', 40.7900, 72.3100, 3);

        $this->assertEqualsCanonicalizing(['7020', '7021'], array_map(fn (array $message) => (string) $message['chat_id'], $this->sent()));
        foreach ([...$rows, $one] as $row) {
            $this->assertSame('fulfilled', $row->refresh()->status);
            $this->assertNotNull($row->notified_at);
        }
        $this->assertSame('open', $far->refresh()->status);

        // The nightly sweep: two more points of the same customer, covered by now, one message
        $again = [$this->ask($many, 40.804, 72.304), $this->ask($many, 40.805, 72.305)];
        $this->artisan('area-demand:sweep')->assertSuccessful();
        $this->assertCount(3, $this->sent());
        foreach ($again as $row) {
            $this->assertSame('fulfilled', $row->refresh()->status);
        }
    }

    /**
     * Review of X7: a store can stretch a branch radius to 100 km and so write to, and close the request of,
     * everybody waiting in a region it will never serve. One store fulfils at most
     * marketplace.area_demand.max_fulfilled_per_store_per_day requests a day; the rest stay open for the next run,
     * and going over is logged for the team.
     */
    public function test_one_store_fulfils_a_capped_number_of_requests_a_day_and_the_rest_wait(): void
    {
        config(['marketplace.area_demand.max_fulfilled_per_store_per_day' => 2]);
        Log::spy();
        $rows = [];
        foreach ([0, 1, 2, 3, 4] as $i) {
            $rows[] = $this->ask($this->customer('703' . $i, '+99890111013' . $i), 40.800 + $i / 1000, 72.300);
        }

        $store = $this->marketStore('Yuz kilometr', 40.7900, 72.3100, 100);

        $status = fn () => array_count_values(array_map(fn (AreaDemandRequest $row) => $row->refresh()->status, $rows));
        $this->assertSame(['fulfilled' => 2, 'open' => 3], $status());
        $this->assertCount(2, $this->sent());
        Log::shouldHaveReceived('critical')->once()->withArgs(
            fn (string $message, array $context) => str_contains($message, 'area demand') && $context === ['store_id' => $store->id, 'cap' => 2]
        );

        // The same day nothing more, from the job or the sweep; and only one alert a day
        NotifyAreaDemand::dispatchSync($store->id);
        $this->artisan('area-demand:sweep')->assertSuccessful();
        $this->assertSame(['fulfilled' => 2, 'open' => 3], $status());
        Log::shouldHaveReceived('critical')->once();

        // The next day's run takes the next two; another store that covers the last one is not held back by this cap
        $this->travelTo(now('Asia/Tashkent')->addDay()->setTime(3, 40));
        $this->artisan('area-demand:sweep')->assertSuccessful();
        $this->assertSame(['fulfilled' => 4, 'open' => 1], $status());
        $this->marketStore('Yaqin', 40.8000, 72.3000, 3);
        $this->assertSame(['fulfilled' => 5], $status());
        $this->assertCount(5, $this->sent());
    }

    public function test_without_a_bot_the_request_waits(): void
    {
        config(['services.telegram.bot_token' => null]);
        $request = $this->ask($this->customer('7008', '+998901110088'), 40.800, 72.300);

        $this->marketStore('Andijon kabob', 40.7900, 72.3100, 3);

        $this->assertSame('open', $request->refresh()->status);
    }
}
