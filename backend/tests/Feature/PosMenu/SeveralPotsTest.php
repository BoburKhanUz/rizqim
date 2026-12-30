<?php

namespace Tests\Feature\PosMenu;

use App\Events\Broadcast\MenuAvailabilityChangedBroadcast;
use App\Models\MenuBatch;
use App\Models\MenuBatchWriteOff;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\PosBilling\PosBillingFixtures;
use Tests\TestCase;

/**
 * "1 ta qozonda osh 1 marta pishadi": one pot is one cooking. A second pot opens while the first has food, a line takes
 * from the oldest pot that holds all of it, "Tugadi" ends a pot whatever its count says, a new pot ends the empty ones and
 * yesterday's, and the last pot's real yield starts the next number (docs/MENU.md §4).
 */
class SeveralPotsTest extends TestCase
{
    use PosBillingFixtures;
    use PosMenuModules {
        PosMenuModules::enableMenuModules as enableModules;
    }
    use RefreshDatabase;

    protected Product $osh;

    protected ProductVariant $portion;

    protected ProductVariant $small;

    protected function setUp(): void
    {
        parent::setUp();

        // 11:00 in Tashkent; the branch's day starts at 05:00
        Carbon::setTestNow(Carbon::parse('2026-11-14 06:00:00', 'UTC'));
        $this->setUpPosBilling();
        $this->enableModules();
        $this->osh = $this->makeProduct('Osh', ['batch_tracked' => true]);
        $this->portion = $this->makeVariant($this->osh, '55000', ['name' => '1 porsiya', 'stock' => null]);
        $this->small = $this->makeVariant($this->osh, '45000', ['name' => '0.7 porsiya', 'batch_consumption' => '0.7', 'stock' => null]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function owner(string $method, string $uri, array $data = [], array $headers = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($this->owner, 'sanctum')->withHeaders($headers)->json($method, '/api/v1/owner' . $uri, $data);
    }

    private function pot(string|int $quantity, ?ProductVariant $variant = null): MenuBatch
    {
        $id = $this->owner('POST', '/batches', [
            'branch_id' => $this->branch->id, 'product_id' => $this->osh->id, 'product_variant_id' => $variant?->id, 'quantity' => $quantity,
        ])->assertCreated()->json('data.id');

        return MenuBatch::findOrFail($id);
    }

    private function sell(int $quantity, ?ProductVariant $variant = null): Order
    {
        $uuid = $this->order([['variant_id' => ($variant ?? $this->portion)->uuid, 'quantity' => $quantity]])->assertCreated()->json('data.order_uuid');

        return Order::where('uuid', $uuid)->firstOrFail();
    }

    private function counter(array $items): TestResponse
    {
        return $this->pos('POST', '/orders', ['branch_id' => $this->branch->id, 'channel' => 'pos_takeaway', 'items' => $items]);
    }

    private function left(MenuBatch $pot): string
    {
        return Str::replaceEnd('.000', '', (string) $pot->fresh()->getRawOriginal('quantity_left'));
    }

    private function empty(MenuBatch $pot): TestResponse
    {
        return $this->owner('POST', "/batches/{$pot->id}/close", ['empty' => true]);
    }

    private function recount(MenuBatch $pot, string|int $left): TestResponse
    {
        return $this->owner('POST', "/batches/{$pot->id}/adjust", ['quantity_left' => $left]);
    }

    private function writeOff(MenuBatch $pot, int $quantity, bool $close = false): TestResponse
    {
        return $this->owner('POST', "/batches/{$pot->id}/write-off", ['quantity' => $quantity, 'reason' => 'unsold', 'close' => $close]);
    }

    /** @return array<string, mixed> */
    private function board(): array
    {
        return $this->owner('GET', "/batches?branch_id={$this->branch->id}")->assertOk()->json('data');
    }

    /** @return array<string, mixed> what customers are told; with $staff what the tills and staff screens are (they name the branch) */
    private function availability(bool $staff = false): array
    {
        $branches = $this->getJson("/api/v1/catalog/availability?store_id={$this->store->uuid}" . ($staff ? "&branch_id={$this->branch->id}" : ''))->assertOk()->json('data.branches');

        return collect($branches)->firstWhere('branch_id', $this->branch->id);
    }

    /** @return array<string, mixed> */
    private function yieldOf(MenuBatch $pot): array
    {
        $day = Carbon::now()->subDays(3)->format('Y-m-d');
        $rows = $this->owner('GET', "/batch-yield?branch_id={$this->branch->id}&from={$day}&to=" . Carbon::now()->format('Y-m-d'))->assertOk()->json('data.batches');

        return collect($rows)->firstWhere('id', $pot->id);
    }

    public function test_a_second_pot_opens_while_the_first_has_food_and_the_old_apps_see_one_row(): void
    {
        $first = $this->pot(10);
        Carbon::setTestNow(now()->addHour());
        $second = $this->pot(30);

        $this->assertSame([$first->id, $second->id], array_column($this->board()['batches'], 'id'));
        $this->assertNull($first->fresh()->closed_at);
        $this->assertSame('10', $this->left($first));

        // One row per dish in the snapshots: the oldest pot's id, the sum
        $rows = $this->availability()['batches'];
        $this->assertCount(1, $rows);
        $this->assertSame([$first->id, $first->uuid, 40, 40], [$rows[0]['id'], $rows[0]['uuid'], $rows[0]['quantity_left'], $rows[0]['quantity_produced']]);
        $this->app['auth']->forgetGuards();
        $catalog = $this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/pos/catalog?branch_id={$this->branch->id}")->assertOk()->json('data.availability.batches');
        $this->assertSame([[$first->id, 40]], array_map(fn (array $row) => [$row['id'], $row['quantity_left']], $catalog));
    }

    public function test_a_retry_of_the_new_pot_with_one_key_opens_one_pot(): void
    {
        $body = ['branch_id' => $this->branch->id, 'product_id' => $this->osh->id, 'quantity' => 10];
        $a = $this->owner('POST', '/batches', $body, ['Idempotency-Key' => 'pot-1'])->assertCreated();
        $b = $this->owner('POST', '/batches', $body, ['Idempotency-Key' => 'pot-1'])->assertCreated();

        $this->assertSame($a->json('data.id'), $b->json('data.id'));
        $this->assertSame(1, MenuBatch::count());
    }

    public function test_a_line_takes_from_the_oldest_pot_that_holds_all_of_it(): void
    {
        $first = $this->pot(3);
        $second = $this->pot(10);

        // Five are in the second pot only; two are taken from the first; each line keeps its own pot
        $this->assertSame([$second->id], $this->sell(5)->items()->pluck('batch_id')->all());
        $this->assertSame([$first->id], $this->sell(2)->items()->pluck('batch_id')->all());
        $this->assertSame(['1', '5'], [$this->left($first), $this->left($second)]);

        // The till, two lines of one round: the first empties the old pot, the next goes to the new one
        $this->counter([['variant_id' => $this->portion->uuid, 'quantity' => 1], ['variant_id' => $this->portion->uuid, 'quantity' => 1]])->assertCreated();
        $this->assertSame([$first->id, $second->id], OrderItem::latest('id')->limit(2)->pluck('batch_id')->reverse()->values()->all());
        $this->assertSame(['0', '4'], [$this->left($first), $this->left($second)]);
        $this->assertNotNull($first->fresh()->sold_out_at);

        // The same on Telegram, by each variant's share
        $this->order([['variant_id' => $this->portion->uuid, 'quantity' => 3], ['variant_id' => $this->small->uuid, 'quantity' => 1]])->assertCreated();
        $this->assertSame('0.300', $second->fresh()->getRawOriginal('quantity_left'));
    }

    public function test_a_line_bigger_than_any_pot_is_refused_with_what_the_fullest_holds(): void
    {
        $first = $this->pot(4);
        $second = $this->pot(6);

        $this->order([['variant_id' => $this->portion->uuid, 'quantity' => 7]])->assertStatus(422)
            ->assertJsonPath('errors.items.0', "Uzr, 'Osh (1 porsiya)' yetarli emas (faqat 6 ta qoldi). Iltimos, savatni yangilang.");
        // Three lines the two pots cannot hold: nothing of the order is taken
        $this->order(array_fill(0, 3, ['variant_id' => $this->portion->uuid, 'quantity' => 4]))->assertStatus(422);

        $this->assertSame(['4', '6'], [$this->left($first), $this->left($second)]);
        $this->assertSame(0, OrderItem::count());
    }

    public function test_the_dish_is_on_sale_while_any_pot_holds_enough_and_the_menus_hear_only_the_real_end(): void
    {
        $first = $this->pot(1);
        Carbon::setTestNow(now()->addHour());
        $second = $this->pot(1);
        Event::fake([MenuAvailabilityChangedBroadcast::class]);

        $this->sell(1);
        $this->assertSame('0', $this->left($first));
        $this->assertSame([], $this->availability()['sold_out']['variants']);
        // The empty first pot is corrected or closed: the dish is still on sale
        $this->owner('POST', "/batches/{$first->id}/close")->assertOk();
        Event::assertNotDispatched(MenuAvailabilityChangedBroadcast::class, fn ($event) => in_array(false, array_column($event->items, 'available'), true));

        $this->sell(1);
        $this->assertEqualsCanonicalizing([$this->portion->id, $this->small->id], $this->availability()['sold_out']['variants']);
        $this->assertSame([], $this->availability(staff: true)['sold_out']['variants']);
        Event::assertDispatched(MenuAvailabilityChangedBroadcast::class, fn ($event) => $event->reason === 'batch' && $event->items !== [] && !in_array(true, array_column($event->items, 'available'), true));
        $this->order([['variant_id' => $this->portion->uuid, 'quantity' => 1]])->assertStatus(422)
            ->assertJsonPath('errors.items.0', "Uzr, 'Osh (1 porsiya)' tugadi. Iltimos, savatni yangilang.");
        $this->assertSame('0', $this->left($second));
    }

    public function test_a_variants_own_pots_come_first_then_the_whole_dishs(): void
    {
        $whole = $this->pot(5);
        $own = $this->pot(2, $this->portion);

        $this->assertSame($own->id, $this->sell(2)->items()->value('batch_id'));
        $this->assertSame($whole->id, $this->sell(1)->items()->value('batch_id'));
        $this->assertSame([], $this->availability()['sold_out']['variants']);
        // Each keeps its own row
        $this->assertSame([[$whole->id, 4], [$own->id, 0]], array_map(fn (array $row) => [$row['id'], $row['quantity_left']], $this->availability()['batches']));
    }

    public function test_a_cancel_gives_back_to_the_pot_the_line_came_from_also_a_closed_one(): void
    {
        $first = $this->pot(3);
        $early = $this->sell(3);
        $second = $this->pot(10); // ends the empty first pot
        $late = $this->sell(4);
        $this->assertNotNull($first->fresh()->closed_at);

        $this->setStatus($late, $this->owner, 'canceled')->assertOk();
        $this->assertSame(['0', '10'], [$this->left($first), $this->left($second)]);

        $this->setStatus($early, $this->owner, 'canceled')->assertOk();
        // Its own pot, which stays closed: nothing of it is sold again, and the pot's numbers still add up
        $this->assertSame(['3', '10'], [$this->left($first), $this->left($second)]);
        $this->assertNotNull($first->fresh()->closed_at);
        $this->assertSame(0, $this->yieldOf($first)['variance']);
        $this->order([['variant_id' => $this->portion->uuid, 'quantity' => 11]])->assertStatus(422);
    }

    public function test_a_new_pot_ends_the_empty_ones_and_those_of_an_earlier_business_day(): void
    {
        // Friday 23:00 in Tashkent
        Carbon::setTestNow(Carbon::parse('2026-11-13 18:00:00', 'UTC'));
        $friday = $this->pot(10);
        // Saturday 01:30, the same business day: Friday's osh stays on sale beside the night's
        Carbon::setTestNow(Carbon::parse('2026-11-13 20:30:00', 'UTC'));
        $night = $this->pot(5);
        $this->assertNull($friday->fresh()->closed_at);
        $this->sell(10);
        $this->assertSame('0', $this->left($friday));

        // Saturday 14:00: a new day, and the night's pot is more than 12 hours old
        Carbon::setTestNow(Carbon::parse('2026-11-14 09:00:00', 'UTC'));
        $this->assertSame([$friday->id, $night->id], array_column($this->board()['batches'], 'id'));
        $today = $this->pot(20);

        $this->assertSame([$today->id], array_column($this->board()['batches'], 'id'));
        $this->assertNotNull($friday->fresh()->closed_at);
        $this->assertNotNull($night->fresh()->closed_at);
        // Its count stays as it was; nothing is written off by itself
        $this->assertSame('5', $this->left($night));
        $this->assertSame(0, MenuBatchWriteOff::count());
        $this->assertSame($today->id, $this->sell(3)->items()->value('batch_id'));
    }

    public function test_a_pot_of_the_night_is_of_an_earlier_day_only_after_twelve_hours(): void
    {
        // 04:30 in Tashkent: the business day turns in half an hour, the osh does not
        Carbon::setTestNow(Carbon::parse('2026-11-13 23:30:00', 'UTC'));
        $food = $this->pot(10);
        $sold = $this->pot(2);
        $this->till(2, $this->portion);
        $this->recount($sold, 0)->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-11-14 00:07:00', 'UTC')); // 05:07
        $this->artisan('menu:close-empty-pots')->assertSuccessful();
        $this->assertNull($sold->fresh()->closed_at);
        $this->empty($food)->assertOk();
        $this->reopen($food)->assertOk()->assertJsonPath('data.quantity_left', 8);
        $this->pot(20); // ends the one at 0, not the one with food
        $this->assertNotNull($sold->fresh()->closed_at);
        $this->assertNull($food->fresh()->closed_at);

        Carbon::setTestNow(Carbon::parse('2026-11-14 11:30:00', 'UTC')); // 16:30: twelve hours, not more
        $this->recount($food, 0)->assertOk();
        $this->artisan('menu:close-empty-pots')->assertSuccessful();
        $this->assertNull($food->fresh()->closed_at);

        Carbon::setTestNow(Carbon::parse('2026-11-14 11:31:00', 'UTC'));
        $this->artisan('menu:close-empty-pots')->assertSuccessful();
        $this->assertNotNull($food->fresh()->closed_at);
        $this->reopen($food)->assertStatus(422)->assertJsonValidationErrors('batch');
    }

    public function test_a_leftover_smaller_than_the_smallest_portion_is_an_empty_pot(): void
    {
        $pot = $this->pot(10, $this->small);
        $this->sell(14, $this->small); // 9.8
        $this->assertSame('0.200', $this->left($pot));
        Carbon::setTestNow(now()->addHour());
        $next = $this->pot(10, $this->small);

        // Ended as empty: its yield is known; reopened, it has its 0.2 again
        $pot->refresh();
        $this->assertNotNull($pot->closed_at);
        $this->assertNotNull($pot->sold_out_at);
        $this->assertSame([10, 9.8], [$this->board()['last_yields'][0]['quantity_produced'], $this->board()['last_yields'][0]['actual']]);
        $this->assertSame(0, MenuBatchWriteOff::count());
        $this->reopen($pot)->assertOk()->assertJsonPath('data.quantity_left', 0.2);

        // The hourly command, the next day; 0.7 of a pot of the whole dish is still a small portion
        $whole = $this->pot(1);
        $this->recount($whole, '0.7')->assertOk();
        $this->recount($next, '0.6')->assertOk();
        Carbon::setTestNow(now()->addDay());
        $this->artisan('menu:close-empty-pots')->assertSuccessful();
        $this->assertNotNull($pot->fresh()->closed_at);
        $this->assertNotNull($next->fresh()->sold_out_at);
        $this->assertNull($whole->fresh()->closed_at);
        $this->recount($whole, '0.6')->assertOk();
        $this->artisan('menu:close-empty-pots')->assertSuccessful();
        $this->assertNotNull($whole->fresh()->closed_at);
    }

    public function test_half_a_kilo_is_food_where_a_tenth_is_sold(): void
    {
        $kabob = $this->makeProduct('Tandir', ['batch_tracked' => true]);
        $kg = $this->makeVariant($kabob, '90000', ['name' => 'kg', 'unit' => 'kg', 'min_quantity' => '0.2', 'quantity_step' => '0.1', 'stock' => null]);
        $pot = MenuBatch::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'product_id' => $kabob->id, 'product_variant_id' => $kg->id, 'quantity_produced' => '5', 'quantity_left' => '0.2', 'started_at' => now()]);

        Carbon::setTestNow(now()->addDay());
        $this->artisan('menu:close-empty-pots')->assertSuccessful();
        $this->assertNull($pot->fresh()->closed_at);
        $pot->forceFill(['quantity_left' => '0.1'])->save();
        $this->artisan('menu:close-empty-pots')->assertSuccessful();
        $this->assertNotNull($pot->fresh()->closed_at);
    }

