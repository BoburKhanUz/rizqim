<?php

namespace Tests\Feature;

use App\Actions\Order\CreateOrderAction;
use App\Domain\Pos\Setup\FormatProfile;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Order\OrderStatusService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AsSchemaOwner;
use Tests\Feature\PosRestaurant\PosRestaurantFixtures;
use Tests\TestCase;

/**
 * A dish the owner did not put under stock control is never refused for lack of stock: product_variants.stock NULL
 * means "not tracked". A new variant without `stock` is untracked (it used to start at a hidden 999 that every sale
 * counted down and nothing could refill); a tracked one still counts down, refuses when it runs out and gets its
 * portions back; the owner sets, refills or switches the tracking off on the product form.
 */
class VariantStockTrackingTest extends TestCase
{
    use PosRestaurantFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpRestaurant(FormatProfile::BALIQXONA);
    }

    /**
     * POST /owner/products as the owner: a product with the given variants rows.
     *
     * @param  list<array<string, mixed>>  $variants
     */
    private function ownerProduct(string $name, array $variants): Product
    {
        $this->app['auth']->forgetGuards();
        $id = $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/owner/products', [
            'name' => $name,
            'category_id' => $this->product->category_id,
            'is_active' => true,
            'variants' => json_encode($variants),
        ])->assertOk()->json('data.id');

        return Product::findOrFail($id);
    }

    /**
     * @param  list<array<string, mixed>>  $variants
     */
    private function saveProduct(Product $product, array $variants): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/owner/products/{$product->id}", [
            'name' => $product->name,
            'category_id' => $product->category_id,
            'is_active' => true,
            'variants' => json_encode($variants),
        ]);
    }

    private function rawStock(ProductVariant $variant): ?string
    {
        return DB::table('product_variants')->where('id', $variant->id)->value('stock');
    }

    public function test_a_dish_created_without_stock_is_sold_at_the_till_beyond_999(): void
    {
        $tea = $this->ownerProduct('Ko\'k choy', [['name' => 'Choynak', 'price' => 5000]])->variants()->firstOrFail();

        $this->openedOrder($this->openPos($this->waiter, $this->room, 4, ['items' => [$this->line($tea, 1000)]]));
        // And once more on another table: nothing was counted down
        $this->openedOrder($this->openPos($this->waiter, $this->table, 2, ['items' => [$this->line($tea, 700)]]));

        $this->assertNull($this->rawStock($tea));
        $this->assertNull($tea->fresh()->stock);
    }

    public function test_a_dish_created_without_stock_is_sold_in_the_marketplace_beyond_999(): void
    {
        $tea = $this->ownerProduct('Ko\'k choy', [['name' => 'Choynak', 'price' => 5000]])->variants()->firstOrFail();

        $order = app(CreateOrderAction::class)->execute(
            $this->customer,
            [['variant_id' => $tea->uuid, 'quantity' => 1000]],
            ['store_id' => $this->store->id, 'type' => 'pickup', 'payment_method' => 'cash', 'branch_id' => $this->branch->id],
        );

        $this->assertSame('5000000.00', (string) $order->subtotal);
        $this->assertNull($this->rawStock($tea));
    }

    public function test_the_menu_template_creates_untracked_dishes(): void
    {
        $result = app(\App\Domain\Pos\Setup\FormatProfileTemplateApplier::class)->apply($this->branch, FormatProfile::CHOYXONA, false, true);

        $this->assertNotEmpty($result['dishes_created']);
        $created = ProductVariant::whereIn('product_id', Product::where('store_id', $this->store->id)->whereIn('name', $result['dishes_created'])->select('id'));
        $this->assertGreaterThan(0, (clone $created)->count());
        $this->assertSame(0, (clone $created)->whereNotNull('stock')->count());
    }

    public function test_a_tracked_dish_counts_down_refuses_when_short_and_gets_its_portions_back(): void
    {
        $somsa = $this->ownerProduct('Somsa', [['name' => 'Dona', 'price' => 8000, 'stock' => 5]])->variants()->firstOrFail();
        $this->assertSame('5.000', $this->rawStock($somsa));

        // The till: counted down, refused beyond what is left (the same rule as before, tracked rows only)
        $order = $this->openedOrder($this->openPos($this->waiter, $this->room, 4, ['items' => [$this->line($somsa, 3)]]));
        $this->assertSame('2.000', $this->rawStock($somsa));
        $this->openPos($this->waiter, $this->table, 2, ['items' => [$this->line($somsa, 3)]])
            ->assertUnprocessable()->assertJsonPath('errors.items.0', "'Somsa (Dona)' yetarli emas (qoldiq: 2 ta).");

        // A void before the kitchen gives the portions back
        $item = OrderItem::where('order_id', $order->id)->firstOrFail();
        $this->pos($this->waiter, 'POST', "/pos/orders/{$order->uuid}/items/{$item->id}/void", ['version' => 1])->assertOk();
        $this->assertSame('5.000', $this->rawStock($somsa));

        // The marketplace: counted down, refused, given back on a cancel
        $checkout = fn (int $quantity) => app(CreateOrderAction::class)->execute(
            $this->customer,
            [['variant_id' => $somsa->uuid, 'quantity' => $quantity]],
            ['store_id' => $this->store->id, 'type' => 'pickup', 'payment_method' => 'cash', 'branch_id' => $this->branch->id],
        );
        $online = $checkout(4);
        $this->assertSame('1.000', $this->rawStock($somsa));
        try {
            $checkout(2);
            $this->fail('A tracked dish was sold beyond its stock');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertStringContainsString('yetarli miqdorda qolmagan (mavjud: 1 ta)', $e->errors()['items'][0]);
        }
        $this->setStatus($online, $this->manager, 'canceled')->assertOk();
        $this->assertSame('5.000', $this->rawStock($somsa));
    }

    public function test_an_untracked_dish_stays_untracked_through_void_cancel_and_refund(): void
    {
        $tea = $this->ownerProduct('Ko\'k choy', [['name' => 'Choynak', 'price' => 5000]])->variants()->firstOrFail();

        // A void before the kitchen, and a sent line voided with restock
        $order = $this->openedOrder($this->openPos($this->waiter, $this->room, 4, ['items' => [$this->line($tea, 3)]]));
        $item = OrderItem::where('order_id', $order->id)->firstOrFail();
        $this->pos($this->waiter, 'POST', "/pos/orders/{$order->uuid}/items/{$item->id}/void", ['version' => 1])->assertOk();
        $this->assertNull($this->rawStock($tea));
        $second = $this->pos($this->manager, 'POST', "/pos/orders/{$order->uuid}/rounds", ['version' => 2, 'send' => true, 'items' => [$this->line($tea, 2)]])
            ->assertOk()->json('data.items.1.id');
        $this->pos($this->manager, 'POST', "/pos/orders/{$order->uuid}/items/{$second}/void", ['version' => 3, 'reason' => 'Xato', 'restock' => true])->assertOk();
        $this->assertNull($this->rawStock($tea));

        // A POS order canceled with an unsent line
        $other = $this->openedOrder($this->openPos($this->waiter, $this->table, 2, ['items' => [$this->line($tea, 2)]]));
        $this->pos($this->manager, 'POST', "/pos/orders/{$other->uuid}/cancel", ['version' => 1, 'reason' => 'Mehmon ketdi'])->assertOk();
        $this->assertNull($this->rawStock($tea));

        // A marketplace order canceled, and a delivered one refunded
        $checkout = fn () => app(CreateOrderAction::class)->execute(
            $this->customer,
            [['variant_id' => $tea->uuid, 'quantity' => 2]],
            ['store_id' => $this->store->id, 'type' => 'pickup', 'payment_method' => 'cash', 'branch_id' => $this->branch->id],
        );
        $this->setStatus($checkout(), $this->manager, 'canceled')->assertOk();
        $this->assertNull($this->rawStock($tea));

        $delivered = $checkout();
        $delivered->forceFill(['status' => OrderStatus::DELIVERED->value])->save();
        $admin = \App\Models\User::create(['name' => 'Root', 'phone' => '+998900000778', 'role' => \App\Enums\UserRole::SUPER_ADMIN->value, 'password' => bcrypt('a-long-test-phrase')]);
        app(OrderStatusService::class)->refund($delivered->fresh(), $admin, 'Taom sifatsiz edi');
        $this->assertSame(OrderStatus::REFUNDED, Order::findOrFail($delivered->id)->status);
        $this->assertNull($this->rawStock($tea));
    }

    public function test_weighing_later_leaves_an_untracked_fish_untracked_and_moves_a_tracked_one(): void
    {
        $weigh = function (ProductVariant $fish, string $estimate, string $real): void {
            $order = $this->openedOrder($this->openPos($this->waiter, $fish->is($this->fish) ? $this->table : $this->tapchan, 2, ['items' => [$this->line($fish, $estimate)]]));
            $item = OrderItem::where('order_id', $order->id)->firstOrFail();
            $this->assertTrue($item->awaitingWeight());
            $this->pos($this->waiter, 'POST', "/pos/orders/{$order->uuid}/items/{$item->id}/weight", ['version' => $this->versionOf($order), 'quantity' => $real])->assertOk();
        };

        // Tracked (the fixture's fish, 100 kg): the estimate is taken, the difference comes back
        $weigh($this->fish, '1.5', '1.35');
        $this->assertSame('98.650', $this->rawStock($this->fish));

        // Untracked: heavier and lighter than the estimate, nothing is counted
        $free = $this->makeVariant($this->makeProduct('Laqqa', ['weight_mode' => 'raw']), '180000', [
            'name' => 'Mangal', 'unit' => 'kg', 'quantity_step' => '0.1', 'min_quantity' => '0.5', 'stock' => null,
        ]);
        $this->assertNull($this->rawStock($free));
        $weigh($free, '1.5', '2.4');
        $this->assertNull($this->rawStock($free));
    }

    public function test_the_owner_sets_refills_and_switches_off_the_stock_of_an_existing_variant(): void
    {
        $product = $this->ownerProduct('Somsa', [['name' => 'Dona', 'price' => 8000]]);
        $somsa = $product->variants()->firstOrFail();
        $row = ['id' => $somsa->id, 'name' => 'Dona', 'price' => 8000];

        // Left out: kept (the form saves names and prices without touching what the sales moved)
        $this->saveProduct($product, [$row])->assertOk()->assertJsonPath('data.variants.0.stock', null);
        $this->assertNull($this->rawStock($somsa));

        // A number puts the dish under stock control
        $this->saveProduct($product, [$row + ['stock' => 2]])->assertOk()->assertJsonPath('data.variants.0.stock', 2);
        $this->openedOrder($this->openPos($this->waiter, $this->room, 4, ['items' => [$this->line($somsa, 2)]]));
        $this->openPos($this->waiter, $this->table, 2, ['items' => [$this->line($somsa, 1)]])->assertUnprocessable();
        $this->saveProduct($product, [$row])->assertOk();
        $this->assertSame('0.000', $this->rawStock($somsa));

        // Refilled, then switched off: sold without a count again
        $this->saveProduct($product, [$row + ['stock' => 40]])->assertOk();
        $this->assertSame('40.000', $this->rawStock($somsa));
        $this->saveProduct($product, [$row + ['stock' => null]])->assertOk()->assertJsonPath('data.variants.0.stock', null);
        $this->assertNull($this->rawStock($somsa));
        $this->openedOrder($this->openPos($this->waiter, $this->table, 2, ['items' => [$this->line($somsa, 1500)]]));
        $this->saveProduct($product, [$row + ['stock' => '']])->assertOk();
        $this->assertNull($this->rawStock($somsa));

        // A piece dish counts whole pieces, on an existing variant too
        $this->saveProduct($product, [$row + ['stock' => 1.5]])->assertUnprocessable()
            ->assertJsonPath('errors', ['variants.0.stock' => ["Donali taomning qoldig'i butun son bo'lishi kerak."]]);
        $this->saveProduct($product, [$row + ['stock' => -1]])->assertUnprocessable();
        $this->assertNull($this->rawStock($somsa));
    }

    private function taken(int|OrderItem $item): ?string
    {
        return DB::table('order_items')->where('id', $item instanceof OrderItem ? $item->id : $item)->value('stock_taken');
    }

    private function checkoutOf(ProductVariant $variant, int $quantity): Order
    {
        return app(CreateOrderAction::class)->execute(
            $this->customer,
            [['variant_id' => $variant->uuid, 'quantity' => $quantity]],
            ['store_id' => $this->store->id, 'type' => 'pickup', 'payment_method' => 'cash', 'branch_id' => $this->branch->id],
        );
    }

    public function test_lines_sold_without_a_count_give_nothing_back_once_the_owner_switches_the_count_on(): void
    {
        $product = $this->ownerProduct('Ko\'k choy', [['name' => 'Choynak', 'price' => 5000]]);
        $tea = $product->variants()->firstOrFail();
        $free = $this->makeVariant($this->makeProduct('Laqqa', ['weight_mode' => 'raw']), '180000', [
            'name' => 'Mangal', 'unit' => 'kg', 'quantity_step' => '0.1', 'min_quantity' => '0.5', 'stock' => null,
        ]);

        // Sold while not under stock control: 10 at the till, 7 online, a fish estimated at 3 kg
        $order = $this->openedOrder($this->openPos($this->waiter, $this->room, 4, ['items' => [$this->line($tea, 10)]]));
        $item = OrderItem::where('order_id', $order->id)->firstOrFail();
        $online = $this->checkoutOf($tea, 7);
        $fishOrder = $this->openedOrder($this->openPos($this->waiter, $this->tapchan, 2, ['items' => [$this->line($free, '3')]]));
        $fishLine = OrderItem::where('order_id', $fishOrder->id)->firstOrFail();
        $this->assertNull($this->taken($item));
        $this->assertNull($this->taken($online->items()->firstOrFail()));

        // The owner counts what is on the shelf: 5 teapots, 2 kg of fish
        $this->saveProduct($product, [['id' => $tea->id, 'name' => 'Choynak', 'price' => 5000, 'stock' => 5]])->assertOk();
        DB::table('product_variants')->where('id', $free->id)->update(['stock' => 2]);

        // None of those lines took anything from that count, so none gives anything back to it
        $this->pos($this->waiter, 'POST', "/pos/orders/{$order->uuid}/items/{$item->id}/void", ['version' => 1])->assertOk();
        $this->assertSame('5.000', $this->rawStock($tea));
        $this->setStatus($online, $this->manager, 'canceled')->assertOk();
        $this->assertSame('5.000', $this->rawStock($tea));
        $this->pos($this->waiter, 'POST', "/pos/orders/{$fishOrder->uuid}/items/{$fishLine->id}/weight", ['version' => $this->versionOf($fishOrder), 'quantity' => '1'])->assertOk();
        $this->assertSame('2.000', $this->rawStock($free));
        $this->assertNull($this->taken($fishLine));

        // Weighed again heavier while under stock control: only the difference is taken now, and only that comes back
        $token = $this->approval('orders.void_item', $this->manager);
        $this->pos($this->waiter, 'POST', "/pos/orders/{$fishOrder->uuid}/items/{$fishLine->id}/weight", ['version' => $this->versionOf($fishOrder), 'quantity' => '1.5', 'approval_token' => $token])->assertOk();
        $this->assertSame('1.500', $this->rawStock($free));
        $this->assertSame('0.500', $this->taken($fishLine));
        $this->pos($this->waiter, 'POST', "/pos/orders/{$fishOrder->uuid}/items/{$fishLine->id}/void", ['version' => $this->versionOf($fishOrder)])->assertOk();
        $this->assertSame('2.000', $this->rawStock($free));
    }

    public function test_a_line_gives_back_exactly_what_it_took_through_void_cancel_refund_and_reweigh(): void
    {
        $product = $this->ownerProduct('Somsa', [['name' => 'Dona', 'price' => 8000, 'stock' => 20]]);
        $somsa = $product->variants()->firstOrFail();
        $row = ['id' => $somsa->id, 'name' => 'Dona', 'price' => 8000];

        // Two rounds: 3 unsent, 4 sent to the kitchen
        $order = $this->openedOrder($this->openPos($this->waiter, $this->room, 4, ['items' => [$this->line($somsa, 3)]]));
        $first = OrderItem::where('order_id', $order->id)->firstOrFail();
        $second = (int) $this->pos($this->manager, 'POST', "/pos/orders/{$order->uuid}/rounds", ['version' => 1, 'send' => true, 'items' => [$this->line($somsa, 4)]])
            ->assertOk()->json('data.items.1.id');
        $this->assertSame('13.000', $this->rawStock($somsa));
        $this->assertSame(['3.000', '4.000'], [$this->taken($first), $this->taken($second)]);

        // One of the two voided, cooked (no restock): nothing back. Then the order is canceled: the unsent 3 come back
        // once, the voided line stays out
        $this->pos($this->manager, 'POST', "/pos/orders/{$order->uuid}/items/{$second}/void", ['version' => $this->versionOf($order), 'reason' => 'Kuydi'])->assertOk();
        $this->assertSame('13.000', $this->rawStock($somsa));
        $this->pos($this->manager, 'POST', "/pos/orders/{$order->uuid}/cancel", ['version' => $this->versionOf($order), 'reason' => 'Mehmon ketdi'])->assertOk();
        $this->assertSame('16.000', $this->rawStock($somsa));
        $this->assertNull($this->taken($first));

        // The marketplace: 2 taken; the count is switched off and on again meanwhile; the cancel returns those 2
        $online = $this->checkoutOf($somsa, 2);
        $this->assertSame('2.000', $this->taken($online->items()->firstOrFail()));
        $this->saveProduct($product, [$row + ['stock' => null]])->assertOk();
        $untracked = $this->checkoutOf($somsa, 6);
        $this->saveProduct($product, [$row + ['stock' => 50]])->assertOk();
        $this->setStatus($untracked, $this->manager, 'canceled')->assertOk();
        $this->assertSame('50.000', $this->rawStock($somsa));
        $this->setStatus($online, $this->manager, 'canceled')->assertOk();
        $this->assertSame('52.000', $this->rawStock($somsa));

        // A delivered order refunded: the food is gone, nothing comes back
        $delivered = $this->checkoutOf($somsa, 2);
        $delivered->forceFill(['status' => OrderStatus::DELIVERED->value])->save();
        $admin = \App\Models\User::create(['name' => 'Root', 'phone' => '+998900000779', 'role' => \App\Enums\UserRole::SUPER_ADMIN->value, 'password' => bcrypt('a-long-test-phrase')]);
        app(OrderStatusService::class)->refund($delivered->fresh(), $admin, 'Taom sifatsiz edi');
        $this->assertSame('50.000', $this->rawStock($somsa));

        // The fish (100 kg): the estimate, lighter, heavier, then voided: all of what it holds comes back
        $fishOrder = $this->openedOrder($this->openPos($this->waiter, $this->table, 2, ['items' => [$this->line($this->fish, '1.5')]]));
        $fish = OrderItem::where('order_id', $fishOrder->id)->firstOrFail();
        $weigh = fn (string $kg, array $extra = []) => $this->pos($this->waiter, 'POST', "/pos/orders/{$fishOrder->uuid}/items/{$fish->id}/weight", ['version' => $this->versionOf($fishOrder), 'quantity' => $kg] + $extra)->assertOk();
        $this->assertSame(['98.500', '1.500'], [$this->rawStock($this->fish), $this->taken($fish)]);
        $weigh('1.35');
        $this->assertSame(['98.650', '1.350'], [$this->rawStock($this->fish), $this->taken($fish)]);
        $weigh('2', ['approval_token' => $this->approval('orders.void_item', $this->manager)]);
        $this->assertSame(['98.000', '2.000'], [$this->rawStock($this->fish), $this->taken($fish)]);
        $this->pos($this->waiter, 'POST', "/pos/orders/{$fishOrder->uuid}/items/{$fish->id}/void", ['version' => $this->versionOf($fishOrder)])->assertOk();
        $this->assertSame('100.000', $this->rawStock($this->fish));
    }

    public function test_an_owners_stock_change_is_audited_and_an_unchanged_price_is_not(): void
    {
        $product = $this->ownerProduct('Somsa', [['name' => 'Dona', 'price' => 8000]]);
        $somsa = $product->variants()->firstOrFail();
        $row = ['id' => $somsa->id, 'name' => 'Dona', 'price' => 8000];
        $logs = fn () => \App\Models\AuditLog::where('action', 'product.stock_changed')->orderBy('id')->get();

        // Saved without a stock, or with the stock it has: nothing to record; the same price is no price change
        $this->saveProduct($product, [$row])->assertOk();
        $this->saveProduct($product, [$row + ['stock' => null]])->assertOk();
        $this->assertCount(0, $logs());
        $this->assertSame(0, \App\Models\AuditLog::where('action', 'product.price_changed')->count());

        // Set, refilled, cleared
        $this->saveProduct($product, [$row + ['stock' => 5]])->assertOk();
        $this->saveProduct($product, [$row + ['stock' => 5]])->assertOk();
        $this->saveProduct($product, [$row + ['stock' => 40]])->assertOk();
        $this->saveProduct($product, [$row + ['stock' => '']])->assertOk();

        $this->assertSame([[null, '5.000'], ['5.000', '40.000'], ['40.000', null]], $logs()->map(fn ($log) => [$log->before['stock'] ?? null, $log->after['stock'] ?? null])->all());
        $log = $logs()->first();
        $this->assertSame($this->owner->id, $log->user_id);
        $this->assertSame($this->store->id, $log->store_id);
        $this->assertSame((int) $somsa->id, (int) $log->model_id);
        $this->assertSame(['product' => 'Somsa', 'variant' => 'Dona', 'product_id' => $product->id], $log->payload_json);
        $this->assertSame(0, \App\Models\AuditLog::where('action', 'product.price_changed')->count());

        // A real price change is still recorded
        $this->saveProduct($product, [['price' => 9000] + $row])->assertOk();
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'product.price_changed')->count());
    }

    // The migration's own DDL (down() and up() again): as the schema owner where the roles are split (M4)
    #[AsSchemaOwner]
    public function test_the_stock_taken_migration_adds_a_nullable_column_and_old_lines_took_nothing(): void
    {
        /** @var Migration $migration */
        $migration = require database_path('migrations/2026_12_13_100000_add_stock_taken_to_order_items_table.php');
        $order = $this->openedOrder($this->openPos($this->waiter, $this->room, 4, ['items' => [$this->line($this->shashlik, 3)]]));

        $migration->down();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('order_items', 'stock_taken'));
        $migration->up();
        $migration->up(); // running it again changes nothing

        $column = DB::selectOne("SELECT is_nullable, column_default, data_type, numeric_scale FROM information_schema.columns WHERE table_name = 'order_items' AND column_name = 'stock_taken'");
        $this->assertSame(['YES', null, 'numeric', 3], [$column->is_nullable, $column->column_default, $column->data_type, $column->numeric_scale]);
        // A line from before the column: it took none, so a void gives nothing back
        $item = OrderItem::where('order_id', $order->id)->firstOrFail();
        $this->assertNull($this->taken($item));
        $this->pos($this->waiter, 'POST', "/pos/orders/{$order->uuid}/items/{$item->id}/void", ['version' => 1])->assertOk();
        $this->assertSame('997.000', $this->rawStock($this->shashlik));
    }

    // The migration's own DDL (down() and up() again): as the schema owner where the roles are split (M4)
    #[AsSchemaOwner]
    public function test_the_migration_makes_the_column_nullable_and_switches_existing_rows_to_untracked(): void
    {
        /** @var Migration $migration */
        $migration = require database_path('migrations/2026_12_12_100000_make_product_variant_stock_nullable.php');

        DB::table('product_variants')->where('id', $this->tea->id)->update(['stock' => null]);
        $migration->down();
        $this->assertSame('NO', DB::selectOne("SELECT is_nullable FROM information_schema.columns WHERE table_name = 'product_variants' AND column_name = 'stock'")->is_nullable);
        // Down: untracked rows became sellable numbers again, never 0 ("tugadi")
        $this->assertSame('999.000', $this->rawStock($this->tea));

        DB::table('product_variants')->where('id', $this->tea->id)->update(['stock' => '999.000']);
        DB::table('product_variants')->where('id', $this->bread->id)->update(['stock' => '0.000']);
        DB::table('product_variants')->where('id', $this->fish->id)->update(['stock' => '12.500']);

        $migration->up();
        $migration->up(); // running it again changes nothing

        $column = DB::selectOne("SELECT is_nullable, column_default FROM information_schema.columns WHERE table_name = 'product_variants' AND column_name = 'stock'");
        $this->assertSame('YES', $column->is_nullable);
        $this->assertNull($column->column_default);
        foreach ([$this->tea, $this->bread, $this->fish] as $variant) {
            $this->assertNull($this->rawStock($variant));
        }
        // The check constraint is still there, and still refuses a negative number
        $this->assertNotNull(DB::selectOne("SELECT 1 FROM pg_constraint WHERE conname = 'product_variants_stock_non_negative'"));
        try {
            DB::transaction(fn () => DB::table('product_variants')->where('id', $this->tea->id)->update(['stock' => -1]));
            $this->fail('A negative stock was stored');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertStringContainsString('product_variants_stock_non_negative', $e->getMessage());
        }
    }
}
