<?php

namespace Tests\Feature\PosBilling;

use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Billing\RefundService;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\IdempotencyKey;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\OrderRefundRequest;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\User;
use App\Services\Admin\Orders\AdminOrderException;
use App\Services\Admin\Orders\RefundRequestService;
use App\Services\Payment\StoreCashRefunds;
use App\Services\Payment\StoreOwnRefund;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\AdminFixtures;
use Tests\TestCase;

/**
 * Review LR, E2 under real concurrency (forked processes, each with its own connection, as ExpectStatusConcurrencyTest):
 * two roads to the same money at once. Whichever holds the order's row first is done and the other sees what it did; no
 * pair deadlocks, and the customer never gets more than they paid. Each pair in both orders (one road done and not yet
 * committed while the other comes), then the two let go together. Fixtures are committed and removed in tearDown.
 */
class OnlinePickupRefundRaceTest extends TestCase
{
    use \Tests\Feature\AuditLogCleanup;
    use \Tests\Support\PurgesStores;
    use AdminFixtures;
    use PosBillingFixtures;

    private string $dir;

    private User $operator;

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }

        $this->artisan('migrate', ['--force' => true]);
        Http::fake();
        $this->setUpPosBilling();
        $this->operator = $this->makeMember(twoFactor: false, attributes: ['email' => uniqid('race-a') . '@rizqim.test']);
        $this->boss = $this->makeMember(twoFactor: false, attributes: ['email' => uniqid('race-b') . '@rizqim.test']);
        $this->dir = sys_get_temp_dir() . '/rizqim-refund-race-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $userIds = User::where('store_id', $this->store->id)->pluck('id')->push($this->customer->id)->push($this->operator->id)->push($this->boss->id)->all();
            IdempotencyKey::where('actor_type', 'user')->whereIn('actor_id', $userIds)->delete();
            NotificationLog::whereIn('user_id', $userIds)->delete();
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

    public function test_the_tills_refund_and_rizqims_approval(): void
    {
        $this->openShift('500000');
        foreach (['refund first', 'approval first', 'together', 'together', 'together'] as $round) {
            [$order, $request] = $this->asked('50000');
            $payment = $this->taken($order);
            $roads = [fn () => $this->refund($payment), fn () => $this->approve($request)];
            $results = $this->both($round === 'approval first' ? array_reverse($roads) : $roads, $round === 'together' ? $order : null);
            $results = $round === 'approval first' ? array_reverse($results) : $results;

            $this->assertSame('done', $results[0], $round);
            $this->assertContains($results[1], match ($round) {
                'refund first' => ['amount_exceeds_refundable'],
                'approval first' => ['till_money'],
                default => ['amount_exceeds_refundable', 'till_money'],
            }, $round);
            $this->assertSame([OrderRefundRequest::PENDING, '50000.00'], [$request->refresh()->status, (string) PosRefund::where('order_id', $order->id)->sum('amount')]);
        }
    }

    public function test_the_tills_refund_and_a_mark_by_the_store(): void
    {
        $this->openShift('500000');
        foreach (['refund first', 'mark first', 'together', 'together', 'together'] as $round) {
            [$order] = $this->asked('50000');
            $payment = $this->taken($order);
            // A share approved before this change lies on the till's payment: the only way a mark could come at all
            $payment->update(['payload' => ['manual_refund_approved' => [['refund_request_id' => 1, 'amount' => '20000.00', 'approved_at' => now()->toIso8601String()]]]]);
            $roads = [fn () => $this->refund($payment), fn () => $this->mark($order)];
            $results = $this->both($round === 'mark first' ? array_reverse($roads) : $roads, $round === 'together' ? $order : null);
            $results = $round === 'mark first' ? array_reverse($results) : $results;

            $this->assertSame('done', $results[0], $round);
            $this->assertContains($results[1], match ($round) {
                'refund first' => ['nothing_to_return'],
                'mark first' => ['till_money'],
                default => ['nothing_to_return', 'till_money'],
            }, $round);
            $this->assertArrayNotHasKey(StoreOwnRefund::MANUAL_BY, $payment->refresh()->payload);
            $this->assertSame('50000.00', (string) PosRefund::where('order_id', $order->id)->sum('amount'));
        }
    }

    /** Cash no till took (a store without one): the store's mark and RIZQIM's second approval. */
    public function test_a_mark_by_the_store_and_rizqims_approval(): void
    {
        foreach (['mark first', 'approval first', 'together', 'together', 'together'] as $round) {
            [$order, $first] = $this->asked('20000');
            $this->assertSame('done', $this->approve($first));
            $second = app(RefundRequestService::class)->request($order, $this->operator, '10000', 'Yana');
            $roads = [fn () => $this->mark($order), fn () => $this->approve($second)];
            $results = $this->both($round === 'approval first' ? array_reverse($roads) : $roads, $round === 'together' ? $order : null);

            $this->assertSame(['done', 'done'], $results, $round);
            $payment = Payment::where('order_id', $order->id)->sole();
            $marked = StoreOwnRefund::returnedByHand($payment);
            // The mark covers what was decided when it was made; the rest is still owed, never lost and never twice
            $this->assertContains($marked->toString(), match ($round) {
                'mark first' => ['20000.00'],
                'approval first' => ['30000.00'],
                default => ['20000.00', '30000.00'],
            }, $round);
            $this->assertSame('30000.00', $marked->plus(StoreOwnRefund::leftByHand($payment))->toString());
            if (StoreOwnRefund::leftByHand($payment)->isPositive()) {
                $this->assertSame('done', $this->mark($order));
            }
            $this->assertSame('30000.00', StoreOwnRefund::returnedByHand($payment->refresh())->toString());
            $this->assertNotSame('done', $this->mark($order));
        }
    }

    public function test_the_till_takes_the_money_while_rizqim_approves_a_refund_of_it(): void
    {
        $this->openShift('500000');
        foreach (['payment first', 'approval first', 'together', 'together', 'together'] as $round) {
            [$order, $request] = $this->asked('50000');
            $bill = (string) $this->bill($order)->assertCreated()->json('data.bills.0.uuid');
            $roads = [fn () => $this->answer($this->pay($bill, [['tender' => 'cash', 'amount' => '50000']])), fn () => $this->approve($request)];
            $results = $this->both($round === 'approval first' ? array_reverse($roads) : $roads, $round === 'together' ? $order : null);
            $results = $round === 'approval first' ? array_reverse($results) : $results;

            $this->assertContains($results, match ($round) {
                'payment first' => [['done', 'till_money']],
                'approval first' => [['order_closed', 'done']],
                default => [['done', 'till_money'], ['order_closed', 'done']],
            }, $round . ': ' . implode(' | ', $results));
            $this->assertSame($results[0] === 'done' ? 1 : 0, Payment::where('order_id', $order->id)->whereNotNull('shift_id')->count());
        }
    }

    /** @return array{0: Order, 1: OrderRefundRequest} a cash pickup handed over unpaid, and a refund of it asked by RIZQIM */
    private function asked(string $amount): array
    {
        $order = $this->makeOrder(OrderStatus::READY, [
            'channel' => 'telegram', 'order_type' => 'pickup', 'payment_method' => 'cash', 'payment_status' => 'pending',
            'total_price' => '50000', 'subtotal' => '50000', 'commission_amount' => '5000', 'commission_rate' => '10',
        ]);
        $order->items()->delete();
        $this->line($order, 'Osh', '1', '50000');
        Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'provider' => 'cash', 'amount' => '50000', 'status' => 'pending']);
        app(\App\Services\Order\OrderStatusService::class)->transition($order, OrderStatus::DELIVERED, $this->manager);

        return [$order->refresh(), app(RefundRequestService::class)->request($order, $this->operator, $amount, 'Taom sovuq')];
    }

    private function taken(Order $order): Payment
    {
        $bill = (string) $this->bill($order)->assertCreated()->json('data.bills.0.uuid');
        $this->pay($bill, [['tender' => 'cash', 'amount' => '50000']])->assertOk();

        return Payment::where('order_id', $order->id)->whereNotNull('shift_id')->sole();
    }

    private function refund(Payment $payment): string
    {
        return $this->tried(fn () => app(RefundService::class)->refund($this->manager, $payment, Money::of('50000'), 'Taom sovuq', null, (string) \App\Models\PosShift::where('branch_id', $this->branch->id)->sole()->uuid, $this->till['device']));
    }

    private function approve(OrderRefundRequest $request): string
    {
        return $this->tried(fn () => app(RefundRequestService::class)->approve($request, $this->boss, null));
    }

    private function mark(Order $order): string
    {
        return $this->tried(fn () => app(StoreCashRefunds::class)->markByStore($order, $this->manager));
    }

    private function answer(\Illuminate\Testing\TestResponse $response): string
    {
        return $response->isSuccessful() ? 'done' : (string) $response->json('data.reason');
    }

    private function tried(callable $road): string
    {
        try {
            $road();

            return 'done';
        } catch (PosActionException|AdminOrderException $e) {
            return $e->reason;
        }
    }

    /**
     * Two roads at once. Without $together the first runs here, in a transaction still open while the second, in a process
     * of its own, comes to the same rows; with it both are processes of their own that wait for that order's row.
     *
     * @param  array{0: callable(): string, 1: callable(): string}  $roads
     * @return array{0: string, 1: string}
     */
    private function both(array $roads, ?Order $together): array
    {
        $results = [];
        DB::beginTransaction();
        if ($together !== null) {
            Order::whereKey($together->id)->lockForUpdate()->first();
        } else {
            $results[0] = array_shift($roads)();
        }
        $pids = [];
        foreach ($roads as $i => $road) {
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
                    $result = $road();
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

        // Until every process waits for a lock (one that never does answered without it: the assertions fail on that)
        $until = microtime(true) + 20;
        do {
            usleep(50_000);
            $waiting = (int) DB::scalar("select count(*) from pg_stat_activity where datname = current_database() and wait_event_type = 'Lock' and pid <> pg_backend_pid()");
        } while ($waiting < count($pids) && microtime(true) < $until && count(glob("{$this->dir}/result-*") ?: []) < count($pids));
        DB::commit();

        foreach ($pids as $i => $pid) {
            pcntl_waitpid($pid, $status);
            $results[] = trim((string) @file_get_contents("{$this->dir}/result-{$i}"));
            @unlink("{$this->dir}/result-{$i}");
        }

        return [$results[0], $results[1]];
    }
}