    public function test_the_one_row_of_the_old_tills_names_the_oldest_pot_that_still_has_food(): void
    {
        $first = $this->pot(2);
        $second = $this->pot(30);
        $row = fn (): array => array_values(array_intersect_key($this->availability(staff: true)['batches'][0], array_flip(['id', 'uuid', 'quantity_left'])));
        $this->assertSame([$first->id, $first->uuid, 32], $row());

        // 0.6 is no portion any more: a write-off of 5 goes where there are 5
        $this->sell(2, $this->small);
        $this->assertSame([$second->id, $second->uuid, 30.6], $row());
        $this->sell(1);
        $this->owner('POST', "/batches/{$row()[0]}/write-off", ['quantity' => 5, 'reason' => 'unsold'])->assertCreated();
        $this->assertSame([$second->id, $second->uuid, 24.6], $row());

        // None has food: the oldest
        $this->recount($first, 0)->assertOk();
        $this->recount($second, 0)->assertOk();
        $this->assertSame([$first->id, $first->uuid, 0], $row());
    }

    public function test_the_same_pot_sent_twice_within_a_minute_is_one_pot(): void
    {
        $first = $this->pot(10);
        Carbon::setTestNow(now()->addSeconds(60));
        $this->assertSame($first->id, $this->pot('10.0')->id);
        $this->assertSame([1, 1], [MenuBatch::count(), \App\Models\AuditLog::where('action', 'menu.batch_opened')->count()]);

        // Another number, variant, label or person is another pot
        $this->pot(11);
        $this->pot(10, $this->portion);
        $body = ['branch_id' => $this->branch->id, 'product_id' => $this->osh->id, 'quantity' => 10];
        $this->owner('POST', '/batches', $body + ['label' => '2-qozon'])->assertCreated();
        app(\App\Services\Catalog\BatchService::class)->open($this->branch, $this->osh, null, \App\Support\Quantity::of(10), null, $this->cashier);
        $this->assertSame(5, MenuBatch::count());

        // A second later it is a new cooking
        Carbon::setTestNow(now()->addSecond());
        $second = $this->pot(10);
        $this->assertNotSame($first->id, $second->id);

        // It sold already (also a sale given back since): a new one
        $this->empty($first)->assertOk();
        $this->setStatus($this->sell(3), $this->owner, 'canceled')->assertOk();
        $order = OrderItem::latest('id')->firstOrFail();
        MenuBatch::where('id', '!=', $order->batch_id)->update(['closed_at' => now()]);
        $sold = MenuBatch::findOrFail($order->batch_id);
        $again = $this->owner('POST', '/batches', ['quantity' => $sold->quantity_produced, 'product_variant_id' => $sold->product_variant_id, 'label' => $sold->label] + $body)->assertCreated()->json('data.id');
        $this->assertNotSame($sold->id, $again);

        // Closed at once: opened again on purpose
        $closed = $this->pot(77);
        $this->empty($closed)->assertOk();
        $this->assertNotSame($closed->id, $this->pot(77)->id);
    }

