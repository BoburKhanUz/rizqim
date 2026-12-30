<?php

namespace Tests\Feature\Fleet;

use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\Models\FleetEntry;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PlatformRole;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderLedgerReversal;
use App\Models\Payment;
use App\Models\StoreTransaction;
use App\Models\StoreWalletTransaction;
use App\Models\User;
use App\Services\Admin\Orders\RefundRequestService;
use App\Services\Finance\SettlementRecoveryService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\AccessFixtures;
use Tests\Feature\AdminFixtures;
use Tests\TestCase;

/**
 * Two connections bring the same order, or give it back, at the same moment (forked processes; the staff's requests are
 * bound to their store by row-level security, whose role has no right on RIZQIM's own tables): one charge, one earning,
 * one reversal. The parent holds the store's row meanwhile, so both are inside before either commits.
 */
class FleetMoneyConcurrencyTest extends TestCase
{
    use \Tests\Support\PurgesStores;
    use AccessFixtures;
    use AdminFixtures;

    private string $dir;

    /** @var list<User> */
    private array $people = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }
        $this->artisan('migrate', ['--force' => true]);
        config(['fleet.enabled' => true]);
        $this->setUpLifecycleStore();
        $this->people[] = User::create(['name' => 'Yetkazuvchi', 'phone' => '+998901110088', 'password' => bcrypt('x')]);
        $this->dir = sys_get_temp_dir() . '/rizqim-fleet-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $people = [...array_map(fn (User $user) => $user->id, $this->people), $this->customer->id];
            $staff = User::where('store_id', $this->store->id)->pluck('id')->all();
            DB::table('notification_logs')->whereIn('user_id', [...$people, ...$staff])->orWhereIn('order_id', Order::withoutGlobalScopes()->withTrashed()->where('store_id', $this->store->id)->select('id'))->delete();
            DB::table('personal_access_tokens')->whereIn('tokenable_id', [...$people, ...$staff])->delete();
            $this->purgeAsOwner('ALTER TABLE fleet_entries DISABLE TRIGGER USER');
            DB::table('fleet_entries')->whereIn('courier_id', $people)->delete();
            DB::table('fleet_assignments')->whereIn('courier_id', $people)->delete();
            $this->purgeAsOwner('ALTER TABLE fleet_entries ENABLE TRIGGER USER');
            $category = $this->product->category_id;
            $this->purgeStores([$this->store->id], $people);
            Category::whereKey($category)->forceDelete();
        }
        if (isset($this->dir) && is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    private function onItsWay(string $owner = 'PLATFORM'): Order
    {
        $order = $this->makeOrder(OrderStatus::ON_THE_WAY, [
            'courier_id' => $this->people[0]->id, 'payment_method' => 'click', 'payment_owner' => $owner, 'payment_status' => PaymentStatus::PAID->value,
            'total_price' => '112000.00', 'delivery_price' => '12000.00', 'commission_rate' => '10.00', 'commission_amount' => '10000.00', 'commission_channel' => 'rizqim_courier',
            'delivery_by' => 'rizqim', 'delivery_fee_breakdown' => ['delivery_by' => 'rizqim', 'courier_share' => '85.00'],
        ]);
        Payment::create(['order_id' => $order->id, 'store_id' => $order->store_id, 'merchant_scope' => Payment::merchantScopeOf($order), 'provider' => 'click',
            'provider_transaction_id' => 'click-' . Str::random(12), 'amount' => $order->total_price, 'status' => PaymentStatus::PAID->value, 'paid_at' => now()]);
        Delivery::query()->create(['store_id' => $order->store_id, 'order_id' => $order->id, 'state' => 'picked_up', 'picked_up_at' => now(), 'assigned_at' => now(),
            'courier_id' => $this->people[0]->id, 'courier_kind' => CourierKind::FLEET]);

        return $order;
    }

    private function member(PlatformRole $role): User
    {
        return $this->people[] = $this->makeMember($role);
    }

    /** @param  list<\Closure(): mixed>  $work  each in a process and a connection of its own; the store's row is held until all are in */
    private function atOnce(array $work): void
    {
        $pids = [];
        DB::beginTransaction();
        DB::table('stores')->where('id', $this->store->id)->lockForUpdate()->first();
        foreach ($work as $i => $one) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork failed');
            if ($pid === 0) {
                $this->child($i, $one);
            }
            $pids[] = $pid;
        }
        usleep(900_000);
        DB::commit();
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }
        foreach (array_keys($work) as $i) {
            $this->assertSame('ok', @file_get_contents("{$this->dir}/{$i}"), (string) @file_get_contents("{$this->dir}/{$i}"));
        }
    }

    /** As every caller of the bookings does: the order's row first. */
    private function underLock(Order $order, \Closure $work): \Closure
    {
        return fn () => DB::transaction(fn () => $work(Order::query()->whereKey($order->id)->lockForUpdate()->sole()));
    }

    private function child(int $i, \Closure $work): never
    {
        static $inherited = [];
        try {
            $inherited[] = DB::connection()->getPdo();
            DB::purge();
            $this->app['auth']->forgetGuards();
            $work();
            file_put_contents("{$this->dir}/{$i}", 'ok');
        } catch (\Throwable $e) {
            file_put_contents("{$this->dir}/{$i}", (string) $e);
        }
        DB::disconnect();
        posix_kill(getmypid(), SIGKILL);
        exit(0);
    }

    /** @return array{0: int, 1: int, 2: string} the charges, the earnings, what is left to the store */
    private function booked(Order $order): array
    {
        $charges = StoreWalletTransaction::where('order_id', $order->id)->where('type', 'delivery_service')->count()
            + StoreTransaction::where('order_id', $order->id)->where('type', 'delivery_service')->where('amount', '>', 0)->count();

        return [$charges, FleetEntry::query()->where('order_id', $order->id)->count(),
            Money::of((string) StoreWalletTransaction::where('order_id', $order->id)->sum('amount'))->minus((string) StoreTransaction::where('order_id', $order->id)->sum('amount'))->toString()];
    }

    public function test_two_who_deliver_at_once_charge_the_fee_once(): void
    {
        foreach (['PLATFORM' => '90000.00', 'STORE' => '-22000.00'] as $owner => $left) {
            $order = $this->onItsWay($owner);
            // Two of the staff press at once, and the payment's own booking comes a third time
            $press = fn (string $token) => fn () => $this->bearerJson('POST', "/api/v1/orders/{$order->uuid}/status", $token, ['status' => 'delivered'])->assertOk();
            $this->atOnce([$press($this->manager->createToken('t')->plainTextToken), $press($this->owner->createToken('t')->plainTextToken),
                $this->underLock($order, fn (Order $order) => app(SettlementRecoveryService::class)->settleLatePayment($order))]);
            $this->assertNull($order->refresh()->settlement_failed_at, (string) $order->settlement_error);
            $this->assertSame([1, 1, $left], $this->booked($order), $owner);
            $this->assertSame(['10200.00', '1800.00'], array_values(array_map('strval', Delivery::query()->where('order_id', $order->id)->sole()->only(['courier_pay', 'platform_part']))));
        }
    }

    public function test_two_who_give_it_back_at_once_do_it_once(): void
    {
        [$asker, $approver, $other] = [$this->member(PlatformRole::OPERATOR), $this->member(PlatformRole::FINANCE), $this->member(PlatformRole::FINANCE)];
        foreach ([['112000', null, false, '0.00', '12000.00'], ['12000', 'delivery_fee', false, '90000.00', '12000.00'], ['112000', null, true, '90000.00', '112000.00']] as [$amount, $kind, $fault, $left, $platform]) {
            $order = $this->onItsWay();
            app(\App\Services\Order\OrderStatusService::class)->transition($order, OrderStatus::DELIVERED, null);
            $this->assertSame([1, 1, '90000.00'], $this->booked($order));
            $request = app(RefundRequestService::class)->request($order->fresh(), $asker, $amount, 'Qaytarish', $kind, $fault);
            $approve = fn (User $member) => function () use ($request, $member) {
                try {
                    app(RefundRequestService::class)->approve($request->fresh(), $member, null);
                } catch (\App\Services\Admin\Orders\AdminOrderException) {
                    // The other one was first
                }
            };
            $this->atOnce([$approve($approver), $approve($other), $this->underLock($order, fn (Order $order) => app(SettlementRecoveryService::class)->book($order))]);
            $this->assertSame([1, 1, $left], $this->booked($order), "{$amount} {$kind}");
            $this->assertSame($platform, OrderLedgerReversal::where('order_id', $order->id)->sole()->components['platform']);
        }
    }
}
