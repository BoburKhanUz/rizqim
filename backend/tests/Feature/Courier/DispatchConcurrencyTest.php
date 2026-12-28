<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Dispatch\DeliveryOffers;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\IdempotencyKey;
use App\Models\Order;
use App\Models\OrderAssignment;
use App\Models\User;
use App\Services\Admin\System\FeatureFlagAdmin;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 7, K1-S2: the staff, the clock and the courier at the same moment, each on a connection of their own. Whoever wins,
 * one courier has the order (the order, its delivery and its one current assignment name the same person), and no offer is
 * left with a courier who is not on shift.
 */
class DispatchConcurrencyTest extends TestCase
{
    use \Tests\Support\PurgesStores;
    use CourierAppFixtures;
    use DispatchRequests;
    use \Tests\Feature\AuditLogCleanup;

    private string $dir;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $phone;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }

        $this->artisan('migrate', ['--force' => true]);
        $this->setUpCourierApp();
        $this->phone = $this->phone($this->courier);
        $this->other = $this->makeStaff(UserRole::COURIER, $this->branch);
        $this->dir = sys_get_temp_dir() . '/rizqim-dispatch-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $userIds = User::where('store_id', $this->store->id)->pluck('id')->push($this->customer->id)->all();
            IdempotencyKey::where('actor_type', 'user')->whereIn('actor_id', $userIds)->delete();
            DB::table('personal_access_tokens')->whereIn('tokenable_id', $userIds)->delete();
            DB::table('features')->where('scope', \Laravel\Pennant\Feature::serializeScope($this->store))->delete();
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

    private function lock(Delivery $delivery): void
    {
        Order::query()->whereKey($delivery->order_id)->lockForUpdate()->first();
    }

    /** One courier has the order, by every row that says who. */
    private function assertOneCourier(Delivery $delivery): void
    {
        $order = $delivery->refresh()->order->refresh();
        $current = OrderAssignment::query()->where('order_id', $order->id)->where('is_current', true)->pluck('courier_id')->map(fn ($id) => (int) $id)->all();
        $this->assertSame($order->courier_id === null ? [] : [(int) $order->courier_id], $current);
        $this->assertSame($order->courier_id, $delivery->courier_id, $delivery->state->value);
    }

    /**
     * Decision 3: an offer that meets the end of the shift goes on at once. The order is held: the assignment waits for it
     * with its courier chosen, the shift ends meanwhile.
     */
    public function test_an_offer_and_the_end_of_the_shift_at_once_leave_no_offer_with_nobody(): void
    {
        foreach (range(1, 3) as $round) {
            $this->startShift($this->phone)->assertOk();
            $order = $this->deliveryOrder(OrderStatus::READY);
            $results = $this->race(2, fn (int $i) => (string) ($i === 0
                ? $this->actingAs($this->manager, 'sanctum')->postJson("/api/v1/orders/{$order->uuid}/assign-courier", ['courier_id' => $this->courier->id])
                : $this->api($this->phone, 'POST', 'shift/end'))->getStatusCode(), fn () => $round === 2
                    ? CourierShift::query()->open()->where('courier_id', $this->courier->id)->lockForUpdate()->first()
                    : Order::query()->whereKey($order->id)->lockForUpdate()->first());

            $this->assertSame('200', $results[1], json_encode($results) ?: '');
            $this->assertNull(CourierShift::query()->open()->where('courier_id', $this->courier->id)->first());
            $delivery = $this->deliveryOf($order);
            if ($delivery !== null) {
                $this->assertFalse($delivery->state->value === 'offered' && $delivery->courier_id === (int) $this->courier->id, 'an offer nobody is there to answer');
                $this->assertOneCourier($delivery);
            }
        }
    }

    public function test_an_accept_and_a_reassignment_at_once(): void
    {
        $this->startShift($this->phone)->assertOk();
        foreach (range(1, 3) as $round) {
            $delivery = $this->assigned();
            $results = $this->race(2, fn (int $i) => (string) ($i === 0
                ? $this->api($this->phone, 'POST', "deliveries/{$delivery->uuid}/accept")
                : $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $this->other->id]))->getStatusCode(), fn () => $this->lock($delivery));

            $this->assertSame('200', $results[1], json_encode($results) ?: '');
            $this->assertContains($results[0], ['200', '404', '409']);
            $this->assertOneCourier($delivery);
            $this->assertSame((int) $this->other->id, (int) $delivery->courier_id);
        }
    }

    /** The version the manager saw decides: food that left meanwhile is not given away unseen. */
    public function test_a_pickup_and_a_reassignment_of_what_the_manager_saw_at_once(): void
    {
        $this->startShift($this->phone)->assertOk();
        foreach (range(1, 3) as $round) {
            $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
            $op = $this->op('picked_up', $delivery);
            $results = $this->race(2, fn (int $i) => $i === 0
                ? (string) $this->sync($this->phone, [$op])->json('data.results.0.status')
                : (string) $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $this->other->id, 'version' => $delivery->version])->getStatusCode(), fn () => $this->lock($delivery));

            $this->assertOneCourier($delivery);
            $this->assertContains([...$results, $delivery->state->value, (int) $delivery->courier_id], [
                ['applied', '409', 'picked_up', (int) $this->courier->id],
                ['rejected', '200', $delivery->state->value, (int) $this->other->id],
            ], json_encode($results) ?: '');
            $this->assertFalse($delivery->handover_pending);
            $this->setStatus($delivery->order->refresh(), $this->owner, 'canceled');
        }
    }

    public function test_two_managers_reassign_at_once_and_one_courier_has_it(): void
    {
        $third = $this->makeStaff(UserRole::COURIER, $this->branch);
        $delivery = $this->assigned();
        $results = $this->race(2, fn (int $i) => (string) $this->dispatch($i === 0 ? $this->manager : $this->owner, 'POST', "deliveries/{$delivery->uuid}/reassign",
            ['courier_id' => $i === 0 ? $this->other->id : $third->id, 'version' => $delivery->version])->getStatusCode(), fn () => $this->lock($delivery));

        sort($results);
        $this->assertSame(['200', '409'], $results);
        $this->assertOneCourier($delivery);
    }

    public function test_an_accept_at_the_moment_the_offer_runs_out(): void
    {
        $this->startShift($this->phone)->assertOk();
        foreach (range(1, 3) as $round) {
            $delivery = $this->assigned();
            Delivery::query()->whereKey($delivery->id)->update(['offer_expires_at' => now()->subSecond()]);
            $results = $this->race(3, fn (int $i) => $i === 0
                ? (string) $this->api($this->phone, 'POST', "deliveries/{$delivery->uuid}/accept")->getStatusCode()
                : (string) app(DeliveryOffers::class)->run()['expired'], fn () => $this->lock($delivery));

            $this->assertOneCourier($delivery);
            // Accepted by the courier, or gone on (once): never both
            $mine = $delivery->courier_id === (int) $this->courier->id;
            $this->assertSame($mine ? ['200', 0] : [$results[0], 1], [$results[0], (int) $results[1] + (int) $results[2]], json_encode($results) ?: '');
            $this->assertSame($mine, $results[0] === '200');
            if ($mine) {
                $this->assertSame('accepted', $delivery->state->value);
            }
        }
    }

    /**
     * Review of K1-S1: a shift started while the store's app is switched off is not left open. The switch waits for the
     * flag's row, the shift starts meanwhile.
     */
    public function test_a_shift_started_while_the_flag_goes_off_is_not_left_open(): void
    {
        $scope = \Laravel\Pennant\Feature::serializeScope($this->store);
        $results = $this->race(2, fn (int $i) => $i === 0
            ? json_encode(app(FeatureFlagAdmin::class)->set($this->store, 'courier_app', false)['before'])
            : (string) $this->startShift($this->phone)->getStatusCode(), fn () => DB::table('features')->where('name', 'courier_app')->where('scope', $scope)->lockForUpdate()->first());

        // It did start: the flag was on until the switch went through
        $this->assertSame(['true', '200'], $results);
        $this->assertSame([0, 1], [CourierShift::query()->open()->count(), CourierShift::query()->count()]);
    }

    /**
     * Forks `$count` children that each run `$work` on a connection of their own while the parent holds the row `$hold`
     * locked (for $holdUs); returns what each returned.
     *
     * @param  callable(int): string  $work
     * @param  callable(): mixed  $hold
     * @return list<string>
     */
    private function race(int $count, callable $work, callable $hold, int $holdUs = 700_000): array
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