    public function test_a_new_pot_of_one_variant_ends_yesterdays_pot_of_the_whole_dish_and_leaves_the_other_variants(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-13 06:00:00', 'UTC'));
        $yesterday = $this->pot(5);
        Carbon::setTestNow(Carbon::parse('2026-11-14 06:00:00', 'UTC'));
        $today = $this->pot(6);
        $yesterday->forceFill(['closed_at' => null])->save();
        $small = $this->pot(5, $this->small);
        $this->assertNotNull($yesterday->fresh()->closed_at);
        // Today's pot of the whole dish and another variant's stay
        $this->pot(4, $this->portion);
        $this->assertSame([null, null], [$today->fresh()->closed_at, $small->fresh()->closed_at]);

        // The next day: the whole dish's ends, the other variant's stays; who sold from it only hears it is over
        Carbon::setTestNow(Carbon::parse('2026-11-15 06:00:00', 'UTC'));
        $this->empty($small)->assertOk();
        $this->recount($today, '0.2')->assertOk(); // less than any portion: it ended empty
        Event::fake([MenuAvailabilityChangedBroadcast::class]);
        $new = $this->pot(4, $this->portion);
        $this->assertNotNull($today->fresh()->closed_at);
        $this->assertNotNull($today->fresh()->sold_out_at);
        $this->assertSame($new->id, $this->sell(1)->items()->value('batch_id'));
        $told = [];
        Event::assertDispatched(MenuAvailabilityChangedBroadcast::class, function ($event) use (&$told) {
            foreach ($event->items as $item) {
                $told[$item['id']] = $item['available'];
            }

            return true;
        });
        $this->assertSame([$this->portion->id => true, $this->small->id => false], [$this->portion->id => $told[$this->portion->id], $this->small->id => $told[$this->small->id]]);

        // A pot of the whole dish serves every variant: an earlier day's of any variant end
        Carbon::setTestNow(Carbon::parse('2026-11-16 06:00:00', 'UTC'));
        $this->pot(9);
        $this->assertNotNull($new->fresh()->closed_at);
    }

