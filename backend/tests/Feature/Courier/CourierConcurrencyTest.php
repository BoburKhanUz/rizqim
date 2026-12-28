<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Models\CourierOp;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\IdempotencyKey;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 7, K1-S1 under real concurrency (forked processes, each with its own connection, as PosBookingConcurrencyTest):
 * one shift, one accept, one hand-over, and an order's lock held by somebody else. Fixtures are committed and removed in
 * tearDown.
 */
class CourierConcurrencyTest extends TestCase
{
    use \Tests\Support\PurgesStores;
    use CourierAppFixtures;
    use \Tests\Feature\AuditLogCleanup;

    private string $dir;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $phone;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }

        $this->artisan('migrate', ['--force' => true]);
        $this->setUpCourierApp();
        $this->phone = $this->phone($this->courier);
        $this->dir = sys_get_temp_dir() . '/rizqim-courier-' . uniqid();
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

    public function test_parallel_starts_open_one_shift(): void
    {
        $spare = $this->phone($this->courier);
        $at = microtime(true) + 0.5;
        $results = $this->race(4, function (int $i) use ($at, $spare) {
            time_sleep_until(max($at, microtime(true) + 0.001));

            return (string) $this->startShift($i < 3 ? $this->phone : $spare)->getStatusCode();
        }, fn () => null);

        // The three calls of one phone agree; the other phone lost, or they did
        $this->assertContains($results, [['200', '200', '200', '409'], ['409', '409', '409', '200']]);
        $this->assertSame(1, CourierShift::query()->count());
    }

    /** The courier goes on with a shift that waits (signed out, signed in again) while the block commits: the block wins. */
    public function test_a_shift_that_waits_is_not_given_back_to_a_courier_blocked_meanwhile(): void
    {
        $this->startShift($this->phone)->assertOk();
        $shift = $this->shiftOf($this->courier);
        $shift->update(['needs_reassign' => true]);
        $results = $this->race(1, fn () => (string) $this->startShift($this->phone)->getStatusCode(), function () use ($shift) {
            // Uncommitted: the request reads an account that is not blocked, and then waits for the shift
            User::query()->whereKey($this->courier->id)->update(['blocked_at' => now()]);
            CourierShift::query()->whereKey($shift->id)->lockForUpdate()->first();
        });

        $this->assertSame(['401'], $results);
        $this->assertSame([true, true], [$shift->refresh()->isOpen(), $shift->needs_reassign]);
    }

    public function test_parallel_accepts_are_one_event(): void
    {
        $this->startShift($this->phone)->assertOk();
        $delivery = $this->assigned();
        $results = $this->race(3, fn () => $this->api($this->phone, 'POST', "deliveries/{$delivery->uuid}/accept")->getContent(), function () use ($delivery) {
            // The delivery's row too: an accept that did not wait for the order would have read `offered` by then
            $this->lock($delivery);
            Delivery::query()->whereKey($delivery->id)->lockForUpdate()->first();
        });

        $this->assertCount(1, array_unique($results), json_encode($results) ?: '');
        $this->assertStringContainsString('"state":"accepted","version":2', $results[0]);
        $this->assertSame(['offered', 'accepted'], $this->events($delivery));
    }

    public function test_one_batch_sent_twice_at_once_is_applied_once(): void
    {
        $this->startShift($this->phone)->assertOk();
        $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
        $ops = [$this->op('picked_up', $delivery), $this->op('delivered', $delivery)];
        $results = $this->race(2, fn () => implode(',', array_column($this->sync($this->phone, $ops)->json('data.results'), 'status')), fn () => $this->lock($delivery));

        sort($results);
        // Whoever came second waited for the first one's op row and read its stored answer
        foreach ([0, 1] as $op) {
            $of = array_map(fn (string $line) => explode(',', $line)[$op], $results);
            sort($of);
            $this->assertSame(['applied', 'duplicate'], $of, json_encode($results) ?: '');
        }
        $this->assertSame(['offered', 'accepted', 'picked_up', 'delivered'], $this->events($delivery));
        $this->assertSame(2, CourierOp::query()->count());
        $this->assertSame(1, $this->shiftOf($this->courier)->deliveries_count);
    }

    /**
     * Z7: somebody holds the order: `retry` for the op and for the later ones of that delivery (nothing stored), and the
     * other delivery of the batch goes on.
     */
    public function test_a_held_order_answers_retry_and_the_rest_goes_on(): void
    {
        $this->startShift($this->phone)->assertOk();
        $held = $this->bring($this->phone, $this->assigned(), 'accepted');
        $free = $this->bring($this->phone, $this->assigned(), 'accepted');
        $before = $this->events($held);
        $ops = [$this->op('picked_up', $held), $this->op('arrived', $held), $this->op('picked_up', $free)];
        config(['courier.sync.lock_timeout_ms' => 200]);
        $results = $this->race(1, fn () => implode(',', array_column($this->sync($this->phone, $ops)->json('data.results'), 'status')), fn () => $this->lock($held), 2_000_000);

        $this->assertSame(['retry,retry,applied'], $results);
        $this->assertSame($before, $this->events($held));
        $this->assertSame([$ops[2]['op_id']], CourierOp::query()->pluck('op_id')->all());
        $this->assertSame(['applied', 'applied', 'duplicate'], array_column($this->sync($this->phone, $ops)->json('data.results'), 'status'));
    }

    /**
     * The staff cancel while the courier's hand-over arrives: one of them wins, whole.
     */
    public function test_a_cancellation_and_a_hand_over_at_once_end_in_one_state(): void
    {
        $this->startShift($this->phone)->assertOk();
        foreach (range(1, 3) as $round) {
            $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
            $op = $this->op('delivered', $delivery);
            $results = $this->race(2, fn (int $i) => $i === 0
                ? implode(':', array_filter([($r = $this->sync($this->phone, [$op])->json('data.results.0'))['status'], $r['reason']]))
                : (string) $this->setStatus($delivery->order, $this->owner, 'canceled')->getStatusCode(), fn () => $this->lock($delivery));

            $delivery->refresh();
            $status = $delivery->order->refresh()->status;
            $this->assertContains([$results[0], $results[1], $status->value, $delivery->state->value], [
                ['applied', '422', OrderStatus::DELIVERED->value, 'delivered'],
                ['rejected:order_canceled', '200', OrderStatus::CANCELED->value, 'canceled'],
            ], json_encode($results) ?: '');
        }
    }

    /**
     * An end of the shift and a pickup (the Mini App's button): never an ended shift with food on the way that the end
     * should have seen, never an offer left behind.
     */
    public function test_an_end_of_the_shift_and_a_pickup_at_once(): void
    {
        foreach (range(1, 3) as $round) {
            $this->startShift($this->phone)->assertOk();
            $delivery = $this->bring($this->phone, $this->assigned(), 'accepted');
            $results = $this->race(2, fn (int $i) => (string) ($i === 0
                ? $this->api($this->phone, 'POST', 'shift/end')
                : $this->setStatus($delivery->order, $this->courier, 'on_the_way'))->getStatusCode(), fn () => $this->lock($delivery));

            $delivery->refresh();
            $open = $this->shiftOf($this->courier)->isOpen();
            if ($open) {
                $this->assertSame([['409', '200'], 'picked_up'], [$results, $delivery->state->value]);
                $this->setStatus($delivery->order, $this->owner, 'canceled')->assertOk();
                $this->api($this->phone, 'POST', 'shift/end')->assertOk();
            } else {
                $this->assertSame('200', $results[0]);
                $this->assertNotSame('200', $results[1]);
                $this->assertSame('released', $delivery->state->value);
            }
        }
    }

    private function lock(Delivery $delivery): void
    {
        Order::query()->whereKey($delivery->order_id)->lockForUpdate()->first();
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
