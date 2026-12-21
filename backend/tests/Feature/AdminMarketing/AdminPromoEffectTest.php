<?php

namespace Tests\Feature\AdminMarketing;

use App\Enums\OrderStatus;
use App\Enums\PlatformRole;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\User;
use App\Services\Admin\Marketing\PromoCodes;
use Illuminate\Cache\Events\RetrievingKey;
use Illuminate\Cache\Events\RetrievingManyKeys;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Sleep;
use Tests\Concerns\AsSchemaOwner;
use Tests\TestCase;

/**
 * T4 step 18 (owner answer Q9): what a promo code brought — `stats.new_customers` (customers whose first ever
 * delivered order on RIZQIM used the code) and `stats.returned_30d` (those of them who ordered again without a code
 * less than 30 days later), beside the usage numbers that were there before (unchanged). Counts only.
 */
class AdminPromoEffectTest extends TestCase
{
    use RefreshDatabase;
    use AdminMarketingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function order(User $user, string $at, ?PromoCode $code = null, OrderStatus $status = OrderStatus::DELIVERED, array $attributes = []): Order
    {
        $order = $this->makeOrder($status, ['user_id' => $user->id, 'promo_code_id' => $code?->id, 'discount' => $code ? '5000' : '0', 'total_price' => '45000'] + $attributes);
        $time = Carbon::parse($at, 'Asia/Tashkent')->utc();
        DB::table('orders')->where('id', $order->id)->update(['created_at' => $time, 'updated_at' => $time]);

        return $order->refresh();
    }

    /** @return array<string, mixed> the code's `stats` as the card gives them, read afresh (the 2-minute cache emptied) */
    private function stats(PromoCode $code): array
    {
        Cache::flush();

        return $this->adminJson('GET', "/marketing/promo-codes/{$code->id}", $this->signIn($this->makeMember(PlatformRole::VIEWER)))->assertOk()->json('data.stats');
    }

    public function test_a_new_customer_is_one_whose_first_ever_delivered_order_used_the_code(): void
    {
        $code = $this->makeCode(['code' => 'YANGI']);
        $other = $this->makeCode(['code' => 'BOSHQA']);

        // A: the first delivered order used the code: new
        $a = $this->makeCustomer();
        $this->order($a, '2026-10-01 12:00', $code);
        // B: an earlier delivered order, at another store, without a code: an old customer getting a discount
        $b = $this->makeCustomer();
        $elsewhere = \App\Models\Store::forceCreate(['name' => 'Boshqa', 'slug' => 'boshqa-' . uniqid(), 'status' => 'active', 'commission_rate' => 10]);
        $this->order($b, '2026-09-20 12:00', null, OrderStatus::DELIVERED, ['store_id' => $elsewhere->id, 'branch_id' => null]);
        $this->order($b, '2026-10-01 12:00', $code);
        // C: the earlier order was cancelled, another refunded: neither is a delivered order, so C is new
        $c = $this->makeCustomer();
        $this->order($c, '2026-09-20 12:00', null, OrderStatus::CANCELED);
        $this->order($c, '2026-09-21 12:00', null, OrderStatus::REFUNDED);
        $this->order($c, '2026-10-02 12:00', $code);
        // D: the code's order is not delivered (yet): nobody is new by it; counted as a use all the same
        $d = $this->makeCustomer();
        $this->order($d, '2026-10-03 12:00', $code, OrderStatus::NEW);
        // E: two delivered orders with the code: new once
        $e = $this->makeCustomer();
        $this->order($e, '2026-10-04 12:00', $code);
        $this->order($e, '2026-10-05 12:00', $code);
        // F: first delivered order with ANOTHER code, then this one: new for the other code only
        $f = $this->makeCustomer();
        $this->order($f, '2026-10-01 12:00', $other);
        $this->order($f, '2026-10-06 12:00', $code);
        // G: a cashier's POS order carries the cashier as its user: no customer order. G's first own order is new
        $g = $this->makeCustomer();
        $this->order($g, '2026-09-01 12:00', null, OrderStatus::DELIVERED, ['channel' => 'pos_hall']);
        $this->order($g, '2026-10-07 12:00', $code);
        // H: the first delivered order was soft-deleted
        $h = $this->makeCustomer();
        $this->order($h, '2026-09-01 12:00')->delete();
        $this->order($h, '2026-10-08 12:00', $code);

        $stats = $this->stats($code);
        // A, C, E, G, H
        $this->assertSame(5, $stats['new_customers']);
        $this->assertSame(0, $stats['returned_30d']);
        // The numbers that were there before are what they were: 9 standing orders of 8 customers
        $this->assertSame(['uses' => 9, 'unique_customers' => 8, 'discount_total' => '45000.00', 'gmv' => '405000.00'], array_slice($stats, 0, 4, true));
        $this->assertSame(['uses', 'unique_customers', 'discount_total', 'gmv', 'new_customers', 'returned_30d'], array_keys($stats));
        $this->assertSame(1, $this->stats($other)['new_customers']);

        // The first order refunded later: the customer is no longer one the code brought (current status)
        Order::where('user_id', $a->id)->update(['status' => OrderStatus::REFUNDED->value]);
        $this->assertSame(4, $this->stats($code)['new_customers']);

        // The list gives the same numbers, and a code without orders zeros
        $unused = $this->makeCode();
        Cache::flush();
        $rows = collect($this->adminJson('GET', '/marketing/promo-codes', $this->signIn($this->makeMember(PlatformRole::VIEWER)))->assertOk()->json('data.data'))->keyBy('id');
        $this->assertSame([4, 0], [$rows[$code->id]['stats']['new_customers'], $rows[$code->id]['stats']['returned_30d']]);
        $this->assertSame([1, 0], [$rows[$other->id]['stats']['new_customers'], $rows[$other->id]['stats']['returned_30d']]);
        $this->assertSame([0, 0], [$rows[$unused->id]['stats']['new_customers'], $rows[$unused->id]['stats']['returned_30d']]);
    }