    public function test_an_empty_pot_leaves_the_board_with_the_next_business_day(): void
    {
        $empty = $this->pot(2);
        $full = $this->pot(6);
        $this->sell(2);
        // Not a "qozon bo'yicha" dish: its empty pot is what stops the sale, only staff end it
        $soup = $this->makeProduct('Mastava');
        $this->makeVariant($soup, '20000');
        $untracked = MenuBatch::create(['store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'product_id' => $soup->id, 'quantity_produced' => '5', 'quantity_left' => '0', 'started_at' => now()]);

        $this->artisan('menu:close-empty-pots')->assertSuccessful();
        $this->assertNull($empty->fresh()->closed_at);

        Carbon::setTestNow(Carbon::parse('2026-11-14 23:59:00', 'UTC')); // 04:59: still the 14th
        $this->artisan('menu:close-empty-pots')->assertSuccessful();
        $this->assertNull($empty->fresh()->closed_at);

        Carbon::setTestNow(Carbon::parse('2026-11-15 00:07:00', 'UTC'));
        $this->artisan('menu:close-empty-pots')->assertSuccessful();
        $this->assertNotNull($empty->fresh()->closed_at);
        $this->assertNull($full->fresh()->closed_at);
        $this->assertNull($untracked->fresh()->closed_at);
    }

    public function test_tugadi_ends_the_pot_at_zero_whatever_its_count_said(): void
    {
        $pot = $this->pot(100);
        $this->sell(90);

        $this->empty($pot)->assertOk()
            ->assertJsonPath('data.is_open', false)->assertJsonPath('data.quantity_left', 0)
            ->assertJsonPath('data.quantity_produced', 100)->assertJsonPath('data.written_off_quantity', 0);

        // The sale stops at once
        $this->assertContains($this->portion->id, $this->availability()['sold_out']['variants']);
        $this->assertContains($this->portion->id, $this->availability(staff: true)['sold_out']['variants']);
        $this->order([['variant_id' => $this->portion->uuid, 'quantity' => 1]])->assertStatus(422);
        $this->counter([['variant_id' => $this->portion->uuid, 'quantity' => 1]])->assertStatus(422)->assertJsonPath('errors.items.0', "'Osh (1 porsiya)' tugadi.");

        // The ten are not a write-off and not "left"
        $row = $this->yieldOf($pot);
        $this->assertSame([100, 90, 0, 0, 10], [$row['produced'], $row['sold'], $row['written_off'], $row['left'], $row['variance']]);
        $this->assertSame(0, MenuBatchWriteOff::count());

        // Pressed again: nothing more happens
        $closedAt = (string) $pot->fresh()->closed_at;
        Carbon::setTestNow(now()->addMinute());
        $this->empty($pot)->assertOk()->assertJsonPath('data.is_open', false);
        $this->assertSame($closedAt, (string) $pot->fresh()->closed_at);
        $log = \App\Models\AuditLog::where('action', 'menu.batch_closed')->get();
        $this->assertCount(1, $log);
        $this->assertTrue($log[0]->payload_json['empty']);
        $this->assertSame(10, $log[0]->payload_json['quantity_left']);
    }

    public function test_tugadi_on_one_pot_leaves_the_dish_on_sale_from_the_other_and_the_old_close_is_unchanged(): void
    {
        $first = $this->pot(10);
        $second = $this->pot(5);
        $this->empty($first)->assertOk();
        $this->assertSame($second->id, $this->sell(1)->items()->value('batch_id'));

        // An installed app's close: the count stays
        $this->owner('POST', "/batches/{$second->id}/close")->assertOk()->assertJsonPath('data.quantity_left', 4)->assertJsonPath('data.is_open', false);
        $this->owner('POST', "/batches/{$second->id}/close", ['empty' => 'maybe'])->assertStatus(422);
        $this->assertSame(0, $this->yieldOf($second)['variance']);
    }

    public function test_more_than_written_is_put_in_by_a_count_and_the_written_number_stays(): void
    {
        $pot = $this->pot(90);
        $this->sell(90);
        $this->assertSame([$pot->id], array_column($this->board()['batches'], 'id')); // still visible at 0

        $this->recount($pot, 4)->assertOk()->assertJsonPath('data.quantity_left', 4)->assertJsonPath('data.quantity_produced', 90);
        $this->sell(4);
        $this->empty($pot)->assertOk();
        $this->assertSame([90, 94, 0, -4], array_values(array_intersect_key($this->yieldOf($pot), array_flip(['produced', 'sold', 'left', 'variance']))));
        $this->assertSame(94, $this->board()['last_yields'][0]['actual']);

        // Also when the count is above the written number: it is written once
        $next = $this->pot(10);
        $this->recount($next, 15)->assertOk()->assertJsonPath('data.quantity_left', 15)->assertJsonPath('data.quantity_produced', 10);
        // An installed app's "Qo'shish" still raises both
        $this->owner('POST', "/batches/{$next->id}/adjust", ['add' => 5])->assertOk()->assertJsonPath('data.quantity_left', 20)->assertJsonPath('data.quantity_produced', 15);
    }

    public function test_the_last_yield_is_of_the_last_pot_that_says_something_sure(): void
    {
        $this->assertSame([], $this->board()['last_yields']);

        // Sold to 0, still open: not ended yet; the next pot ends it
        $sold = $this->pot(8);
        $this->sell(8);
        $this->assertSame([], $this->board()['last_yields']);
        Carbon::setTestNow(now()->addHour());
        $tugadi = $this->pot(100);
        $this->assertSame([[
            'product_id' => $this->osh->id, 'product_variant_id' => null, 'unit' => null, 'quantity_produced' => 8, 'actual' => 8, 'started_at' => $sold->started_at->toJSON(),
        ]], $this->board()['last_yields']);

        // "Tugadi" with 10 on the count: what was sold and written off
        $this->sell(85);
        $this->writeOff($tugadi, 5)->assertCreated();
        Carbon::setTestNow(now()->addHour());
        $this->empty($tugadi)->assertOk();
        $this->assertSame([100, 90], [$this->board()['last_yields'][0]['quantity_produced'], $this->board()['last_yields'][0]['actual']]);

        // Written off to the end
        Carbon::setTestNow(now()->addHour());
        $off = $this->pot(20);
        $order = $this->sell(17);
        $this->writeOff($off, 3, true)->assertCreated();
        $this->assertSame(20, $this->board()['last_yields'][0]['actual']);

        // Closed by an old app with food on the count, or by the next day's pot: not sure, the one before counts
        Carbon::setTestNow(now()->addHour());
        $old = $this->pot(50);
        $this->sell(10);
        $this->owner('POST', "/batches/{$old->id}/close")->assertOk();
        $this->pot(60);
        $this->sell(10);
        Carbon::setTestNow(now()->addDay());
        $today = $this->pot(70);
        $this->assertSame([20, 20], [$this->board()['last_yields'][0]['quantity_produced'], $this->board()['last_yields'][0]['actual']]);

        // A pot that sold nothing says nothing
        $this->empty($today)->assertOk();
        $this->assertSame(20, $this->board()['last_yields'][0]['actual']);

        // Its only sale was canceled: that pot sold nothing after all, the one before it counts
        $this->setStatus($order, $this->owner, 'canceled')->assertOk();
        $this->assertSame(90, $this->board()['last_yields'][0]['actual']);
    }

    public function test_each_variant_has_its_own_last_yield_and_another_branch_sees_none(): void
    {
        $a = $this->pot(3, $this->portion);
        $b = $this->pot(2);
        $this->sell(3);
        $this->sell(2);
        $this->empty($a)->assertOk();
        $this->empty($b)->assertOk();

        $rows = collect($this->board()['last_yields'])->mapWithKeys(fn (array $row) => [(int) $row['product_variant_id'] => $row['actual']])->all();
        ksort($rows);
        $this->assertSame([0 => 2, $this->portion->id => 3], $rows);
        // `unit` as in the pots' rows: the variant's, null for a pot of the whole dish
        $this->assertEqualsCanonicalizing([null, 'piece'], array_column($this->board()['last_yields'], 'unit'));
        $this->assertSame([], $this->owner('GET', "/batches?branch_id={$this->otherBranch->id}")->assertOk()->json('data.last_yields'));
    }

    public function test_a_late_cancel_of_one_line_keeps_the_yield_of_a_pot_that_ended_empty(): void
    {
        $pot = $this->pot(100);
        $this->sell(80);
        $back = $this->sell(10);
        $this->empty($pot)->assertOk();
        $this->setStatus($back, $this->owner, 'canceled')->assertOk();

        $this->assertSame(90, $this->board()['last_yields'][0]['actual']);
        $this->assertSame(10, $this->yieldOf($pot)['variance']);
    }

    private function reopen(MenuBatch $pot, array $headers = []): TestResponse
    {
        return $this->owner('POST', "/batches/{$pot->id}/reopen", [], $headers);
    }

    public function test_a_pot_ended_by_mistake_is_the_same_pot_again_with_its_count(): void
    {
        $pot = $this->pot(100);
        $this->sell(60);
        $back = $this->sell(5);
        $this->empty($pot)->assertOk();
        // Given back while it was closed
        $this->setStatus($back, $this->owner, 'canceled')->assertOk();

        $this->reopen($pot)->assertOk()->assertJsonPath('data.id', $pot->id)->assertJsonPath('data.is_open', true)
            ->assertJsonPath('data.closed_at', null)->assertJsonPath('data.sold_out_at', null)
            ->assertJsonPath('data.quantity_produced', 100)->assertJsonPath('data.quantity_left', 40);
        $this->assertSame([], $this->availability()['sold_out']['variants']);
        $this->assertSame([], $this->board()['last_yields']);
        $this->sell(30);

        // Pressed again: open already, nothing changes; ended for good, it is one pot with all it gave
        $this->reopen($pot)->assertOk()->assertJsonPath('data.quantity_left', 10);
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'menu.batch_reopened')->count());
        $this->empty($pot)->assertOk();
        $this->assertSame([90, 1], [$this->board()['last_yields'][0]['actual'], MenuBatch::count()]);

        // Again, with nothing left over from the first time
        $this->reopen($pot)->assertOk()->assertJsonPath('data.quantity_left', 10);
    }

