<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\IdempotencyKey;
use App\Models\MenuBatch;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * P1-21 under real concurrency: forked processes, each with its own database connection, place orders at the same
 * moment. A batch never sells more than is left (and never goes negative), and duplicate checkouts with one
 * Idempotency-Key create one order. The fixtures are committed (no RefreshDatabase: the children must see them) and
 * removed again in tearDown.
 */
class MenuConcurrencyTest extends TestCase
{
    use \Tests\Support\PurgesStores;
    use OrderLifecycleFixtures;
    use MenuFixtures;
    use AuditLogCleanup;

    private string $dir;

    /** @var list<User> */
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }

        $this->artisan('migrate', ['--force' => true]);
        $this->setUpLifecycleStore();
        $this->dir = sys_get_temp_dir() . '/rizqim-concurrency-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $userIds = User::where('store_id', $this->store->id)->pluck('id')
                ->merge(collect($this->users)->pluck('id'))->push($this->customer->id)->unique()->all();
            $orderIds = Order::withTrashed()->where('store_id', $this->store->id)->pluck('id')->all();

            NotificationLog::whereIn('order_id', $orderIds)->orWhereIn('user_id', $userIds)->delete();
            IdempotencyKey::where('actor_type', 'user')->whereIn('actor_id', $userIds)->delete();
            $categoryId = $this->product->category_id;
            $this->purgeStores([$this->store->id], $userIds);
            Category::whereKey($categoryId)->forceDelete();
        }

        if (isset($this->dir) && is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }

        parent::tearDown();
    }

    public function test_concurrent_orders_never_take_more_than_the_batch_has(): void
    {
        $osh = $this->makeProduct('Osh', ['batch_tracked' => true]);
        // Two variants: their stock rows are locked separately, so only the batch row stands between the buyers
        $portion = $this->makeVariant($osh, '55000', ['name' => '1 porsiya']);
        $small = $this->makeVariant($osh, '45000', ['name' => '1 porsiya (b)']);
        $batch = MenuBatch::create([
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'product_id' => $osh->id,
            'quantity_produced' => '4', 'quantity_left' => '4', 'started_at' => now(),
        ]);

        $buyers = [];
        for ($i = 0; $i < 7; $i++) {
            $buyers[] = $this->users[] = $this->makeCustomer();
        }

        $statuses = $this->race($buyers, fn (User $buyer, int $i) => $this->order(
            [['variant_id' => ($i % 2 ? $small : $portion)->uuid, 'quantity' => 1]], [], $buyer,
        ), fn () => MenuBatch::whereKey($batch->id)->lockForUpdate()->first());

        sort($statuses);
        $this->assertSame([201, 201, 201, 201, 422, 422, 422], $statuses);
        $this->assertSame('0.000', $batch->fresh()->getRawOriginal('quantity_left'));
        $this->assertSame(4, Order::where('store_id', $this->store->id)->count());
        $this->assertSame('4.000', (string) DB::table('order_items')->where('batch_id', $batch->id)->sum('batch_quantity'));
    }

    /** @return array{0: ProductVariant, 1: list<MenuBatch>} a "qozon bo'yicha" dish with these open pots */
    private function pots(string $name, string ...$quantities): array
    {
        $dish = $this->makeProduct($name, ['batch_tracked' => true]);

        return [$this->makeVariant($dish, '55000', ['name' => '1 porsiya', 'stock' => null]), array_map(fn (string $quantity) => MenuBatch::create([
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'product_id' => $dish->id,
            'quantity_produced' => $quantity, 'quantity_left' => $quantity, 'started_at' => now(),
        ]), $quantities)];
    }

    private function buyers(int $count): array
    {
        return array_map(fn () => $this->users[] = $this->makeCustomer(), range(1, $count));
    }

    public function test_the_last_portions_of_two_pots_are_sold_once_and_carts_in_any_order_do_not_deadlock(): void
    {
        [$osh, [$osh1, $osh2]] = $this->pots('Osh', '2', '2');
        [$somsa, [$somsa1, $somsa2]] = $this->pots('Somsa', '2', '2');

        $statuses = $this->race($this->buyers(7), fn (User $buyer, int $i) => $this->order($i % 2
            ? [['variant_id' => $osh->uuid, 'quantity' => 1], ['variant_id' => $somsa->uuid, 'quantity' => 1]]
            : [['variant_id' => $somsa->uuid, 'quantity' => 1], ['variant_id' => $osh->uuid, 'quantity' => 1]], [], $buyer),
            fn () => MenuBatch::whereKey($somsa1->id)->lockForUpdate()->first());

        sort($statuses);
        $this->assertSame([201, 201, 201, 201, 422, 422, 422], $statuses);
        foreach ([$osh1, $osh2, $somsa1, $somsa2] as $pot) {
            $this->assertSame('0.000', $pot->fresh()->getRawOriginal('quantity_left'));
            $this->assertSame('2.000', (string) DB::table('order_items')->where('batch_id', $pot->id)->sum('batch_quantity'));
        }
    }

    public function test_sales_new_pots_and_tugadi_at_once_keep_every_pots_count_and_do_not_deadlock(): void
    {
        [$osh, [$first, $second]] = $this->pots('Osh', '3', '3');
        $actors = [...$this->buyers(5), $this->owner, $this->owner];

        $statuses = $this->race($actors, fn (User $actor, int $i) => match ($i) {
            5 => $this->actingAs($actor, 'sanctum')->postJson("/api/v1/owner/batches/{$first->id}/close", ['empty' => true]),
            6 => $this->actingAs($actor, 'sanctum')->postJson('/api/v1/owner/batches', ['branch_id' => $this->branch->id, 'product_id' => $osh->product_id, 'quantity' => 2]),
            default => $this->order([['variant_id' => $osh->uuid, 'quantity' => 1]], [], $actor),
        }, fn () => MenuBatch::whereKey($second->id)->lockForUpdate()->first());

        $this->assertSame([200, 201], array_slice($statuses, 5));
        $this->assertSame([], array_diff($statuses, [200, 201, 422]), implode(',', $statuses));
        $pots = MenuBatch::where('product_id', $osh->product_id)->orderBy('id')->get();
        $this->assertCount(3, $pots);
        $sold = fn (MenuBatch $pot) => \App\Support\Quantity::of((string) DB::table('order_items')->where('batch_id', $pot->id)->sum('batch_quantity'));
        $this->assertSame(count(array_filter(array_slice($statuses, 0, 5), fn (int $status) => $status === 201)), $pots->sum(fn (MenuBatch $pot) => $sold($pot)->toNumber()));
        foreach ($pots as $pot) {
            if ($pot->id !== $first->id) {
                $this->assertSame((string) $pot->quantity_produced, $sold($pot)->plus($pot->left())->toString());
            }
        }
        $this->assertSame('0.000', $first->fresh()->getRawOriginal('quantity_left'));
        $this->assertNotNull($first->fresh()->closed_at);
    }

    public function test_customers_and_a_till_racing_for_the_last_portions_never_take_the_same_one(): void
    {
        [$osh, [$pot]] = $this->pots('Osh', '2');
        $actors = [...$this->buyers(4), $this->owner, $this->owner, $this->owner];

        $statuses = $this->race($actors, fn (User $actor, int $i) => $i < 4
            ? $this->order([['variant_id' => $osh->uuid, 'quantity' => 1]], [], $actor)
            : $this->actingAs($actor, 'sanctum')->postJson('/api/v1/pos/orders', [
                'branch_id' => $this->branch->id, 'channel' => 'pos_takeaway', 'items' => [['variant_id' => $osh->uuid, 'quantity' => 1]],
            ], ['Idempotency-Key' => (string) \Illuminate\Support\Str::uuid()]),
            fn () => MenuBatch::whereKey($pot->id)->lockForUpdate()->first());

        // The till always sells; customers only what the count still held for them
        $this->assertSame([201, 201, 201], array_slice($statuses, 4));
        $customers = count(array_filter(array_slice($statuses, 0, 4), fn (int $status) => $status === 201));
        $this->assertLessThanOrEqual(2, $customers);
        $this->assertSame([], array_diff($statuses, [201, 422]));
        $lines = DB::table('order_items')->where('batch_id', $pot->id)->get(['batch_quantity', 'batch_taken']);
        $this->assertCount(3 + $customers, $lines);
        $this->assertEquals(2, $lines->sum(fn (object $line) => (float) ($line->batch_taken ?? $line->batch_quantity)));
        $this->assertSame('0.000', $pot->fresh()->getRawOriginal('quantity_left'));
    }

    public function test_a_sale_that_waited_for_tugadi_is_refused_and_one_before_it_is_kept(): void
    {
        [$osh, [$pot]] = $this->pots('Osh', '10');
        $sell = fn (User $buyer) => $this->order([['variant_id' => $osh->uuid, 'quantity' => 1]], [], $buyer);
        $this->assertSame([201], $this->race($this->buyers(1), $sell, fn () => null));

        // Tugadi holds the pot; the sales wait for it and find no pot
        $statuses = $this->race($this->buyers(2), $sell, fn () => app(\App\Services\Catalog\BatchService::class)->close($pot, $this->owner, true));

        $this->assertSame([422, 422], $statuses);
        $this->assertSame('0.000', $pot->fresh()->getRawOriginal('quantity_left'));
        $this->assertSame('1.000', (string) DB::table('order_items')->where('batch_id', $pot->id)->sum('batch_quantity'));
    }

    public function test_a_cancel_that_waited_for_a_reopening_gives_its_portions_back(): void
    {
        [$osh, [$pot]] = $this->pots('Osh', '10');
        $this->assertSame([201], $this->race($this->buyers(1), fn (User $buyer) => $this->order([['variant_id' => $osh->uuid, 'quantity' => 3]], [], $buyer), fn () => null));
        $batches = app(\App\Services\Catalog\BatchService::class);
        $batches->close($pot, $this->owner, true);

        // The cancel reads the pot as closed while its reopening is not committed yet
        $order = Order::where('store_id', $this->store->id)->firstOrFail();
        $statuses = $this->race([$this->owner], fn () => $this->setStatus($order, $this->owner, 'canceled'), fn () => $batches->reopen($pot, $this->owner));

        $this->assertSame([200], $statuses);
        $this->assertNull($pot->fresh()->closed_at);
        $this->assertSame('10.000', $pot->fresh()->getRawOriginal('quantity_left'));
    }

    public function test_one_new_pot_sent_twice_at_the_same_moment_is_one_pot(): void
    {
        [$osh] = $this->pots('Osh');
        $statuses = $this->race([$this->owner, $this->owner, $this->owner], fn (User $actor) => $this->actingAs($actor, 'sanctum')->postJson('/api/v1/owner/batches', [
            'branch_id' => $this->branch->id, 'product_id' => $osh->product_id, 'quantity' => 40,
        ]), fn () => \App\Models\Product::whereKey($osh->product_id)->lockForUpdate()->first());

        $this->assertSame([201, 201, 201], $statuses);
        $this->assertSame(1, MenuBatch::where('product_id', $osh->product_id)->count());
    }

    public function test_concurrent_duplicates_with_one_idempotency_key_create_one_order(): void
    {
        $customer = $this->users[] = $this->makeCustomer();
        $headers = ['Idempotency-Key' => 'double-tap-' . uniqid()];
        $items = [['variant_id' => $this->variant->uuid, 'quantity' => 1]];

        // The parent holds the variant's row: the first request stays in progress while the others arrive
        $statuses = $this->race(array_fill(0, 4, $customer), fn (User $buyer) => $this->order($items, [], $buyer, $headers),
            fn () => ProductVariant::whereKey($this->variant->id)->lockForUpdate()->first(), true);

        $this->assertSame([201, 201, 201, 201], $statuses);
        $this->assertSame(1, Order::where('store_id', $this->store->id)->count());
        $this->assertSame(9, $this->variant->fresh()->stock);

        $bodies = array_map(fn (int $i) => json_decode((string) file_get_contents("{$this->dir}/body-{$i}"), true), range(0, 3));
        $this->assertCount(1, array_unique(array_map(fn (array $body) => $body['data']['order_uuid'], $bodies)));
        $this->assertSame(3, count(array_filter(range(0, 3), fn (int $i) => file_get_contents("{$this->dir}/replayed-{$i}") === 'true')));
    }

    public function test_concurrent_stops_of_one_item_make_one_entry(): void
    {
        // P1-34 review: staff stopping the same item at the same instant get one entry and no 500 (updateOrCreate's
        // createOrFirst retries the unique violation inside a savepoint)
        $body = ['type' => 'variant', 'id' => $this->variant->id, 'branch_id' => $this->branch->id, 'reason' => 'tugadi'];
        // Every child sends at the same instant
        $at = microtime(true) + 0.4;

        $statuses = $this->race(array_fill(0, 6, $this->owner), function (User $owner) use ($body, $at) {
            time_sleep_until(max($at, microtime(true) + 0.001));

            return $this->actingAs($owner, 'sanctum')->postJson('/api/v1/owner/stop-list', $body);
        }, fn () => null);

        $this->assertSame([201, 201, 201, 201, 201, 201], $statuses);
        $this->assertSame(1, \App\Models\StopListEntry::where('branch_id', $this->branch->id)->count());
    }

    /**
     * Forks one child per actor; each waits for the row the parent holds locked, then sends its request at the same
     * moment as the others. Returns the HTTP statuses.
     *
     * @param  list<User>  $actors
     * @param  callable(User, int): \Illuminate\Testing\TestResponse  $request
     * @param  callable(): mixed  $hold  locks a row inside the parent's transaction
     * @return list<int>
     */
    private function race(array $actors, callable $request, callable $hold, bool $holdLonger = false): array
    {
        $pids = [];
        DB::beginTransaction();
        $hold();

        foreach ($actors as $i => $actor) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork failed');

            if ($pid === 0) {
                $this->runChild($i, fn () => $request($actor, $i));
            }

            $pids[] = $pid;
        }

        // Let every child reach the locked row (or the waiting key), then let them all go
        usleep($holdLonger ? 1_500_000 : 700_000);
        DB::commit();

        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        return array_map(fn (int $i) => (int) @file_get_contents("{$this->dir}/status-{$i}"), array_keys($actors));
    }

    /**
     * In the child: a connection of its own (the parent's socket is kept alive but never used or closed here), the
     * request, the result written to files, and an exit that skips PHPUnit's shutdown.
     */
    private function runChild(int $i, callable $request): never
    {
        static $inherited = [];

        try {
            $inherited[] = DB::connection()->getPdo();
            DB::purge();
            $this->app['auth']->forgetGuards();

            $response = $request();
            file_put_contents("{$this->dir}/status-{$i}", (string) $response->getStatusCode());
            file_put_contents("{$this->dir}/body-{$i}", (string) $response->getContent());
            file_put_contents("{$this->dir}/replayed-{$i}", (string) $response->headers->get('Idempotent-Replayed'));
        } catch (\Throwable $e) {
            file_put_contents("{$this->dir}/status-{$i}", '0');
            file_put_contents("{$this->dir}/error-{$i}", (string) $e);
        }

        DB::disconnect();
        posix_kill(getmypid(), SIGKILL);
        exit(0);
    }
}
