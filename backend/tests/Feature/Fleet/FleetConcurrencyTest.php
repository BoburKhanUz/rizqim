<?php

namespace Tests\Feature\Fleet;

use App\Domain\Courier\Models\DeliveryDecline;
use App\Domain\Fleet\FleetAssignments;
use App\Domain\Fleet\FleetCouriers;
use App\Domain\Fleet\Models\FleetAssignment;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\IdempotencyKey;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\StaffPhoneLoginService;
use App\Support\Tenancy\TenantRls;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Feature\AuditLogCleanup;
use Tests\Support\PurgesStores;
use Tests\TestCase;

/**
 * FleetAssignments under real concurrency (forked processes, each with its own connection, as CourierConcurrencyTest): one courier
 * for an order, one order for a courier, an answer against the end of its offer, a block against a pickup, two shifts of one person.
 */
class FleetConcurrencyTest extends TestCase
{
    use AuditLogCleanup;
    use FleetFixtures;
    use PurgesStores;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }
        $this->artisan('migrate', ['--force' => true]);
        $this->setUpFleet();
        $this->dir = sys_get_temp_dir() . '/rizqim-fleet-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $stores = array_filter([$this->store->id, $this->other->id ?? null]);
            $fleet = User::query()->where('role', 'fleet_courier')->pluck('id')->all();
            $userIds = [...User::query()->whereIn('store_id', $stores)->pluck('id')->all(), $this->customer->id, ...$fleet];
            $this->purgeAsOwner('ALTER TABLE fleet_entries DISABLE TRIGGER USER');
            // Those of a courier; the zones with their prices and the payouts are not written here
            foreach (array_diff(array_reverse(TenantRls::PLATFORM_ONLY), ['fleet_zones', 'fleet_tariffs', 'fleet_payout_lists', 'fleet_payouts', 'fleet_payout_entries']) as $table) {
                DB::table($table)->whereIn('courier_id', $fleet)->delete();
            }
            $this->purgeAsOwner('ALTER TABLE fleet_entries ENABLE TRIGGER USER');
            // Of no store: purgeStores() does not find them
            $this->withoutAuditLogGuard(fn () => DB::table('audit_logs')->where('action', 'like', 'fleet.courier%')->delete());
            IdempotencyKey::query()->where('actor_type', 'user')->whereIn('actor_id', $userIds)->delete();
            DB::table('personal_access_tokens')->whereIn('tokenable_id', $userIds)->delete();
            DB::table('features')->whereIn('scope', [Feature::serializeScope($this->store), Feature::serializeScope($this->other)])->delete();
            $categoryId = $this->product->category_id;
            $this->purgeStores($stores, $userIds);
            Category::query()->whereKey($categoryId)->forceDelete();
        }
        if (isset($this->dir) && is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    public function test_two_couriers_and_one_order(): void
    {
        $second = $this->phone($this->fleetCourier());
        $this->work()->assertOk();
        $this->work($second)->assertOk();
        $order = $this->rizqimOrder();
        $results = $this->race(2, fn (int $i) => $this->offer($order, $i === 0 ? $this->rizqim : $second['user'])->name, fn () => $this->lock($order));
        sort($results);
        $this->assertSame(['OFFERED', 'ORDER_REFUSED'], $results);
        $this->assertSame([1, ['offered']], [FleetAssignment::query()->count(), $this->events($this->deliveryOf($order))]);
    }

    /** Two searches of two stores find the same courier: fleet_assignments_courier_live_unique lets one through, whole. */
    public function test_two_orders_of_two_stores_and_one_courier(): void
    {
        $this->work()->assertOk();
        $orders = [$this->rizqimOrder(), $this->rizqimOrder(OrderStatus::PREPARING, true)];
        $at = microtime(true) + 0.9;
        $results = $this->race(2, function (int $i) use ($orders, $at) {
            time_sleep_until(max($at, microtime(true) + 0.001));

            return $this->offer($orders[$i])->name;
        }, fn () => null);
        $refused = array_search('COURIER_REFUSED', $results, true);
        $this->assertIsInt($refused, json_encode($results) ?: '');
        $this->assertSame('OFFERED', $results[1 - $refused]);
        $this->assertSame([1, null], [FleetAssignment::query()->count(), $this->deliveryOf($orders[$refused])]);
    }

    /** The search gives up while the courier says yes: one of the two happened, whole. */
    public function test_an_acceptance_and_the_end_of_its_offer(): void
    {
        $seen = [];
        foreach (range(1, 4) as $round) {
            $courier = $this->phone($this->fleetCourier());
            $this->work($courier)->assertOk();
            $order = $this->rizqimOrder();
            $this->offer($order, $courier['user']);
            $delivery = $this->deliveryOf($order);
            $results = $this->race(2, function (int $i) use ($order, $delivery, $courier, $round) {
                // Who comes first changes with the round
                usleep($i === $round % 2 ? 150_000 : 0);

                return $i === 0 ? (string) $this->fleet($courier, 'POST', "deliveries/{$delivery->uuid}/accept")->getStatusCode()
                    : (app(FleetAssignments::class)->release($order) ? 'released' : 'late');
            }, fn () => $this->lock($order));
            $delivery->refresh();
            $seen[] = $state = [$results[0], $results[1], $delivery->state->value, $order->refresh()->courier_id !== null, $this->mirrored($delivery)];
            $this->assertContains($state, [
                ['200', 'late', 'accepted', true, ['accepted']],
                ['409', 'released', 'released', false, ['released']],
            ], json_encode($results) ?: '');
        }
        $this->assertNotSame([], $seen);
    }

    /** Pressed in time, heard too late: the clock of the server decides, and the order goes on to the next. */
    public function test_an_acceptance_that_waited_past_the_end(): void
    {
        $this->work()->assertOk();
        $order = $this->rizqimOrder();
        $this->offer($order, null, 1);
        $delivery = $this->deliveryOf($order);
        $results = $this->race(2, function (int $i) use ($delivery) {
            if ($i === 0) {
                return (string) $this->fleet($this->rizqimPhone, 'POST', "deliveries/{$delivery->uuid}/accept")->json('data.reason');
            }
            usleep(1_200_000);

            return (string) app(FleetAssignments::class)->tick()['expired'];
        }, fn () => $this->lock($order), 1_600_000);
        $this->assertContains($results[0], ['offer_expired', 'not_assigned']);
        $this->assertSame(['1', 'released', null, ['released'], 1], [$results[1], $delivery->refresh()->state->value, $order->refresh()->courier_id, $this->mirrored($delivery), DeliveryDecline::query()->count()]);
    }

    /** Blocked while they take the food: it left with them, or it did not and the order is the store's. */
    public function test_a_block_and_a_pickup(): void
    {
        foreach (range(1, 4) as $round) {
            $courier = $this->phone($this->fleetCourier());
            $delivery = $this->taken(null, $courier);
            $op = $this->op('picked_up', $delivery);
            $results = $this->race(2, function (int $i) use ($courier, $op, $round) {
                usleep($i === $round % 2 ? 150_000 : 0);
                if ($i === 1) {
                    app(FleetCouriers::class)->block($courier['user'], null, 'Shikoyat');

                    return 'blocked';
                }
                $answer = $this->fleetSync($courier, [$op]);

                return $answer->getStatusCode() === 200 ? $answer->json('data.results.0.status') : (string) $answer->getStatusCode();
            }, fn () => $this->lock($delivery->order));
            $delivery->refresh();
            $order = $delivery->order->refresh();
            $this->assertSame('blocked', $results[1]);
            if ($results[0] === 'applied') {
                $this->assertSame(['picked_up', (int) $courier['user']->id, 'on_the_way', ['carrying']], [$delivery->state->value, $delivery->courier_id, $order->status->value, $this->mirrored($delivery)]);
            } else {
                $this->assertContains($results[0], ['rejected', '401']);
                $this->assertSame(['released', null, null, ['released']], [$delivery->state->value, $delivery->courier_id, $order->courier_id, $this->mirrored($delivery)]);
            }
            // With the food in hand the session lives until it is brought (FleetFinishingTest)
            $this->assertSame($results[0] === 'applied' ? 1 : 0, DB::table('personal_access_tokens')->where('tokenable_id', $courier['user']->id)->count());
        }
    }

    public function test_two_shifts_of_one_person_at_once(): void
    {
        $phone = '+998931234567';
        app(StaffPhoneLoginService::class)->vouch($this->courier, $phone);
        $store = $this->phone($this->courier->refresh());
        $fleet = $this->phone($this->fleetCourier(true, $phone));
        $at = microtime(true) + 0.9;
        $results = $this->race(2, function (int $i) use ($store, $fleet, $at) {
            time_sleep_until(max($at, microtime(true) + 0.001));

            return (string) ($i === 0 ? $this->startShift($store) : $this->work($fleet))->getStatusCode();
        }, fn () => null);
        sort($results);
        $this->assertSame(['200', '409'], $results);
    }

    private function lock(Order $order): void
    {
        Order::query()->whereKey($order->id)->lockForUpdate()->first();
    }

    /**
     * CourierConcurrencyTest::race(): $count children, each on a connection of its own, while the parent holds what $hold locks.
     *
     * @param  callable(int): string  $work
     * @param  callable(): mixed  $hold
     * @return list<string>
     */
    private function race(int $count, callable $work, callable $hold, int $holdUs = 700_000): array
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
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
                    $this->app['auth']->forgetGuards();
                    $result = $work($i);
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
        usleep($holdUs);
        DB::commit();
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        return array_map(fn (int $i) => (string) @file_get_contents("{$this->dir}/result-{$i}"), range(0, $count - 1));
    }
}