    public function test_reopening_keeps_what_a_plain_close_left_and_a_pot_at_zero_stays_at_zero(): void
    {
        $pot = $this->pot(10);
        $this->owner('POST', "/batches/{$pot->id}/close")->assertOk();
        $this->reopen($pot, ['Idempotency-Key' => 'r-1'])->assertOk()->assertJsonPath('data.quantity_left', 10);
        $this->reopen($pot, ['Idempotency-Key' => 'r-1'])->assertOk()->assertHeader('Idempotent-Replayed');

        $this->sell(10);
        $next = $this->pot(5); // ends the empty one
        $this->assertNotNull($pot->fresh()->closed_at);
        $this->reopen($pot)->assertOk()->assertJsonPath('data.quantity_left', 0);
        $this->assertNotNull($pot->fresh()->sold_out_at);
        $this->assertNull($next->fresh()->closed_at);
    }

    public function test_only_a_pot_of_the_current_business_day_is_reopened_by_who_may(): void
    {
        $pot = $this->pot(10);
        $this->empty($pot)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->actingAs($this->cashier, 'sanctum')->postJson("/api/v1/owner/batches/{$pot->id}/reopen")->assertForbidden();
        $this->owner('POST', '/batches/999999/reopen')->assertNotFound();

        Carbon::setTestNow(Carbon::parse('2026-11-14 23:59:00', 'UTC')); // 04:59: still the 14th
        $this->reopen($pot)->assertOk();
        $this->empty($pot)->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-11-15 00:07:00', 'UTC'));
        $this->reopen($pot)->assertStatus(422)->assertJsonPath('errors.batch.0', "Avvalgi kunning qozonini qayta ochib bo'lmaydi. Yangi qozon oching.");
        $this->assertNotNull($pot->fresh()->closed_at);
    }