    public function test_returned_means_a_delivered_order_without_a_code_within_thirty_days(): void
    {
        $code = $this->makeCode(['code' => 'QAYT']);
        $other = $this->makeCode(['code' => 'IKKI']);
        $first = '2026-10-01 12:00';

        // A: again without a code on day 29: returned
        $a = $this->makeCustomer();
        $this->order($a, $first, $code);
        $this->order($a, '2026-10-30 12:00');
        // B: a second before the 30 days are over: returned
        $b = $this->makeCustomer();
        $this->order($b, $first, $code);
        $this->order($b, '2026-10-31 11:59:59');
        // C: on day 31: not returned
        $c = $this->makeCustomer();
        $this->order($c, $first, $code);
        $this->order($c, '2026-11-01 12:00');
        // D: again, but with a code (this one, then another): not "without a code"
        $d = $this->makeCustomer();
        $this->order($d, $first, $code);
        $this->order($d, '2026-10-05 12:00', $code);
        $this->order($d, '2026-10-06 12:00', $other);
        // E: the second order was cancelled, or is still on its way: not a delivered order
        $e = $this->makeCustomer();
        $this->order($e, $first, $code);
        $this->order($e, '2026-10-05 12:00', null, OrderStatus::CANCELED);
        $this->order($e, '2026-10-06 12:00', null, OrderStatus::NEW);
        // F: came back twice: counted once
        $f = $this->makeCustomer();
        $this->order($f, $first, $code);
        $this->order($f, '2026-10-03 12:00');
        $this->order($f, '2026-10-04 12:00');
        // G: an old customer (not new by the code) who ordered again: not in either number
        $g = $this->makeCustomer();
        $this->order($g, '2026-09-01 12:00');
        $this->order($g, $first, $code);
        $this->order($g, '2026-10-02 12:00');
        // H: exactly 30 days later, to the second: the window is the 30 days after the first order, its end excluded
        $h = $this->makeCustomer();
        $this->order($h, $first, $code);
        $this->order($h, '2026-10-31 12:00:00');

        $stats = $this->stats($code);
        $this->assertSame(7, $stats['new_customers']);
        // A, B, F
        $this->assertSame(3, $stats['returned_30d']);
    }

