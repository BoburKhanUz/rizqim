<?php

namespace Tests\Feature\Stock\Sweep;

use App\Domain\Courier\Models\Delivery;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Enums\OrderStatus;
use App\Enums\StockMovementKind;
use App\Enums\UserRole;
use App\Models\OrderItem;
use App\Models\OrderItemCost;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 7, K2: food that was lost and cooked again took its ingredients twice. The food of now is the order's `sale`, or the `waste` of
 * its cancellation (seq 0); each one lost before it is a `waste` of its own (seq 1, 2, ...), at the moment it was lost.
 */
class LostFoodSweepTest extends TestCase
{
    use RefreshDatabase;
    use WastedDeliveryFixtures;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWastedDeliveries();
        $second = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->theirs = $this->phone($second);
        $this->startShift($this->theirs)->assertOk();
    }

    /** Failed at the door, and the food is gone. Returns the moment. */
    private function lose(Delivery $delivery): string
    {
        $this->minutesLater();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'lost', 'note' => "To'kilib ketgan"])->assertOk();

        return Carbon::now('UTC')->format('Y-m-d H:i:s');
    }

    /** Cooked again and given to $phone's courier, who took it to the door (or failed there too). */
    private function again(Delivery $delivery, array $phone, string $state = 'at_customer'): Delivery
    {
        $this->minutesLater();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $phone['user']->id])->assertOk();

        return $this->bring($phone, $delivery->refresh(), $state);
    }

    /** @return list<array{0: string, 1: int, 2: int, 3: string, 4: string}> the ledger of the line: [kind, seq, ingredient, quantity, occurred_at] */
    private function ledger(OrderItem $line): array
    {
        return StockMovement::query()->where('source_type', StockMovement::SOURCE_ORDER_ITEM)->where('source_id', $line->id)->orderBy('seq')->orderBy('kind')->orderBy('ingredient_id')->get()
            ->map(fn (StockMovement $row) => [$row->kind->value, (int) $row->seq, (int) $row->ingredient_id, (string) $row->quantity, $row->occurred_at->utc()->format('Y-m-d H:i:s')])->all();
    }

    /** @return list<array{0: string, 1: int, 2: int, 3: string, 4: string}> two burgers */
    private function rows(string $kind, int $seq, string $at): array
    {
        return [[$kind, $seq, $this->meat->id, '-0.300000', $at], [$kind, $seq, $this->bun->id, '-2.000000', $at]];
    }

    private function saleAt(OrderItem $line): string
    {
        return StockMovement::query()->where('source_id', $line->id)->where('kind', StockMovementKind::SALE->value)->firstOrFail()->occurred_at->utc()->format('Y-m-d H:i:s');
    }

    /** Whether the sweep comes between the loss and the hand-over or after both. */
    public function test_the_food_that_was_lost_is_waste_and_the_one_cooked_again_is_the_sale(): void
    {
        foreach ([true, false] as $between) {
            $delivery = $this->failedDelivery();
            $line = $this->lineOf($delivery);
            $lostAt = $this->lose($delivery);
            // Lost, and nothing cooked in its place yet: the order's own outcome says what it was
            $this->sweep();
            $this->assertSame([], $this->ledger($line));

            $this->again($delivery, $this->theirs);
            if ($between) {
                $this->minutesLater();
                $this->sweep();
                $this->assertSame($this->rows('waste', 1, $lostAt), $this->ledger($line));
            }
            $this->act($this->theirs, 'delivered', $delivery);
            $this->assertSame(OrderStatus::DELIVERED, $this->orderOf($delivery)->status);
            $this->minutesLater();
            $this->sweep();
            $this->assertSame([...$this->rows('sale', 0, $this->saleAt($line)), ...$this->rows('waste', 1, $lostAt)], $this->ledger($line));
            $this->assertSame(1, OrderItemCost::where('order_item_id', $line->id)->count(), 'sold once');

            // The next run, the nightly one and a repair find nothing
            $rows = $this->ledgerRows();
            $this->sweep();
            app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
            app(CostSweeper::class)->sweep((int) $this->store->id, Carbon::parse('2026-12-01', 'UTC'));
            $this->assertSame($rows, $this->ledgerRows());
        }
        $this->assertSame('-1.200000', $this->onHand($this->meat));
        $this->artisan('stock:rebuild', ['--check' => true, '--store' => $this->store->id])->assertSuccessful();
    }

    /** Lost, found and delivered by the same courier: one food, one sale. */
    public function test_food_that_was_found_again_is_only_the_sale(): void
    {
        $delivery = $this->failedDelivery();
        $line = $this->lineOf($delivery);
        $this->lose($delivery);
        $this->minutesLater();
        $this->act($this->phone, 'delivered', $delivery->refresh());
        if ($this->orderOf($delivery)->status !== OrderStatus::DELIVERED) {
            $issue = DB::table('courier_sync_issues')->where('delivery_id', $delivery->id)->whereNull('resolved_at')->value('uuid');
            $this->dispatch($this->manager, 'POST', "issues/{$issue}/resolve", ['decision' => 'mark_delivered'])->assertOk();
        }
        $this->assertSame(OrderStatus::DELIVERED, $this->orderOf($delivery)->status);
        $this->minutesLater();
        $this->sweep();
        $this->assertSame($this->rows('sale', 0, $this->saleAt($line)), $this->ledger($line));
    }

    /** K2-FM2: a store with one courier. The one who lost the food takes the next one: two foods. */
    public function test_the_same_courier_with_the_next_food_is_two_foods(): void
    {
        $delivery = $this->failedDelivery();
        $line = $this->lineOf($delivery);
        $lostAt = $this->lose($delivery);
        $this->act($this->phone, 'delivered', $this->again($delivery, $this->phone));
        $this->assertSame(OrderStatus::DELIVERED, $this->orderOf($delivery)->status);
        $this->minutesLater();
        $this->sweep();
        $this->sweep();
        $this->assertSame([...$this->rows('sale', 0, $this->saleAt($line)), ...$this->rows('waste', 1, $lostAt)], $this->ledger($line));
    }

    /** K2-FM2: given to another courier, who never took any, and back to the one who found the food: one food. */
    public function test_an_order_that_comes_back_to_the_finder_is_one_food(): void
    {
        $delivery = $this->failedDelivery();
        $line = $this->lineOf($delivery);
        $this->lose($delivery);
        foreach ([$this->theirs, $this->phone] as $phone) {
            $this->minutesLater();
            $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $phone['user']->id])->assertOk();
        }
        $this->minutesLater();
        $this->act($this->phone, 'delivered', $delivery->refresh());
        $this->assertSame(OrderStatus::DELIVERED, $this->orderOf($delivery)->status);
        $this->minutesLater();
        $this->sweep();
        $this->assertSame($this->rows('sale', 0, $this->saleAt($line)), $this->ledger($line));
    }

    /** K2-FM2: an ordinary reason gives nothing back either, once food has left the store: before the next one is taken, or on its way. */
    public function test_a_lost_food_is_not_given_back_by_an_ordinary_cancellation(): void
    {
        $lost = $this->failedDelivery();
        $this->lose($lost);
        $this->minutesLater();
        $this->dispatch($this->manager, 'POST', "deliveries/{$lost->uuid}/reassign", ['courier_id' => $this->theirs['user']->id])->assertOk();
        $away = $this->failedDelivery('picked_up');
        $this->minutesLater();
        $shelf = (int) $this->variant->refresh()->stock;
        $at = Carbon::now('UTC')->format('Y-m-d H:i:s');
        foreach ([$lost, $away] as $delivery) {
            $this->statuses()->transition($this->orderOf($delivery), OrderStatus::CANCELED, $this->manager, ['cancel_reason' => 'customer_request']);
        }
        // The courier on the way loses theirs after that: the same food
        $this->lose($away->refresh());
        $this->minutesLater();
        $this->sweep();
        $this->sweep();
        foreach ([$lost, $away] as $delivery) {
            $this->assertSame($this->rows('waste', 0, $at), $this->ledger($this->lineOf($delivery)));
        }
        $this->assertSame($shelf, (int) $this->variant->refresh()->stock);
    }

    /** Twice lost, then cancelled at the third door: three foods, each once. */
    public function test_every_food_of_a_cancelled_order_is_waste_once(): void
    {
        $delivery = $this->failedDelivery();
        $line = $this->lineOf($delivery);
        $first = $this->lose($delivery);
        $second = $this->lose($this->again($delivery, $this->theirs, 'failed'));
        $this->again($delivery, $this->phone, 'failed');
        $this->minutesLater();
        $cancelledAt = Carbon::now('UTC')->format('Y-m-d H:i:s');
        $this->resolveFailure($delivery->refresh())->assertOk();
        $this->minutesLater();
        $this->sweep();
        $all = [...$this->rows('waste', 0, $cancelledAt), ...$this->rows('waste', 1, $first), ...$this->rows('waste', 2, $second)];
        $this->assertSame($all, $this->ledger($line));
        $this->sweep();
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
        $this->assertSame([$all, '-0.900000', 8], [$this->ledger($line), $this->onHand($this->meat), (int) $this->variant->refresh()->stock]);
    }

    /** Lost and cancelled without another food: the cancellation's row alone. */
    public function test_food_lost_and_not_cooked_again_is_waste_once(): void
    {
        $delivery = $this->failedDelivery();
        $line = $this->lineOf($delivery);
        $this->lose($delivery);
        $this->minutesLater();
        $at = Carbon::now('UTC')->format('Y-m-d H:i:s');
        $this->resolveFailure($delivery->refresh())->assertOk();
        $this->sweep();
        $this->sweep();
        $this->assertSame($this->rows('waste', 0, $at), $this->ledger($line));
    }

    /** What was not cooked, a combo by its parts, and a line taken off the bill only after the loss. */
    public function test_each_line_of_the_lost_food_follows_the_ledgers_rules(): void
    {
        $delivery = $this->failedDelivery();
        $order = $this->orderOf($delivery);
        $add = fn (array $extra): OrderItem => OrderItem::create($extra + ['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'variant_name' => 'Regular',
            'quantity' => 1, 'unit_price' => 25000, 'total_price' => 25000, 'kitchen_status' => 'ready']);
        $before = $add(['voided_at' => now(), 'kitchen_status' => 'void']);
        $unsent = $add(['fire_mode' => 'hold']);
        $combo = $add(['product_variant_id' => null]);
        $parts = array_map(fn (int $quantity) => $add(['combo_parent_id' => $combo->id, 'quantity' => $quantity]), [1, 2]);
        $after = $add(['fire_mode' => 'now', 'sent_at' => now()]);
        $lostAt = $this->lose($delivery);
        $this->again($delivery, $this->theirs);
        $after->forceFill(['voided_at' => now(), 'void_restock' => true, 'kitchen_status' => 'void'])->saveQuietly();
        $this->minutesLater();
        $this->sweep();

        $this->assertSame([[], [], [], []], array_map(fn (OrderItem $line) => $this->ledger($line), [$before, $unsent, ...$parts]));
        $this->assertSame($this->rows('waste', 1, $lostAt), $this->ledger($this->lineOf($delivery)));
        $this->assertSame([['waste', 1, $this->meat->id, '-0.450000', $lostAt], ['waste', 1, $this->bun->id, '-3.000000', $lostAt]], $this->ledger($combo));
        $this->assertSame([['waste', 1, $this->meat->id, '-0.150000', $lostAt], ['waste', 1, $this->bun->id, '-1.000000', $lostAt]], $this->ledger($after));
    }

    /** A loss from before the ledger's control was live for the store stays out of it, as every other waste. */
    public function test_nothing_lost_before_the_ledger_went_live_is_written(): void
    {
        $delivery = $this->failedDelivery();
        $this->lose($delivery);
        $this->minutesLater();
        DB::table('stock_sweep_cursors')->where('store_id', $this->store->id)->update(['created_at' => now(), 'void_cursor_at' => now()]);
        $this->again($delivery, $this->theirs);
        $this->minutesLater();
        $this->sweep();
        $this->assertSame([], $this->ledger($this->lineOf($delivery)));
    }
}
