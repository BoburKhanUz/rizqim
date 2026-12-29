<?php

namespace Tests\Feature\Partner;

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Device;
use App\Models\IdempotencyKey;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase 8, H1-S2 under real concurrency (forked processes, each with its own connection, as AlertConcurrencyTest):
 * `expect_status` is compared under the order's lock, so of two people who decide on the same screen one wins and the
 * other changes nothing; so are `refund` and `paid_amount` (review M2). Fixtures are committed and removed in tearDown.
 */
class ExpectStatusConcurrencyTest extends TestCase
{
    use \Tests\Feature\AuditLogCleanup;
    use \Tests\Support\PurgesStores;
    use CancelMatrix;
    use PartnerFixtures;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }

        $this->artisan('migrate', ['--force' => true]);
        Http::fake();
        $this->setUpLifecycleStore();
        $this->dir = sys_get_temp_dir() . '/rizqim-expect-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $userIds = User::where('store_id', $this->store->id)->pluck('id')->push($this->customer->id)->all();
            IdempotencyKey::where('actor_type', 'user')->whereIn('actor_id', $userIds)->delete();
            NotificationLog::whereIn('user_id', $userIds)->delete();
            Device::whereIn('user_id', $userIds)->delete();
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

    public function test_a_cancel_that_waited_for_somebodys_accept_changes_nothing(): void
    {
        $order = $this->makeOrder(OrderStatus::NEW);
        // The request reads the order as `new` (the accept is not committed), then waits for its lock
        [$result] = $this->race(1, fn () => $this->decide($order, $this->owner, ['status' => 'canceled', 'reason' => 'other', 'expect_status' => 'new']),
            fn () => app(OrderStatusService::class)->transition($order, OrderStatus::ACCEPTED, $this->manager));

        $this->assertSame('409 stale accepted', $result);
        $this->assertSame(OrderStatus::ACCEPTED, $order->fresh()->status);
        $this->assertSame(0, OrderStatusHistory::where('order_id', $order->id)->where('status', 'canceled')->count());

        // Without the field the same request cancels what was just accepted, as before
        $order = $this->makeOrder(OrderStatus::NEW);
        [$result] = $this->race(1, fn () => $this->decide($order, $this->owner, ['status' => 'canceled', 'reason' => 'other']),
            fn () => app(OrderStatusService::class)->transition($order, OrderStatus::ACCEPTED, $this->manager));
        $this->assertSame(['200  canceled', OrderStatus::CANCELED], [$result, $order->fresh()->status]);
    }

    public function test_a_cancel_that_waited_for_a_payment_to_land_changes_nothing(): void
    {
        $unpaid = fn () => $this->orderWithMoney(OrderStatus::NEW, $this->moneyStates()['click, not paid'], ['order_type' => 'delivery'], 'STORE');
        // As a provider's callback: the order's lock, the payment and the order paid, all in one transaction
        $lands = function (Order $order): void {
            $order = Order::whereKey($order->id)->lockForUpdate()->sole();
            $order->payments()->update(['status' => 'paid', 'provider_transaction_id' => "click-{$order->id}"]);
            $order->update(['payment_status' => 'paid']);
        };
        $decided = ['status' => 'rejected', 'reason' => 'other', 'expect_status' => 'new'];

        // The preview said "nothing to give back"; the payment commits while the request waits for the order
        $order = $unpaid();
        [$result] = $this->race(1, fn () => $this->decide($order, $this->owner, $decided + ['refund' => 'none', 'paid_amount' => '0.00']), fn () => $lands($order));
        $this->assertSame('409 stale new', $result);
        $this->assertSame([OrderStatus::NEW, 'paid'], [$order->fresh()->status, $order->fresh()->payment_status->value]);
        $this->assertArrayNotHasKey('manual_refund_required', (array) $order->payments()->sole()->payload);

        // Without the two fields the order is rejected and the store owes the money, as before
        $order = $unpaid();
        [$result] = $this->race(1, fn () => $this->decide($order, $this->owner, $decided), fn () => $lands($order));
        $this->assertSame(['200  rejected', true], [$result, $order->payments()->sole()->payload['manual_refund_required']]);
    }

    public function test_an_accept_and_a_cancel_from_the_same_screen_one_wins(): void
    {
        $requests = [['status' => 'accepted', 'expect_status' => 'new'], ['status' => 'canceled', 'reason' => 'other', 'expect_status' => 'new']];
        for ($round = 0; $round < 5; $round++) {
            $order = $this->makeOrder(OrderStatus::NEW);
            $results = $this->race(2, fn (int $i) => $this->decide($order, $i === 0 ? $this->manager : $this->owner, $requests[$i]),
                fn () => Order::whereKey($order->id)->lockForUpdate()->first());
            $now = $order->fresh()->status->value;
            $won = $now === 'accepted' ? 0 : 1;
            $this->assertSame("200  {$now}", $results[$won], implode(' | ', $results));
            $this->assertSame("409 stale {$now}", $results[1 - $won], implode(' | ', $results));
            $this->assertSame(1, OrderStatusHistory::where('order_id', $order->id)->where('from_status', 'new')->count());
        }
    }

    /** The store decides about an order paid after its closing in the same second its customer cancels it. */
    public function test_an_accept_and_the_customers_own_cancel_of_a_paid_order_one_wins(): void
    {
        for ($round = 0; $round < 5; $round++) {
            $order = $this->orderWithMoney(OrderStatus::NEW, $this->moneyStates()['click, paid'], ['order_type' => 'delivery'], 'STORE');
            $order->forceFill(['store_decides_from' => now()->subMinute()])->save();
            $cancel = function () use ($order): string {
                $response = $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/cancel", ['reason' => 'customer_request']);

                return "{$response->status()} {$response->json('data.status')}";
            };
            $results = $this->race(2, fn (int $i) => $i === 0 ? $this->decide($order, $this->manager, ['status' => 'accepted']) : $cancel(),
                fn () => Order::whereKey($order->id)->lockForUpdate()->first());

            $accepted = $order->fresh()->status === OrderStatus::ACCEPTED;
            $this->assertStringStartsWith($accepted ? '200' : '422', $results[0], implode(' | ', $results));
            $this->assertSame($accepted ? '422' : '200 canceled', $results[1], implode(' | ', $results));
            // The money is marked to go back exactly when the order was cancelled
            $this->assertSame(!$accepted, !empty($order->payments()->sole()->payload['manual_refund_required']));
            $this->assertSame(1, OrderStatusHistory::where('order_id', $order->id)->where('from_status', 'new')->count());
        }
    }

    public function test_two_accepts_from_the_same_screen_are_one_accept(): void
    {
        $order = $this->makeOrder(OrderStatus::NEW);
        $results = $this->race(2, fn (int $i) => $this->decide($order, $i === 0 ? $this->manager : $this->owner, ['status' => 'accepted', 'expect_status' => 'new']),
            fn () => Order::whereKey($order->id)->lockForUpdate()->first());
        $this->assertSame(['200  accepted', '200  accepted'], $results);
        $this->assertSame(1, OrderStatusHistory::where('order_id', $order->id)->where('status', 'accepted')->count());
    }

    public function test_two_couriers_given_from_the_same_screen_one_is_assigned(): void
    {
        $couriers = [$this->courier, $this->makeStaff(\App\Enums\UserRole::COURIER, $this->branch)];
        $assign = function (Order $order, int $i, array $body) use ($couriers): string {
            $response = $this->actingAs($i === 0 ? $this->manager : $this->owner, 'sanctum')
                ->postJson("/api/v1/orders/{$order->uuid}/assign-courier", ['courier_id' => $couriers[$i]->id] + $body);

            return "{$response->status()} {$response->json('data.reason')} {$response->json('data.status')}";
        };
        for ($round = 0; $round < 3; $round++) {
            $order = $this->makeOrder(OrderStatus::READY, ['order_type' => 'delivery']);
            $results = $this->race(2, fn (int $i) => $assign($order, $i, ['expect_status' => 'ready']), fn () => Order::whereKey($order->id)->lockForUpdate()->first());
            $won = (int) $order->fresh()->courier_id === $couriers[0]->id ? 0 : 1;
            $this->assertSame(['200  courier_assigned', '409 stale courier_assigned'], [$results[$won], $results[1 - $won]]);
            $this->assertSame($couriers[$won]->id, (int) $order->fresh()->courier_id);
            $this->assertSame(1, OrderStatusHistory::where('order_id', $order->id)->where('status', 'courier_assigned')->count());
        }
    }

    private function decide(Order $order, User $person, array $body): string
    {
        $response = $this->actingAs($person, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/status", $body);

        return "{$response->status()} {$response->json('data.reason')} {$response->json('data.status')}";
    }

    /**
     * $count processes run $work while this one holds what $hold locked (or changed) in an open transaction.
     *
     * @return list<string> what each process answered
     */
    private function race(int $count, callable $work, callable $hold): array
    {
        $pids = [];
        DB::beginTransaction();
        $hold();

        for ($i = 0; $i < $count; $i++) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork failed');

            if ($pid === 0) {
                static $inherited = [];
                try {
                    $inherited[] = DB::connection()->getPdo();
                    DB::purge();
                    // The parent's open transaction is not the child's: what waits for a commit would wait for ever
                    $this->app['db.transactions']->rollback(DB::getDefaultConnection(), 0);
                    $this->app['auth']->forgetGuards();
                    $result = (string) $work($i);
                } catch (\Throwable $e) {
                    $result = 'error: ' . $e->getMessage();
                }
                file_put_contents("{$this->dir}/result-{$i}", $result);
                DB::disconnect();
                posix_kill(getmypid(), SIGKILL);
                exit(0);
            }

            $pids[] = $pid;
        }

        // Until every process waits for the lock (one that never does has answered without it: the test fails on that)
        $until = microtime(true) + 20;
        do {
            usleep(50_000);
            $waiting = (int) DB::scalar("select count(*) from pg_stat_activity where datname = current_database() and wait_event_type = 'Lock' and pid <> pg_backend_pid()");
        } while ($waiting < $count && microtime(true) < $until && count(glob("{$this->dir}/result-*") ?: []) < $count);
        DB::commit();

        $results = [];
        foreach ($pids as $i => $pid) {
            pcntl_waitpid($pid, $status);
            $results[] = trim((string) @file_get_contents("{$this->dir}/result-{$i}"));
            @unlink("{$this->dir}/result-{$i}");
        }

        return $results;
    }
}