    /**
     * The two numbers are kept for 2 minutes per code (a list page asks for many codes: one cache read for the page),
     * the usage numbers stay live; all the codes asked are computed in one query.
     */
    public function test_the_effect_is_cached_for_two_minutes(): void
    {
        $code = $this->makeCode();
        $a = $this->makeCustomer();
        $this->order($a, '2026-10-01 12:00', $code);
        $token = $this->signIn($this->makeMember(PlatformRole::VIEWER));
        $read = fn () => $this->adminJson('GET', "/marketing/promo-codes/{$code->id}", $token)->assertOk()->json('data.stats');

        $this->assertSame([1, 1], [$read()['uses'], $read()['new_customers']]);
        $this->order($this->makeCustomer(), '2026-10-02 12:00', $code);
        $this->assertSame([2, 1], [$read()['uses'], $read()['new_customers']]);
        $this->travel(PromoCodes::EFFECT_TTL + 1)->seconds();
        $this->assertSame([2, 2], [$read()['uses'], $read()['new_customers']]);

        // Three codes, one of them cached: one cache read for the three, one query for the two that are missing
        $second = $this->makeCode();
        $third = $this->makeCode();
        $this->order($this->makeCustomer(), '2026-10-03 12:00', $second);
        $queries = $this->effectQueries();
        $reads = 0;
        Event::listen(RetrievingManyKeys::class, function () use (&$reads) {
            $reads++;
        });
        Event::listen(RetrievingKey::class, fn (RetrievingKey $event) => $this->assertStringNotContainsString(PromoCodes::EFFECT_CACHE, $event->key, 'no read per code'));
        $effect = app(PromoCodes::class)->effect([(int) $code->id, (int) $second->id, (int) $third->id]);
        $this->assertSame([$code->id => [2, 0], $second->id => [1, 0], $third->id => [0, 0]], array_map(fn (array $row) => [$row['new_customers'], $row['returned_30d']], $effect));
        $this->assertCount(1, $queries->getArrayCopy(), 'one query for the page');
        $this->assertSame([(int) $second->id, (int) $third->id, (int) $second->id, (int) $third->id], array_values(array_filter($queries->getArrayCopy()[0][1], 'is_int')));
        // One read before the lock and one under it (the missing two)
        $this->assertSame(2, $reads);
        // All three are cached now: nothing is computed
        app(PromoCodes::class)->effect([(int) $code->id, (int) $second->id, (int) $third->id]);
        $this->assertCount(1, $queries->getArrayCopy());
    }

    /**
     * Review P3: the figures of a page are computed under a lock. A request that finds another one computing the
     * same codes waits and reads that one's result — it runs no query of its own; if the lock is not freed in
     * EFFECT_WAIT seconds it computes without it: the page never fails for a lock.
     */
    public function test_concurrent_requests_wait_for_the_one_computing_instead_of_each_running_the_query(): void
    {
        $code = $this->makeCode();
        $this->order($this->makeCustomer(), '2026-10-01 12:00', $code);
        Cache::flush();
        $queries = $this->effectQueries();
        $key = PromoCodes::EFFECT_CACHE . 'lock:' . sha1((string) $code->id);

        // Another request holds the lock and finishes while this one waits: its figures are read, nothing is computed
        $other = Cache::lock($key, PromoCodes::EFFECT_LOCK);
        $this->assertTrue($other->get());
        Sleep::fake(syncWithCarbon: true);
        Sleep::whenFakingSleep(function () use ($other, $code) {
            Cache::put(PromoCodes::EFFECT_CACHE . $code->id, ['new_customers' => 41, 'returned_30d' => 7], PromoCodes::EFFECT_TTL);
            $other->release();
        });
        $this->assertSame([$code->id => ['new_customers' => 41, 'returned_30d' => 7]], app(PromoCodes::class)->effect([(int) $code->id]));
        $this->assertSame([], $queries->getArrayCopy());
        Sleep::assertSleptTimes(1);

        // The lock is never freed: after EFFECT_WAIT seconds of waiting the figures are computed all the same
        Cache::flush();
        $stuck = Cache::lock($key, PromoCodes::EFFECT_LOCK);
        $this->assertTrue($stuck->get());
        Sleep::fake(syncWithCarbon: true);
        $started = now()->getTimestamp();
        $this->assertSame([$code->id => ['new_customers' => 1, 'returned_30d' => 0]], app(PromoCodes::class)->effect([(int) $code->id]));
        $this->assertCount(1, $queries->getArrayCopy());
        $this->assertEqualsWithDelta(PromoCodes::EFFECT_WAIT, now()->getTimestamp() - $started, 1);
        $this->assertLessThan(PromoCodes::EFFECT_LOCK, PromoCodes::EFFECT_WAIT);
        $stuck->release();

        // Its own lock is released: the next computation does not wait
        Cache::flush();
        Sleep::fake();
        app(PromoCodes::class)->effect([(int) $code->id]);
        Sleep::assertNeverSlept();
        $this->assertCount(2, $queries->getArrayCopy());
    }

