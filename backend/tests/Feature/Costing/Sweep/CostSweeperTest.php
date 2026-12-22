<?php

namespace Tests\Feature\Costing\Sweep;

use App\Domain\Pos\Costing\IngredientPrices;
use App\Domain\Pos\Costing\Sweep\CostSweeper;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RecipeTarget;
use App\Jobs\CostSoldLines;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderItem;
use App\Models\OrderItemCost;
use App\Models\Payment;
use App\Models\Product;
use Illuminate\Bus\UniqueLock;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A1 (F3, design 3.2): the sweeper writes what a sold line cost — once, at the line's own sale instant, from the
 * recipe version and the prices in force then. Idempotent and deterministic; a recipe or a price changed after the
 * sale, a refund or a later recipe never changes a row.
 */
class CostSweeperTest extends TestCase
{
    use RefreshDatabase;
    use SoldLineFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
    }

    public function test_a_paid_line_is_costed_once_at_its_sale_instant(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        [, [$burger, $tea]] = $this->sold($shift, [['Cheeseburger', '2', '100000', $this->variant->id], ['Choy', '3', '15000']], '2026-12-14 08:00:00');

        $this->assertSame(['lines' => 2, 'costed' => 1, 'partial' => 0, 'no_recipe' => 1, 'batches' => 1, 'more' => false], $this->sweep());

        // 2 x (0.150 kg x 100 000 + 1 x 2 000)
        $this->assertSame(['costed', '17000.0000', '0.00', '34000.00'], $this->costOf($burger));
        // A line without a variant (and so without a recipe) is recorded as such: no figure
        $this->assertSame(['no_recipe', null, '0.00', null], $this->costOf($tea));

        $row = OrderItemCost::findOrFail($burger->id);
        $this->assertSame([$burger->order_id, $this->store->id, $shift->branch_id, $this->variant->id, '2026-12-14', '2026-12-14 08:00:00', '2.000', 'recipe_price'], [
            $row->order_id, $row->store_id, $row->branch_id, $row->product_variant_id, $row->business_date->toDateString(), $row->sold_at->toDateTimeString(), $row->quantity, $row->cost_source,
        ]);
        $this->assertSame(app(\App\Domain\Pos\Costing\Recipes::class)->current($this->store->id, RecipeTarget::VARIANT, $this->variant->id)->id, $row->recipe_id);

        // Idempotent: a second run finds nothing and touches nothing
        $this->at('2026-12-14 13:00:00');
        $this->assertSame(0, $this->sweep()['lines']);
        $this->assertSame('2026-12-14 12:00:00', OrderItemCost::findOrFail($burger->id)->computed_at->toDateTimeString());
        $this->assertSame(2, OrderItemCost::count());
    }

    public function test_a_recipe_or_a_price_changed_after_the_sale_keeps_the_old_cost(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        [, [$before]] = $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 08:00:00');

        // 12:00: the recipe grows and the meat gets dearer; one more burger is sold after that
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 200, 'g'], [$this->bun, 1, 'piece']]);
        app(IngredientPrices::class)->set($this->meat, '120000');
        [, [$after]] = $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 12:30:00');

        // Swept only now: each line still costs what it cost when it was sold
        $this->at('2026-12-14 13:00:00');
        $this->sweep();
        $this->assertSame(['costed', '17000.0000', '0.00', '17000.00'], $this->costOf($before));
        $this->assertSame(['costed', '26000.0000', '0.00', '26000.00'], $this->costOf($after));
        $this->assertNotSame(OrderItemCost::findOrFail($before->id)->recipe_id, OrderItemCost::findOrFail($after->id)->recipe_id);

        // Another change, another run: the rows are final
        $this->at('2026-12-15 09:00:00');
        app(IngredientPrices::class)->set($this->meat, '200000');
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 500, 'g']]);
        $this->assertSame(0, $this->sweep()['lines']);
        $this->assertSame(['costed', '17000.0000', '0.00', '17000.00'], $this->costOf($before));

        // Deterministic: costed again from nothing, days later, the figures are the same
        $rows = fn () => OrderItemCost::orderBy('order_item_id')->get(['order_item_id', 'sold_at', 'unit_cost', 'modifiers_cost', 'cost_total', 'recipe_id', 'status'])->toArray();
        $first = $rows();
        OrderItemCost::query()->delete();
        $this->at('2026-12-16 09:00:00');
        $this->assertSame(2, $this->sweep()['costed']);
        $this->assertSame($first, $rows());
    }

    public function test_a_line_sold_before_its_dish_had_a_recipe_stays_without_one(): void
    {
        $soup = $this->makeVariant($this->makeProduct('Mastava'), '30000');
        $shift = $this->shiftOn('2026-12-14');
        [, [$line]] = $this->sold($shift, [['Mastava', '1', '30000', $soup->id]], '2026-12-14 08:00:00');
        $this->sweep();
        $this->assertSame(['no_recipe', null, '0.00', null], $this->costOf($line));

        // The recipe is written afterwards: nothing is costed backwards, new sales are costed
        $this->recipe(RecipeTarget::VARIANT, $soup->id, [[$this->meat, 100, 'g']]);
        [, [$later]] = $this->sold($shift, [['Mastava', '1', '30000', $soup->id]], '2026-12-14 12:10:00');
        // And a line sold BEFORE the recipe but swept after it is still costed at its own instant
        [, [$early]] = $this->sold($shift, [['Mastava', '1', '30000', $soup->id]], '2026-12-14 09:00:00');
        $this->at('2026-12-14 12:30:00');
        $this->sweep();

        $this->assertSame(['no_recipe', null, '0.00', null], $this->costOf($line));
        $this->assertSame(['no_recipe', null, '0.00', null], $this->costOf($early));
        $this->assertSame(['costed', '10000.0000', '0.00', '10000.00'], $this->costOf($later));
    }

    public function test_an_ingredient_without_a_price_makes_the_line_partial(): void
    {
        $cheese = $this->ingredient('Pishloq', 'kg');
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 150, 'g'], [$cheese, 20, 'g']]);
        [, [$line]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-14 12:10:00');
        $this->at('2026-12-14 12:30:00');

        $this->assertSame(1, $this->sweep()['partial']);
        // The priced part only (2 x 15 000): the profit report never counts it as the line's cost
        $this->assertSame(['partial', '15000.0000', '0.00', '30000.00'], $this->costOf($line));
    }

    public function test_weighed_lines_variants_and_modifiers(): void
    {
        // Shashlik by the kg: the recipe is for 1 kg sold (1.4 kg of raw meat)
        $shashlik = $this->makeVariant($this->makeProduct('Shashlik'), '180000', ['unit' => 'kg']);
        $this->at('2026-12-10 07:00:00');
        $this->recipe(RecipeTarget::VARIANT, $shashlik->id, [[$this->meat, '1.4', 'kg']]);
        // Osh: one dish recipe (a qozon: 10 kg of meat gives 50 portions), a 0.7 portion variant without its own recipe
        $osh = $this->makeProduct('Osh');
        $full = $this->makeVariant($osh, '40000');
        $small = $this->makeVariant($osh, '30000', ['batch_consumption' => '0.7']);
        $this->recipe(RecipeTarget::PRODUCT, $osh->id, [[$this->meat, 10, 'kg']], 50);
        // Modifiers: extra meat (+50 g) and "bulochkasiz" (takes the bun away)
        $group = $this->makeGroup("Qo'shimcha", ["Qo'shimcha go'sht" => '10000', 'Bulochkasiz' => '0', 'Sous' => '2000']);
        $extra = $this->modifier($group, "Qo'shimcha go'sht");
        $noBun = $this->modifier($group, 'Bulochkasiz');
        $sauce = $this->modifier($group, 'Sous');
        $this->recipe(RecipeTarget::MODIFIER, $extra->id, [[$this->meat, 50, 'g']]);
        $this->recipe(RecipeTarget::MODIFIER, $noBun->id, [[$this->bun, -1, 'piece']]);
        $this->at('2026-12-14 12:00:00');

        [, [$weighed, $portion, $smallPortion, $withModifiers, $weighedWithModifier]] = $this->sold($this->shiftOn('2026-12-14'), [
            ['Shashlik', '0.350', '63000', $shashlik->id, ['unit' => 'kg']],
            ['Osh', '3', '120000', $full->id],
            ['Osh', '2', '60000', $small->id],
            // A piece dish takes its modifiers once per piece; a modifier without a recipe (Sous) costs nothing
            ['Cheeseburger', '2', '120000', $this->variant->id, ['modifiers' => [['id' => $extra->id, 'quantity' => 1], ['id' => $noBun->id, 'quantity' => 1], ['id' => $sauce->id, 'quantity' => 1]]]],
            // A weighed dish takes them once per line
            ['Shashlik', '0.500', '100000', $shashlik->id, ['unit' => 'kg', 'modifiers' => [['id' => $extra->id, 'quantity' => 2]]]],
        ], '2026-12-14 08:00:00');
        $this->sweep();

        // 0.350 kg x 140 000 so'm
        $this->assertSame(['costed', '140000.0000', '0.00', '49000.00'], $this->costOf($weighed));
        // 1 000 000 / 50 portions = 20 000 a portion; the 0.7 portion costs 14 000
        $this->assertSame(['costed', '20000.0000', '0.00', '60000.00'], $this->costOf($portion));
        $this->assertSame(['costed', '14000.0000', '0.00', '28000.00'], $this->costOf($smallPortion));
        // 2 x 17 000 + 2 x (5 000 - 2 000)
        $this->assertSame(['costed', '17000.0000', '6000.00', '40000.00'], $this->costOf($withModifiers));
        // 0.5 x 140 000 + once: 2 x 5 000
        $this->assertSame(['costed', '140000.0000', '10000.00', '80000.00'], $this->costOf($weighedWithModifier));
    }

    public function test_a_combo_costs_what_its_parts_cost_and_a_set_its_parts_as_sold(): void
    {
        $cola = $this->makeVariant($this->makeProduct('Kola'), '8000');
        $fries = $this->makeVariant($this->makeProduct('Fri'), '12000');
        $this->at('2026-12-10 07:00:00');
        $potato = $this->ingredient('Kartoshka', 'kg', '5000');
        $this->recipe(RecipeTarget::VARIANT, $fries->id, [[$potato, 200, 'g']]);
        $this->at('2026-12-14 12:00:00');
        $combo = $this->makeVariant($this->makeProduct('Kombo'), '60000');
        $set = $this->makeVariant($this->makeProduct('Kompleks'), '45000');

        [$bill, [$comboLine, $setLine]] = $this->sold($this->shiftOn('2026-12-14'), [
            ['Kombo', '2', '120000', $combo->id],
            ['Kompleks', '3', '135000', $set->id, ['set_parts' => [
                ['variant_id' => $this->variant->id, 'quantity' => '1'],
                ['variant_id' => $fries->id, 'quantity' => '2'],
            ]]],
        ], '2026-12-14 08:00:00');
        // The combo's kitchen lines (zero-priced, quantity already x the combo's 2): burger, fries, and a cola
        // nobody wrote a recipe for
        $parts = [];
        foreach ([[$this->variant->id, 'Cheeseburger', 2], [$fries->id, 'Fri', 2], [$cola->id, 'Kola', 2]] as [$variantId, $name, $quantity]) {
            $parts[] = OrderItem::create(['order_id' => $bill->order_id, 'combo_parent_id' => $comboLine->id, 'product_variant_id' => $variantId, 'product_name' => $name, 'quantity' => $quantity, 'unit' => 'piece', 'unit_price' => '0', 'total_price' => '0']);
        }
        OrderItem::withComboParts()->whereIn('id', array_map(fn (OrderItem $part) => $part->id, $parts))->update(['created_at' => '2026-12-14 08:00:00']);

        $done = $this->sweep();

        // The combo: 2 x 17 000 + 2 x 1 000, the cola has no recipe -> the known part, marked partial
        $this->assertSame(['partial', '18000.0000', '0.00', '36000.00'], $this->costOf($comboLine));
        // The set: 3 x (17 000 + 2 x 1 000)
        $this->assertSame(['costed', '19000.0000', '0.00', '57000.00'], $this->costOf($setLine));
        // The parts' kitchen lines have no row of their own: nothing is counted twice
        $this->assertSame(2, $done['lines']);
        foreach ($parts as $part) {
            $this->assertNull($this->costOf($part));
        }

        // With a recipe for every part the next combo is costed in full
        $this->recipe(RecipeTarget::VARIANT, $cola->id, [[$this->ingredient('Kola sirop', 'l', '10000'), 300, 'ml']]);
        [$second, [$full]] = $this->sold($this->shiftOn('2026-12-14', null, '2026-12-14 04:00:00'), [['Kombo', '1', '60000', $combo->id]], '2026-12-14 12:10:00');
        foreach ([[$this->variant->id, 1], [$cola->id, 1]] as [$variantId, $quantity]) {
            $part = OrderItem::create(['order_id' => $second->order_id, 'combo_parent_id' => $full->id, 'product_variant_id' => $variantId, 'product_name' => 'part', 'quantity' => $quantity, 'unit' => 'piece', 'unit_price' => '0', 'total_price' => '0']);
            OrderItem::withComboParts()->whereKey($part->id)->update(['created_at' => '2026-12-14 12:10:00']);
        }
        $this->at('2026-12-14 12:30:00');
        $this->sweep();
        $this->assertSame(['costed', '20000.0000', '0.00', '20000.00'], $this->costOf($full));
    }

    public function test_voided_deleted_unpaid_and_cancelled_lines_are_not_costed(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        [, [$kept, $voided, $deleted]] = $this->sold($shift, [
            ['Cheeseburger', '1', '50000', $this->variant->id],
            ['Cheeseburger', '1', '50000', $this->variant->id],
            ['Cheeseburger', '1', '50000', $this->variant->id],
        ], '2026-12-14 08:00:00');
        $voided->forceFill(['voided_at' => '2026-12-14 08:05:00', 'void_reason' => 'xato'])->saveQuietly();
        $deleted->delete();

        // A bill that is not paid yet, and a bill that was voided (the order was cancelled)
        [$open, [$unpaid]] = $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 08:10:00');
        OrderBill::whereKey($open->id)->update(['status' => 'printed', 'paid_at' => null]);
        [$void, [$cancelled]] = $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 08:20:00');
        OrderBill::whereKey($void->id)->update(['status' => 'void']);
        Order::whereKey($void->order_id)->update(['status' => OrderStatus::CANCELED->value]);

        $this->assertSame(1, $this->sweep()['lines']);
        $this->assertNotNull($this->costOf($kept));
        foreach ([$voided, $deleted, $unpaid, $cancelled] as $line) {
            $this->assertNull($this->costOf($line->id));
        }

        // Paid later: costed then, at the instant the line was sold
        OrderBill::whereKey($open->id)->update(['status' => 'paid', 'paid_at' => '2026-12-14 12:20:00']);
        $this->at('2026-12-14 12:30:00');
        $this->sweep();
        $this->assertSame('2026-12-14 08:10:00', OrderItemCost::findOrFail($unpaid->id)->sold_at->toDateTimeString());
    }

    public function test_a_refund_does_not_touch_the_cost_of_a_served_line(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        [$bill, [$line]] = $this->sold($shift, [['Cheeseburger', '2', '100000', $this->variant->id]], '2026-12-14 08:00:00');
        $this->sweep();
        $before = OrderItemCost::findOrFail($line->id)->toArray();

        // The money goes back (the bill stays paid, the payment and the order become refunded): the food was served
        Payment::where('bill_id', $bill->id)->update(['status' => PaymentStatus::REFUNDED->value]);
        Order::whereKey($bill->order_id)->update(['payment_status' => PaymentStatus::REFUNDED->value]);
        $this->at('2026-12-14 13:00:00');
        $this->assertSame(0, $this->sweep()['lines']);
        $this->assertSame($before, OrderItemCost::findOrFail($line->id)->toArray());

        // A sale refunded before the sweeper came is costed all the same
        [$other, [$second]] = $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 12:40:00');
        Payment::where('bill_id', $other->id)->update(['status' => PaymentStatus::REFUNDED->value]);
        $this->sweep();
        $this->assertSame(['costed', '17000.0000', '0.00', '17000.00'], $this->costOf($second));
    }

    public function test_an_offline_sale_is_costed_at_the_moment_the_till_made_it(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        // 12:00: the recipe changes. An order the till took offline at 11:30 reaches the server at 12:40
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 200, 'g'], [$this->bun, 1, 'piece']]);
        [, [$offline]] = $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 12:40:00', ['offline_created_at' => '2026-12-14 11:30:00']);
        // A till whose clock runs ahead, and one that is a year behind, are not believed: the line's own time counts
        [, [$ahead]] = $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 11:40:00', ['offline_created_at' => '2026-12-14 12:50:00']);
        [, [$behind]] = $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 12:45:00', ['offline_created_at' => '2025-12-14 12:45:00']);
        $this->at('2026-12-14 13:00:00');
        $this->sweep();

        $this->assertSame(['17000.00', '2026-12-14 11:30:00'], [$this->costOf($offline)[3], OrderItemCost::findOrFail($offline->id)->sold_at->toDateTimeString()]);
        $this->assertSame(['17000.00', '2026-12-14 11:40:00'], [$this->costOf($ahead)[3], OrderItemCost::findOrFail($ahead->id)->sold_at->toDateTimeString()]);
        $this->assertSame(['22000.00', '2026-12-14 12:45:00'], [$this->costOf($behind)[3], OrderItemCost::findOrFail($behind->id)->sold_at->toDateTimeString()]);

        $this->assertSame('2026-12-14 11:30:00', CostSweeper::instant('2026-12-14 12:40:00', '2026-12-14 11:30:00', null)->toDateTimeString());
        $this->assertSame('2026-12-14 12:40:00', CostSweeper::instant('2026-12-14 12:40:00', null, null)->toDateTimeString());
    }

    public function test_a_delivered_online_order_is_costed_and_a_cancelled_one_is_not(): void
    {
        $line = fn (Order $order, string $at) => tap(OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'quantity' => 2, 'unit' => 'piece', 'unit_price' => '50000', 'total_price' => '100000']),
            fn (OrderItem $item) => OrderItem::whereKey($item->id)->update(['created_at' => $at]));
        $delivered = $this->makeOrder(OrderStatus::DELIVERED, ['channel' => 'telegram', 'total_price' => '100000']);
        $cancelled = $this->makeOrder(OrderStatus::CANCELED, ['channel' => 'telegram']);
        $cooking = $this->makeOrder(OrderStatus::PREPARING, ['channel' => 'telegram']);
        foreach ([$delivered, $cancelled, $cooking] as $order) {
            Order::whereKey($order->id)->update(['created_at' => '2026-12-14 15:00:00']);
        }
        $first = $line($delivered, '2026-12-14 15:00:00');
        $second = $line($cancelled, '2026-12-14 15:00:00');
        $third = $line($cooking, '2026-12-14 15:00:00');
        $this->at('2026-12-14 16:00:00');

        $this->assertSame(1, $this->sweep()['lines']);
        $this->assertSame(['costed', '17000.0000', '0.00', '34000.00'], $this->costOf($first));
        // No business day on an online order: the local day of the sale (15:00 UTC is 20:00 in Tashkent)
        $this->assertSame('2026-12-14', OrderItemCost::findOrFail($first->id)->business_date->toDateString());
        $this->assertNull($this->costOf($second));
        $this->assertNull($this->costOf($third));

        // Delivered now: costed at the instant it was ordered, also after a later recipe
        $this->recipe(RecipeTarget::VARIANT, $this->variant->id, [[$this->meat, 300, 'g']]);
        Order::whereKey($cooking->id)->update(['status' => OrderStatus::DELIVERED->value]);
        $this->at('2026-12-14 17:00:00');
        $this->sweep();
        $this->assertSame(['costed', '17000.0000', '0.00', '34000.00'], $this->costOf($third));
    }

    public function test_only_the_stores_own_lines_with_its_own_recipes(): void
    {
        // Another store sells a dish with the same name; it has no recipe at all
        $other = $this->makeStore('Other Store');
        $branch = $this->makeBranch($other, 'Their Branch');
        $theirs = $this->makeVariant(Product::create(['store_id' => $other->id, 'category_id' => $this->product->category_id, 'name' => 'Cheeseburger', 'slug' => 'theirs-' . Str::random(5), 'status' => 'active']), '50000');
        $order = Order::create(['store_id' => $other->id, 'branch_id' => $branch->id, 'user_id' => $this->customer->id, 'status' => OrderStatus::DELIVERED, 'order_type' => 'delivery', 'payment_method' => 'cash', 'total_price' => 50000, 'commission_amount' => 0, 'channel' => 'telegram']);
        $their = OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $theirs->id, 'product_name' => 'Cheeseburger', 'quantity' => 1, 'unit' => 'piece', 'unit_price' => '50000', 'total_price' => '50000']);
        [, [$mine]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 08:00:00');

        // A store without recipes is not swept at all
        $this->assertSame(0, $this->sweep($other)['lines']);
        $this->assertSame(1, $this->sweep()['lines']);
        $this->assertNotNull($this->costOf($mine));
        $this->assertNull($this->costOf($their));

        // Once it has a recipe its own lines get its own figures
        $flour = $this->ingredient('Un', 'kg', '8000', 'raw', $other);
        $this->recipe(RecipeTarget::VARIANT, $theirs->id, [[$flour, 500, 'g']], 1, $other);
        OrderItem::whereKey($their->id)->update(['created_at' => now()->addMinute()]);
        $this->at('2026-12-14 12:30:00');
        $this->assertSame(1, $this->sweep($other)['lines']);
        $this->assertSame(['costed', '4000.0000', '0.00', '4000.00'], $this->costOf($their));
        $this->assertSame([$other->id, $branch->id], [OrderItemCost::findOrFail($their->id)->store_id, OrderItemCost::findOrFail($their->id)->branch_id]);
        $this->assertSame(1, OrderItemCost::where('store_id', $this->store->id)->count());
    }

    public function test_many_lines_are_costed_in_batches_and_a_run_stops_at_its_limit(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        [$bill] = $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 08:00:00');
        $count = CostSweeper::BATCH + 20;
        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $items[] = ['order_id' => $bill->order_id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Cheeseburger', 'quantity' => 1, 'unit' => 'piece', 'unit_price' => '50000', 'total_price' => '50000', 'created_at' => '2026-12-14 08:00:00'];
        }
        DB::table('order_items')->insert($items);
        $ids = DB::table('order_items')->where('order_id', $bill->order_id)->orderBy('id')->pluck('id');
        DB::table('order_bill_items')->insert($ids->skip(1)->map(fn ($id) => ['bill_id' => $bill->id, 'order_item_id' => $id, 'quantity' => 1, 'amount' => '50000'])->values()->all());

        // One batch only: the run says there is more, the next run goes on
        $first = app(CostSweeper::class)->sweep($this->store->id, null, 1);
        $this->assertSame([CostSweeper::BATCH, 1, true], [$first['lines'], $first['batches'], $first['more']]);
        $rest = $this->sweep();
        $this->assertSame([21, false], [$rest['lines'], $rest['more']]);
        $this->assertSame($count + 1, OrderItemCost::where('status', 'costed')->where('cost_total', '17000.00')->count());
    }

    public function test_a_bill_paid_long_after_the_order_was_opened_and_the_repair_window(): void
    {
        // A banquet tab opened ten days ago, paid in today's shift: found by the shift it was paid in
        [, [$tab]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-11 08:00:00');
        // A bill of a shift three weeks ago that was never costed: outside the lookback
        $this->at('2026-11-20 06:00:00');
        [, [$old]] = $this->sold($this->shiftOn('2026-11-20'), [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-11-20 08:00:00');
        $this->at('2026-12-14 12:00:00');

        $this->assertSame(1, $this->sweep()['lines']);
        $this->assertSame('2026-12-11 08:00:00', OrderItemCost::findOrFail($tab->id)->sold_at->toDateTimeString());
        $this->assertNull($this->costOf($old));

        // The repair by hand reaches back; the line was sold before the recipe existed (2026-12-10): no_recipe
        $this->artisan('costing:sweep', ['--store' => $this->store->id, '--from' => '2026-11-01', '--sync' => true])->assertSuccessful();
        $this->assertSame(['no_recipe', null, '0.00', null], $this->costOf($old));
    }

    public function test_the_command_queues_one_job_per_store_with_recipes_on_the_reports_queue(): void
    {
        Queue::fake();
        $without = $this->makeStore('No Recipes');

        $this->artisan('costing:sweep')->assertSuccessful();

        Queue::assertPushedOn('reports', CostSoldLines::class);
        Queue::assertPushed(CostSoldLines::class, 1);
        Queue::assertPushed(CostSoldLines::class, fn (CostSoldLines $job) => $job->storeId === $this->store->id && $job->from === null && $job->uniqueId() === (string) $this->store->id);
        Queue::assertNotPushed(CostSoldLines::class, fn (CostSoldLines $job) => $job->storeId === $without->id);

        $this->artisan('costing:sweep', ['--from' => 'yesterday'])->assertFailed();
        $this->artisan('costing:sweep', ['--store' => 'abc'])->assertFailed();
        // (the first job was never run here, so it still holds the store's uniqueness lock)
        (new UniqueLock(Cache::driver()))->release(new CostSoldLines($this->store->id));
        $this->artisan('costing:sweep', ['--store' => $this->store->id, '--from' => '2026-12-01'])->assertSuccessful();
        Queue::assertPushed(CostSoldLines::class, fn (CostSoldLines $job) => $job->from === '2026-12-01 00:00:00');
    }

    public function test_the_job_costs_the_stores_lines_and_is_scheduled_every_five_minutes(): void
    {
        [, [$line]] = $this->sold($this->shiftOn('2026-12-14'), [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 08:00:00');

        (new CostSoldLines($this->store->id))->handle(app(CostSweeper::class));
        $this->assertSame(['costed', '17000.0000', '0.00', '17000.00'], $this->costOf($line));

        $events = array_values(array_filter(app(Schedule::class)->events(), fn ($event) => str_ends_with((string) $event->command, 'costing:sweep')));
        $this->assertCount(1, $events);
        $this->assertSame('*/5 * * * *', $events[0]->expression);
        $this->assertTrue($events[0]->withoutOverlapping);
    }
}