    // --- "Kassa sotaversin": the number is a guess, so staff sell on from an open pot at 0; customers stop there ---------

    /** @return array{0: string, 1: string|null, 2: int|null} what the line sold and took (null: all of it) from the pot */
    private function took(OrderItem $line): array
    {
        return [(string) $line->getRawOriginal('batch_quantity'), $line->getRawOriginal('batch_taken'), $line->batch_id];
    }

    private function till(int|string $quantity, ?ProductVariant $variant = null): OrderItem
    {
        $this->counter([['variant_id' => ($variant ?? $this->portion)->uuid, 'quantity' => $quantity]])->assertCreated();

        return OrderItem::latest('id')->firstOrFail();
    }

    public function test_the_till_sells_on_from_an_open_pot_at_zero_and_customers_stop(): void
    {
        $pot = $this->pot(2);
        $this->till(2);
        $over = $this->till(3);

        $this->assertSame(['3.000', '0.000', $pot->id], $this->took($over));
        $this->assertSame('0', $this->left($pot));
        $this->order([['variant_id' => $this->portion->uuid, 'quantity' => 1]])->assertStatus(422)
            ->assertJsonPath('errors.items.0', "Uzr, 'Osh (1 porsiya)' tugadi. Iltimos, savatni yangilang.");

        // Two answers: sold out for customers, on sale with 0 left for staff
        $this->assertContains($this->portion->id, $this->availability()['sold_out']['variants']);
        $staff = $this->availability(staff: true);
        $this->assertSame([[], 0], [$staff['sold_out']['variants'], $staff['batches'][0]['quantity_left']]);
        $this->app['auth']->forgetGuards();
        $dish = collect($this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/pos/catalog?branch_id={$this->branch->id}")->assertOk()->json('data.products'))->firstWhere('id', $this->osh->id);
        $this->assertSame([true, true], array_column($dish['variants'], 'is_available'));

        // "Sanash" puts a number: customers buy again
        $this->recount($pot, 5)->assertOk();
        $this->assertSame([], $this->availability()['sold_out']['variants']);
        $this->sell(5);

        // "Tugadi" is the end for everyone
        $this->empty($pot)->assertOk();
        $this->counter([['variant_id' => $this->portion->uuid, 'quantity' => 1]])->assertStatus(422)->assertJsonPath('errors.items.0', "'Osh (1 porsiya)' tugadi.");
    }

    public function test_a_till_line_no_pot_holds_goes_to_the_newest_pot_and_gives_back_only_what_it_took(): void
    {
        $first = $this->pot(6);
        $second = $this->pot(4);

        // The oldest pot that holds it comes first; seven are in no pot
        $this->assertSame(['1.000', null, $first->id], $this->took($this->till(1)));
        $over = $this->till(7);
        $this->assertSame(['7.000', '4.000', $second->id], $this->took($over));
        $this->assertSame(['5', '0'], [$this->left($first), $this->left($second)]);
        $this->assertSame([7, 0], [$this->yieldOf($second)['sold'], $this->yieldOf($second)['left']]);

        // Canceled: the four it took, never the seven it sold
        $this->posAs($this->owner, 'POST', "/orders/{$over->order->uuid}/cancel", ['version' => $over->order->fresh()->version, 'reason' => 'mistake'])->assertOk();
        $this->assertSame(['5', '4'], [$this->left($first), $this->left($second)]);

        // A line sold wholly past the count gives nothing back
        $this->empty($first)->assertOk();
        $this->till(4);
        $none = $this->till(2);
        $this->assertSame(['2.000', '0.000', $second->id], $this->took($none));
        $this->posAs($this->owner, 'POST', "/orders/{$none->order->uuid}/cancel", ['version' => $none->order->fresh()->version, 'reason' => 'mistake'])->assertOk();
        $this->assertSame('0', $this->left($second));
        $this->assertNotNull($second->fresh()->sold_out_at);
        $this->assertContains($this->portion->id, $this->availability()['sold_out']['variants']);
    }

    public function test_the_yield_counts_every_portion_that_came_out_of_the_pot(): void
    {
        $pot = $this->pot(100);
        $this->sell(98);
        $this->till(6);
        $this->empty($pot)->assertOk();

        $row = $this->yieldOf($pot);
        $this->assertSame([104, 0, 0], [$row['sold'], $row['written_off'], $row['left']]);
        $this->assertSame(104, $this->board()['last_yields'][0]['actual']);
    }

    public function test_a_lighter_weight_gives_back_what_the_line_no_longer_needs_of_what_it_took(): void
    {
        $variant = $this->makeVariant($this->osh, '90000', ['name' => 'kg', 'unit' => 'kg', 'min_quantity' => '0.1', 'quantity_step' => '0.1', 'stock' => null]);
        $pot = $this->pot(2, $variant);
        $line = $this->till('3', $variant);
        $this->assertSame(['3.000', '2.000', $pot->id], $this->took($line));

        $weigh = function (string $weight) use ($line): void {
            app(\App\Domain\Pos\Orders\PosLineBuilder::class)->reweigh($line, \App\Support\Quantity::of($weight));
            $line->save();
            $line->refresh();
        };
        $weigh('2.5');
        $this->assertSame([['2.500', '2.000', $pot->id], '0'], [$this->took($line), $this->left($pot)]);
        $weigh('0.5');
        $this->assertSame([['0.500', null, $pot->id], '1.500'], [$this->took($line), $this->left($pot)]);
        $weigh('3');
        $this->assertSame([['3.000', '2.000', $pot->id], '0'], [$this->took($line), $this->left($pot)]);
    }

    public function test_a_part_of_a_line_moved_to_another_bill_shares_what_was_taken(): void
    {
        $pot = $this->pot(3);
        $line = $this->till(5);
        $move = new \ReflectionMethod(\App\Domain\Pos\Orders\PosOrderService::class, 'splitOff');
        $part = $move->invoke(app(\App\Domain\Pos\Orders\PosOrderService::class), $line, \App\Support\Quantity::of(3), \App\Support\Quantity::of(5), []);

        $this->assertSame([['2.000', '2.000', $pot->id], ['3.000', '1.000', $pot->id]], [$this->took($line->fresh()), $this->took($part->fresh())]);
    }

    public function test_a_kompleks_whose_part_is_at_zero_is_sold_at_the_till_only(): void
    {
        $set = $this->makeProduct('Kompleks');
        $setVariant = $this->makeVariant($set, '60000', ['name' => 'kompleks', 'stock' => null]);
        $this->owner('POST', '/meal-sets', ['product_id' => $set->id, 'parts' => [['variant_id' => $this->portion->id, 'quantity' => 1, 'label' => 'Osh']]])->assertCreated();
        $pot = $this->pot(1);
        $this->sell(1);

        $this->assertContains($set->id, $this->availability()['stopped']['products']);
        $this->assertNotContains($set->id, $this->availability(staff: true)['stopped']['products']);
        $this->order([['variant_id' => $setVariant->uuid, 'quantity' => 1]])->assertStatus(422);
        $this->till(1, $setVariant);

        $this->empty($pot)->assertOk();
        $this->assertContains($set->id, $this->availability(staff: true)['stopped']['products']);
        $this->counter([['variant_id' => $setVariant->uuid, 'quantity' => 1]])->assertStatus(422);
    }
}