    /**
     * Review P3 + P1: the query goes by customer — the customers of the code through the (promo_code_id, user_id)
     * index, each one's first delivered order through one probe of (user_id, created_at, id) — and never passes over
     * the orders table (it did, as a hash anti-join, for a code with many orders).
     *
     * The plan is the planner's own choice (no enable_* switch), so it is read from a table whose size and statistics
     * the test sets itself: 5 000 code-less delivered orders of ten other customers, then ANALYZE.
     *  - The size: the hundred orders this test had before fill five pages, and reading five pages in a row IS
     *    cheaper than an index probe. The test passed only while rolled-back rows of the tests before it bloated the
     *    table, and failed whenever a vacuum (autovacuum included) had truncated it — or on a fresh database.
     *    Over 5 000 rows a pass over the table costs some forty times the probes (650 against 14), with or without
     *    dead pages.
     *  - The statistics: ANALYZE needs the table's owner, and the application role is not (M4: PostgreSQL skips
     *    the table with a warning, and the planner goes by whatever estimates were left behind). Hence
     *    #[AsSchemaOwner]; the plan of a query does not depend on the role (neither role is bound by the policies).
     * The filler is one INSERT ... SELECT (5 000 Order::create() would take most of a minute); it rolls back with
     * the test.
     */
    #[AsSchemaOwner]
    public function test_the_effect_reads_through_the_indexes_whatever_ran_before(): void
    {
        $code = $this->makeCode();
        $this->order($this->makeCustomer(), '2026-10-01 12:00', $code);
        $this->order($this->makeCustomer(), '2026-10-02 12:00', $code);
        $others = array_map(fn () => (int) $this->makeCustomer()->id, range(1, 10));
        DB::insert(
            'INSERT INTO orders (uuid, store_id, branch_id, user_id, status, order_type, payment_method, total_price, created_at, updated_at)
             SELECT gen_random_uuid(), ?, ?, (?::bigint[])[1 + g % 10], ?, ?, ?, 50000, now() - g * interval \'1 minute\', now()
             FROM generate_series(1, 5000) AS g',
            [$this->store->id, $this->branch->id, '{' . implode(',', $others) . '}', OrderStatus::DELIVERED->value, 'delivery', 'cash'],
        );
        DB::statement('ANALYZE orders');
        $this->assertSame(5002.0, (float) DB::scalar("SELECT reltuples FROM pg_class WHERE oid = 'orders'::regclass"), 'ANALYZE ran (it is skipped, with a warning only, for a role that does not own the table)');

        Cache::flush();
        $queries = $this->effectQueries();
        $this->assertSame([$code->id => ['new_customers' => 2, 'returned_30d' => 0]], app(PromoCodes::class)->effect([(int) $code->id]));
        $this->assertCount(1, $queries->getArrayCopy(), 'one query for the page');

        [$sql, $bindings] = $queries->getArrayCopy()[0];
        $plan = json_decode((string) DB::selectOne('EXPLAIN (FORMAT JSON) ' . $sql, $bindings)->{'QUERY PLAN'}, true);
        // Per table alias: the indexes its scan uses (a bitmap scan's index is a child node without an alias), or
        // the node's type when it uses none
        $scans = [];
        $walk = function (array $node, ?string $alias = null) use (&$walk, &$scans): void {
            $alias = $node['Alias'] ?? $alias;
            if (isset($node['Index Name'])) {
                $scans[$alias][] = $node['Index Name'];
            } elseif (isset($node['Alias']) && $node['Node Type'] !== 'Bitmap Heap Scan') {
                $scans[$alias][] = $node['Node Type'];
            }
            foreach ($node['Plans'] ?? [] as $child) {
                $walk($child, $alias);
            }
        };
        $walk($plan[0]['Plan']);
        $this->assertSame(['orders_promo_code_id_user_id_index'], $scans['o'] ?? [], json_encode($scans));
        $this->assertSame(['orders_user_id_created_at_id_index'], $scans['e'] ?? [], json_encode($scans));
        $this->assertStringNotContainsString('Seq Scan', json_encode($plan));
    }

    /**
     * The effect() queries sent from now on, as [sql, bindings] each.
     *
     * @return \ArrayObject<int, array{0: string, 1: array<int, mixed>}>
     */
    private function effectQueries(): \ArrayObject
    {
        /** @var \ArrayObject<int, array{0: string, 1: array<int, mixed>}> $queries */
        $queries = new \ArrayObject();
        DB::listen(function (QueryExecuted $query) use ($queries) {
            if (str_contains($query->sql, 'interval \'30 days\'')) {
                $queries[] = [$query->sql, $query->bindings];
            }
        });

        return $queries;
    }
}
