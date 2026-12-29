<?php

namespace Tests\Feature\Stock\Sweep;

use App\Domain\Courier\Models\Delivery;
use App\Domain\Pos\Costing\IngredientPrices;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Domain\Pos\Stock\Control\StockCounts;
use App\Domain\Pos\Stock\Control\WasteReport;
use App\Enums\OrderStatus;
use App\Enums\RecipeTarget;
use App\Enums\StockMovementKind;
use App\Models\MenuBatch;
use App\Models\OrderBill;
use App\Models\OrderBillItem;
use App\Models\OrderItem;
use App\Models\OrderItemCost;
use App\Models\Recipe;
use App\Models\StockMovement;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AsSchemaOwner;
use Tests\TestCase;

/**
 * Phase 7, K2-S6 (docs/PHASE7_PLAN.md 8): food that was cooked, carried out and never sold. An online order whose
 * cancellation gave nothing back to the stock (`no_restock`: a delivery failure, or an order whose delivery had failed
 * and that was cancelled with any reason) leaves the ingredient ledger as `waste`, once, by the sweep. The move of
 * the order itself writes nothing to the ledger. An order that was delivered after all is a `sale` and nothing else;
 * an ordinary cancellation, which restocks, is nothing at all.
 */
class WastedDeliverySweepTest extends TestCase
{
    use RefreshDatabase;
    use WastedDeliveryFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWastedDeliveries();
    }

    public function test_a_delivery_that_failed_on_the_phone_and_was_cancelled_on_the_panel_is_waste_once(): void
    {
        $delivery = $this->failedDelivery();
        $line = $this->lineOf($delivery);
        // Failed is not lost: the courier may still try again
        $this->sweep();
        $this->assertSame(0, $this->ledgerRows());

        $this->minutesLater();
        $cancelledAt = Carbon::now('UTC')->format('Y-m-d H:i:s');
        $this->resolveFailure($delivery)->assertOk();
        $this->assertSame([OrderStatus::CANCELED, 0], [$this->orderOf($delivery)->status, $this->ledgerRows()]);

        $this->minutesLater();
        $this->sweep();
        $this->assertSame($this->twoBurgers(), $this->waste($line));
        $rows = StockMovement::where('source_id', $line->id)->get();
        // Stamped with the cancellation (the business day of the loss), in the order's branch, under the line's own key
        $this->assertSame([[$cancelledAt, (int) $this->branch->id, (int) $this->store->id, StockMovement::SOURCE_ORDER_ITEM, 0]], $rows->map(fn (StockMovement $row) => [
            $row->occurred_at->utc()->format('Y-m-d H:i:s'), (int) $row->branch_id, (int) $row->store_id, $row->source_type, (int) $row->seq,
        ])->unique()->values()->all());
        $this->assertSame(['-0.300000', '-2.000000'], [$this->onHand($this->meat), $this->onHand($this->bun)]);

        // The next run, the nightly one and a repair find nothing
        $this->sweep();
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
        app(CostSweeper::class)->sweep((int) $this->store->id, Carbon::parse('2026-12-01', 'UTC'));
        $this->assertSame([2, '-0.300000'], [$this->ledgerRows(), $this->onHand($this->meat)]);
        $this->artisan('stock:rebuild', ['--check' => true, '--store' => $this->store->id])->assertSuccessful();

        // Not a sale: no cost row, so the profit report never hears of it; the variant's own stock is not given back
        $this->assertSame([0, 8], [OrderItemCost::count(), (int) $this->variant->refresh()->stock]);
    }

    public function test_the_waste_report_shows_it_on_the_day_of_the_cancellation(): void
    {
        $delivery = $this->failedDelivery();
        // 02:30 on the 15th in Tashkent, while the order is of the 14th
        $this->at('2026-12-14 21:30:00');
        $this->resolveFailure($delivery)->assertOk();
        $this->sweep();

        $report = fn (string $day) => json_encode(app(WasteReport::class)->report($this->store->id, $this->branch->id, $day, $day, 'Asia/Tashkent', true)) ?: '';
        $this->assertStringContainsString('voided_cooked', $report('2026-12-15'));
        // 300 g x 100 000 + 2 x 2 000
        $this->assertStringContainsString('34000', $report('2026-12-15'));
        $this->assertStringNotContainsString("Go'sht", $report('2026-12-14'));
    }

    /** `withholdRestock`: the delivery had failed, and the staff cancel the order as any other, with a reason that restocks. */
    #[DataProvider('ordinaryReasons')]
    public function test_a_staff_cancellation_of_an_order_whose_delivery_failed_is_waste_whatever_the_reason(string $reason): void
    {
        $delivery = $this->failedDelivery();
        $this->minutesLater();
        $this->app['auth']->forgetGuards();
        $this->withoutToken();
        $this->setStatus($this->orderOf($delivery), $this->manager, 'canceled', ['reason' => $reason])->assertOk();
        $this->assertSame(0, $this->ledgerRows());

        $this->sweep();
        $this->sweep();
        $this->assertSame($this->twoBurgers(), $this->waste($this->lineOf($delivery)));
        $this->assertSame([2, 8], [$this->ledgerRows(), (int) $this->variant->refresh()->stock]);
    }

    /** @return array<string, array{0: string}> */
    public static function ordinaryReasons(): array
    {
        return ['the customer asked' => ['customer_request'], 'other' => ['other']];
    }

    public function test_food_brought_back_to_the_store_stays_waste(): void
    {
        $delivery = $this->failedDelivery();
        $this->resolveFailure($delivery)->assertOk();
        $this->sweep();
        $this->minutesLater(30);
        $this->act($this->phone, 'returned', $delivery->refresh());
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/returned", ['result' => 'received'])->assertOk();
        $this->sweep();

        $this->assertSame([2, 8], [$this->ledgerRows(), (int) $this->variant->refresh()->stock]);
    }

    public function test_an_order_delivered_on_the_second_try_and_refunded_later_is_one_sale_and_no_waste(): void
    {
        $delivery = $this->failedDelivery();
        $this->resolveFailure($delivery, ['decision' => 'retry', 'version' => $delivery->version])->assertOk();
        $this->minutesLater();
        $this->assertSame('applied', $this->act($this->phone, 'delivered', $delivery->refresh())['status']);
        $this->sweep();
        $line = $this->lineOf($delivery);
        $this->assertSame([$this->twoBurgers(), []], [$this->moves($line), $this->waste($line)]);

        $this->statuses()->transition($this->orderOf($delivery), OrderStatus::REFUNDED, null, ['notes' => 'Sovuq ekan']);
        $this->minutesLater();
        $this->sweep();
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
        $this->assertSame([$this->twoBurgers(), [], 2], [$this->moves($line), $this->waste($line), $this->ledgerRows()]);
    }

    /**
     * Delivered and refunded between two runs of the sweep (K2-J): the food was served all the same, so its line has the one cost row and
     * the one deduction it would have had, whoever comes first. The profit report shows a refunded online order neither way: its scope
     * is the delivered ones (DayReport::onlineScopes), so the cost row counts nowhere.
     */
    public function test_an_order_refunded_before_the_sweep_saw_it_is_one_sale(): void
    {
        $delivery = $this->bringToDoor();
        $line = $this->lineOf($delivery);
        $pending = $this->profit();
        $this->assertSame([$this->sumOf($line), '0.00'], [$pending['revenue'], $pending['cost']]);
        $this->statuses()->transition($this->orderOf($delivery), OrderStatus::REFUNDED, null, ['notes' => 'Sovuq ekan']);
        $nothing = $this->profit();
        $this->assertSame(['0.00', '0.00', '0.00'], [$nothing['revenue'], $nothing['cost'], $nothing['profit']]);

        $this->minutesLater();
        $this->sweep();
        $this->assertSame([$this->twoBurgers(), []], [$this->moves($line), $this->waste($line)]);
        $this->assertSame(['costed', '17000.0000', '0.00', '34000.00'], $this->costOf($line));
        $this->assertSame(['-0.300000', '-2.000000'], [$this->onHand($this->meat), $this->onHand($this->bun)]);
        $this->assertSame($nothing, $this->profit());

        // Once: the next run, the nightly one and a repair find nothing, and the books agree
        $this->sweep();
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
        $this->assertSame([2, 1], [$this->ledgerRows(), OrderItemCost::count()]);
        $this->artisan('stock:rebuild', ['--check' => true, '--store' => $this->store->id])->assertSuccessful();

        // The same order swept first and refunded after: the same rows, the same report
        $second = $this->bringToDoor();
        $this->sweep();
        $this->assertSame([$this->sumOf($this->lineOf($second)), '34000.00'], [$this->profit()['revenue'], $this->profit()['cost']]);
        $this->statuses()->transition($this->orderOf($second), OrderStatus::REFUNDED, null, ['notes' => 'Sovuq ekan']);
        $this->minutesLater();
        $this->sweep();
        $this->assertSame([$this->twoBurgers(), 4, $nothing], [$this->moves($this->lineOf($second)), $this->ledgerRows(), $this->profit()]);
    }

    /** An order handed over by the courier's phone, not seen by the sweep yet. */
    private function bringToDoor(): Delivery
    {
        $delivery = $this->failedDelivery('picked_up');
        $this->minutesLater(1);
        $this->assertSame('applied', $this->act($this->phone, 'delivered', $delivery)['status']);

        return $delivery->refresh();
    }

    /** @return array<string, mixed> the totals of today's profit report */
    private function profit(): array
    {
        $this->app['auth']->forgetGuards();

        return $this->withoutToken()->actingAs($this->owner, 'sanctum')->getJson('/api/v1/owner/reports/profit?from=2026-12-14&to=2026-12-14')->assertOk()->json('data.totals');
    }

    private function sumOf(OrderItem $line): string
    {
        return Money::of($line->total_price)->toString();
    }

    /** The courier's phone was offline: it says "delivered" after the store cancelled. The order stays cancelled. */
    public function test_a_late_offline_delivered_does_not_turn_the_waste_into_a_sale(): void
    {
        $delivery = $this->failedDelivery();
        $pressed = Carbon::now()->addMinute();
        $this->minutesLater();
        $this->resolveFailure($delivery)->assertOk();
        $this->sweep();
        $this->minutesLater(60);
        $this->assertSame('rejected', $this->act($this->phone, 'delivered', $delivery->refresh(), [], $pressed, true)['status']);
        $this->sweep();

        $line = $this->lineOf($delivery);
        $this->assertSame([[], $this->twoBurgers(), 0], [$this->moves($line), $this->waste($line), OrderItemCost::count()]);
    }

    /** Whatever the reason: food that has left the store is not back on the shelf (K2-FM2), and food that has not is. */
    public function test_an_ordinary_cancellation_gives_back_what_never_left(): void
    {
        $ready = $this->deliveryOrder(OrderStatus::READY);
        $this->statuses()->transition($ready, OrderStatus::CANCELED, $this->manager, ['cancel_reason' => 'customer_request']);
        $this->sweep();
        $this->assertSame([0, 10], [$this->ledgerRows(), (int) $this->variant->refresh()->stock]);

        $away = $this->failedDelivery('picked_up');
        $this->statuses()->transition($this->orderOf($away), OrderStatus::CANCELED, $this->manager, ['cancel_reason' => 'customer_request']);

        $this->sweep();
        $this->assertSame([[], $this->twoBurgers(), 8], [$this->moves($this->lineOf($away)), $this->waste($this->lineOf($away)), (int) $this->variant->refresh()->stock]);
    }

    /** The delivery row says "failed", but the cancellation did restock (the app was off by then): the order's own record decides. */
    public function test_a_cancellation_that_restocked_after_the_app_was_switched_off_is_no_waste(): void
    {
        $delivery = $this->failedDelivery();
        $this->courierApp(false);
        $this->statuses()->transition($this->orderOf($delivery), OrderStatus::CANCELED, $this->manager, ['cancel_reason' => 'customer_request']);
        $this->assertSame(10, (int) $this->variant->refresh()->stock);
        $this->courierApp(true);

        $this->sweep();
        $this->assertSame(0, $this->ledgerRows());
    }

    public function test_the_recipe_and_the_prices_are_those_of_the_order(): void
    {
        $delivery = $this->failedDelivery();
        $this->minutesLater();
        app(IngredientPrices::class)->set($this->meat, '150000');
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 200, 'g'], [$this->bun, 1, 'piece']]);
        $this->minutesLater();
        $this->resolveFailure($delivery)->assertOk();
        $this->sweep();

        $this->assertSame($this->twoBurgers(), $this->waste($this->lineOf($delivery)));
    }

    public function test_a_store_without_recipes_gets_no_movement(): void
    {
        $delivery = $this->failedDelivery();
        $this->resolveFailure($delivery)->assertOk();
        DB::table('recipe_lines')->where('store_id', $this->store->id)->delete();
        Recipe::where('store_id', $this->store->id)->delete();

        $this->sweep();
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
        $this->assertSame([0, 0], [$this->ledgerRows(), DB::table('ingredient_stocks')->count()]);
    }

    /** Voided, a pot portion, a dish without a recipe, a combo, a line paid at the till: each by the ledger's own rules. */
    public function test_each_line_of_the_order_follows_the_ledgers_rules(): void
    {
        $delivery = $this->failedDelivery();
        $order = $this->orderOf($delivery);
        $add = function (array $extra) use ($order): OrderItem {
            $line = OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'quantity' => 1, 'unit' => 'piece', 'unit_price' => '0', 'total_price' => '0']);
            $line->forceFill($extra + ['kitchen_status' => 'ready', 'created_at' => $order->created_at])->saveQuietly();

            return $line;
        };
        $voided = $add(['kitchen_status' => 'void', 'voided_at' => Carbon::now()]);
        $held = $add(['fire_mode' => 'hold', 'sent_at' => null]);
        $pot = $this->qozon($this->product, $this->variant, '10', '2026-12-14 07:00:00');
        $portion = $add(['batch_id' => $pot->id]);
        $plain = $this->makeVariant($this->makeProduct('Suv'), '3000');
        $water = $add(['product_variant_id' => $plain->id]);
        $combo = $add(['product_variant_id' => null]);
        $parts = array_map(fn (int $quantity) => $add(['combo_parent_id' => $combo->id, 'quantity' => $quantity]), [1, 2]);
        $left = MenuBatch::findOrFail($pot->id)->quantity_left;

        $this->resolveFailure($delivery)->assertOk();
        $this->sweep();

        $this->assertSame($this->twoBurgers(), $this->waste($this->lineOf($delivery)));
        // The combo line carries its parts
        $this->assertSame([$this->meat->id => ['-0.450000', '100000.0000'], $this->bun->id => ['-3.000000', '2000.0000']], $this->waste($combo));
        foreach ([$voided, $held, $portion, $water, ...$parts] as $line) {
            $this->assertSame([], $this->waste($line), (string) $line->id);
        }
        // The portion is not given back to its pot, whose ingredients left when it was filled
        $this->assertSame((string) $left, (string) MenuBatch::findOrFail($pot->id)->quantity_left);
        $this->assertSame(0, StockMovement::where('kind', StockMovementKind::RETURN->value)->count());
    }

    /** An online order paid at the till is the paid bill's: a sale, before and after its cancellation. */
    public function test_a_line_on_a_paid_bill_is_the_tills_sale(): void
    {
        $delivery = $this->failedDelivery();
        $line = $this->lineOf($delivery);
        // A shift outside the five-minute window: this pass must leave the line to the nightly run's sale
        $shift = $this->shiftOn('2026-12-05');
        $bill = OrderBill::create(['order_id' => $delivery->order_id, 'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'shift_id' => $shift->id, 'number' => 1, 'basis' => 'items',
            'status' => 'paid', 'subtotal' => 50000, 'total' => 50000, 'paid_at' => now()]);
        OrderBillItem::create(['bill_id' => $bill->id, 'order_item_id' => $line->id, 'quantity' => 2, 'amount' => 50000]);
        $this->resolveFailure($delivery)->assertOk();

        $this->sweep();
        $this->assertSame(0, $this->ledgerRows());
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
        $this->sweep();
        $this->assertSame([$this->twoBurgers(), [], 2], [$this->moves($line), $this->waste($line), $this->ledgerRows()]);
    }

    public function test_nothing_from_before_the_ledger_went_live_for_the_store(): void
    {
        $delivery = $this->failedDelivery();
        $this->resolveFailure($delivery)->assertOk();
        $this->minutesLater();
        DB::table('stock_sweep_cursors')->where('store_id', $this->store->id)->delete();

        $this->sweep();
        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
        $this->assertSame(0, $this->ledgerRows());
    }

    public function test_the_nightly_run_takes_what_the_five_minute_runs_missed(): void
    {
        $delivery = $this->failedDelivery();
        $this->resolveFailure($delivery)->assertOk();
        // The queue was down for nine days
        $this->at('2026-12-23 12:00:00');
        $this->sweep();
        $this->assertSame(0, $this->ledgerRows());

        app(CostSweeper::class)->sweep((int) $this->store->id, CostSweeper::catchUpSince());
        $this->assertSame($this->twoBurgers(), $this->waste($this->lineOf($delivery)));
    }

    /** A count approved right after the cancellation: the waste is in its figures, not adjusted away and posted again. */
    public function test_a_stock_count_right_after_the_cancellation_knows_the_waste(): void
    {
        $this->stockIn($this->meat, '10', '1000000');
        $delivery = $this->failedDelivery();
        $this->resolveFailure($delivery)->assertOk();
        $counts = app(StockCounts::class);
        $this->travel(1)->seconds();
        $count = $counts->open($this->branch, null, (string) Str::uuid(), $this->owner)['count'];
        $counts->setLines($count, [['ingredient_id' => $this->meat->id, 'quantity' => '9.7', 'unit' => 'kg']], $this->owner);
        $counts->post($counts->submit($count, $this->owner), $this->owner);
        $this->sweep();

        $this->assertSame([0, '9.700000'], [StockMovement::where('kind', StockMovementKind::ADJUST->value)->count(), $this->onHand($this->meat)]);
    }

    /** The ledger refuses one line's rows: the order was cancelled all the same, the other lines are posted, the next run tries again. */
    #[AsSchemaOwner]
    public function test_a_refusal_of_the_ledger_touches_neither_the_order_nor_the_other_lines(): void
    {
        $delivery = $this->failedDelivery();
        $salt = $this->ingredient('Tuz', 'kg', '5000');
        $spicy = $this->makeVariant($this->makeProduct('Achchiq kabob'), '60000');
        $this->recipe(RecipeTarget::VARIANT, $spicy->id, [[$this->meat, 100, 'g'], [$salt, 10, 'g']]);
        $this->minutesLater();
        $second = OrderItem::create(['order_id' => $delivery->order_id, 'product_variant_id' => $spicy->id, 'product_name' => 'Achchiq kabob', 'quantity' => 1, 'unit' => 'piece', 'unit_price' => '60000', 'total_price' => '60000', 'kitchen_status' => 'ready']);
        DB::unprepared("CREATE FUNCTION k2s6_refuse() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NEW.ingredient_id = {$salt->id} THEN RAISE EXCEPTION 'refused by the test' USING ERRCODE = '55P03'; END IF; RETURN NEW; END \$\$;"
            . ' CREATE TRIGGER k2s6_refuse BEFORE INSERT ON stock_movements FOR EACH ROW EXECUTE FUNCTION k2s6_refuse()');
        Log::spy();

        $this->resolveFailure($delivery)->assertOk();
        $this->assertSame(OrderStatus::CANCELED, $this->orderOf($delivery)->status);
        $this->sweep();
        $this->assertSame([$this->twoBurgers(), []], [$this->waste($this->lineOf($delivery)), $this->waste($second)]);
        Log::shouldNotHaveReceived('error');

        DB::unprepared('DROP TRIGGER k2s6_refuse ON stock_movements');
        $this->sweep();
        $this->assertSame([$this->meat->id => ['-0.100000', '100000.0000'], $salt->id => ['-0.010000', '5000.0000']], $this->waste($second));
        $this->assertSame([4, '-0.400000'], [$this->ledgerRows(), $this->onHand($this->meat)]);
    }
}
