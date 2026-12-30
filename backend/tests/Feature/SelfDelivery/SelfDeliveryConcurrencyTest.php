<?php

namespace Tests\Feature\SelfDelivery;

use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Device;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Courier\HooksFixtures;
use Tests\TestCase;

/** "Yo'lga chiqdi" pressed at the same moment by two people, and beside a courier who gets the order: forked processes, as ExpectStatusConcurrencyTest. */
class SelfDeliveryConcurrencyTest extends TestCase
{
    use \Tests\Feature\AuditLogCleanup;
    use \Tests\Support\PurgesStores;
    use HooksFixtures;
    use SelfDeliveryFixtures;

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
        $this->hands();
        $this->selfDelivery();
        $this->dir = sys_get_temp_dir() . '/rizqim-self-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $userIds = User::where('store_id', $this->store->id)->pluck('id')->push($this->customer->id)->all();
            NotificationLog::whereIn('user_id', $userIds)->delete();
            Device::whereIn('user_id', $userIds)->delete();
            $categoryId = $this->product->category_id;
            $this->courierApp(false);
            $this->selfDelivery(false);
            // A flag turned off leaves its row, and a later test would take it for its own store's
            DB::table('features')->where('scope', \Laravel\Pennant\Feature::serializeScope($this->store))->delete();
            $this->purgeStores([$this->store->id], $userIds);
            Category::whereKey($categoryId)->forceDelete();
        }
        if (isset($this->dir) && is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    public function test_of_two_who_press_at_once_one_carries_it_and_the_other_reads_who(): void
    {
        $people = [$this->cashier, $this->waiter];
        foreach ([false, true, false, true] as $app) {
            $this->courierApp($app);
            $order = $this->ready();
            $results = $this->race(2, fn (int $i) => $this->sends($order, $people[$i]), fn () => Order::whereKey($order->id)->lockForUpdate()->first());
            $won = (int) $order->refresh()->courier_id === $people[0]->id ? 0 : 1;
            $this->assertSame([$people[$won]->id, OrderStatus::ON_THE_WAY], [(int) $order->courier_id, $order->status], implode(' | ', $results));
            $this->assertSame('200  Buyurtma holati yangilandi.', $results[$won], implode(' | ', $results));
            $this->assertSame("200  Buyurtmani {$people[$won]->name} olib ketdi.", $results[1 - $won], implode(' | ', $results));
            $this->assertSame(1, OrderStatusHistory::where('order_id', $order->id)->where('status', 'on_the_way')->count());
            $this->assertSame($app ? 1 : 0, Delivery::where('order_id', $order->id)->where('self', true)->where('courier_id', $people[$won]->id)->count());
        }
    }

    public function test_an_order_given_to_a_courier_at_that_moment_stays_the_couriers(): void
    {
        foreach ([false, true] as $app) {
            $this->courierApp($app);
            $order = $this->ready();
            $gives = fn () => app(OrderStatusService::class)->transition($order->fresh(), OrderStatus::COURIER_ASSIGNED, $this->manager, ['courier_id' => $this->courier->id]);
            [$result] = $this->race(1, fn () => $this->sends($order, $this->waiter), $gives);
            $this->assertSame("409 stale Buyurtmaga kuryer biriktirilgan: {$this->courier->name}. Ekranni yangilang.", $result);
            $this->assertSame([$this->courier->id, OrderStatus::COURIER_ASSIGNED], [(int) $order->refresh()->courier_id, $order->status]);
        }
    }

    public function test_an_order_called_back_to_the_kitchen_at_that_moment_does_not_leave(): void
    {
        $order = $this->ready();
        [$result] = $this->race(1, fn () => $this->sends($order, $this->waiter), fn () => Order::whereKey($order->id)->update(['status' => 'preparing']));
        $this->assertStringStartsWith('409 stale', $result);
        $this->assertSame([null, OrderStatus::PREPARING], [$order->refresh()->courier_id, $order->status]);
    }

    private function sends(Order $order, User $person): string
    {
        $response = $this->actingAs($person, 'sanctum')->postJson("/api/v1/staff/orders/{$order->uuid}/status", ['status' => 'on_the_way']);

        return "{$response->status()} {$response->json('data.reason')} {$response->json('message')}";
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
