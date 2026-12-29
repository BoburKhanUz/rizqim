<?php

namespace Tests\Feature\Courier\Earnings;

use App\Domain\Courier\Contracts\CourierEarningsBook;
use App\Domain\Courier\Models\CourierEarning;
use App\Domain\Courier\Models\Delivery;
use App\Models\Category;
use App\Models\IdempotencyKey;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Courier\CourierAppFixtures;
use Tests\TestCase;

/**
 * Phase 7, K2-S4 under real concurrency (forked processes, each with its own connection, as CourierConcurrencyTest): two
 * completions of one delivery at once pay once. Fixtures are committed and removed in tearDown.
 */
class EarningsConcurrencyTest extends TestCase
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
        $this->setUpCourierApp(['pay_mode' => 'per_delivery', 'pay_amount' => '15000']);
        $this->phone = $this->phone($this->courier);
        $this->startShift($this->phone)->assertOk();
        $this->dir = sys_get_temp_dir() . '/rizqim-earnings-' . uniqid();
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

    /** The app's op and the Mini App's button at the same moment. */
    public function test_two_completions_at_once_pay_once(): void
    {
        foreach (range(1, 3) as $round) {
            $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
            $op = $this->op('delivered', $delivery);
            $results = $this->race(2, fn (int $i) => $i === 0
                ? (string) $this->sync($this->phone, [$op])->json('data.results.0.status')
                : (string) $this->actingAs($this->courier, 'sanctum')->postJson("/api/v1/orders/{$delivery->order->uuid}/complete")->getStatusCode(),
                fn () => Order::query()->whereKey($delivery->order_id)->lockForUpdate()->first());

            $this->assertContains($results[0], ['applied', 'duplicate'], json_encode($results) ?: '');
            $this->assertSame('15000.00', $delivery->refresh()->earning_amount);
            $this->assertSame(1, CourierEarning::query()->where('delivery_id', $delivery->id)->count());
            $shift = $this->shiftOf($this->courier);
            $this->assertSame([$round, bcmul('15000', (string) $round, 2)], [$shift->deliveries_count, $shift->earnings]);
        }
    }

    /** Past the order's lock: the unique index has the last word, and the one that lost adds nothing. */
    public function test_two_bookings_of_one_delivery_leave_one_row(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $delivery->update(['completed_at' => now()]);
        $at = microtime(true) + 0.6;
        $results = $this->race(2, function () use ($delivery, $at) {
            $fresh = Delivery::query()->findOrFail($delivery->id);
            time_sleep_until(max($at, microtime(true) + 0.001));

            return DB::transaction(function () use ($fresh) {
                $amount = app(CourierEarningsBook::class)->delivered($fresh->order, $fresh);
                usleep(200_000);
                // The transaction is usable after the refusal
                DB::selectOne('SELECT 1');

                return $amount ?? 'nothing';
            });
        }, fn () => null);

        sort($results);
        $this->assertSame(['15000.00', 'nothing'], $results);
        $this->assertSame(1, CourierEarning::query()->where('delivery_id', $delivery->id)->count());
    }

    /** Two managers press "paid" at the same moment, each with a key of their own. */
    public function test_two_people_marking_the_days_paid_pay_once(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(), 'picked_up');
        $this->act($this->phone, 'delivered', $delivery);
        $day = now('Asia/Tashkent')->toDateString();
        $results = $this->race(2, function (int $i) use ($day) {
            $answer = $this->actingAs([$this->owner, $this->manager][$i], 'sanctum')->postJson("/api/v1/dispatch/earnings/{$this->courier->id}/paid", ['from' => $day, 'to' => $day, 'amount' => '15000'],
                ['Idempotency-Key' => (string) \Illuminate\Support\Str::uuid()]);

            return (string) ($answer->json('data.reason') ?? $answer->json('data.paid'));
        }, fn () => CourierEarning::query()->where('delivery_id', $delivery->id)->lockForUpdate()->first());

        sort($results);
        $this->assertSame(['15000.00', 'already_paid'], $results);
        $this->travel(1)->minutes();

        // And the mark is undone once, by whoever of them is first
        $mark = CourierEarning::query()->where('delivery_id', $delivery->id)->firstOrFail()->paid_at->toJSON();
        $results = $this->race(2, function (int $i) use ($mark) {
            $answer = $this->actingAs([$this->owner, $this->manager][$i], 'sanctum')->postJson("/api/v1/dispatch/earnings/{$this->courier->id}/unpaid", ['paid_at' => $mark, 'amount' => '15000', 'reason' => 'Adashib'],
                ['Idempotency-Key' => (string) \Illuminate\Support\Str::uuid()]);

            return (string) ($answer->json('data.reason') ?? $answer->json('data.unpaid'));
        }, fn () => CourierEarning::query()->where('delivery_id', $delivery->id)->lockForUpdate()->first());

        sort($results);
        $this->assertSame(['15000.00', 'not_paid'], $results);
        $this->assertSame(1, \App\Models\AuditLog::query()->where('action', 'courier_earnings.paid_undone')->count());
    }

    /**
     * As CourierConcurrencyTest::race(): $count children on connections of their own while the parent holds $hold's row.
     *
     * @param  callable(int): string  $work
     * @param  callable(): mixed  $hold
     * @return list<string>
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

        usleep(700_000);
        DB::commit();

        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        return array_map(fn (int $i) => (string) @file_get_contents("{$this->dir}/result-{$i}"), range(0, $count - 1));
    }
}
