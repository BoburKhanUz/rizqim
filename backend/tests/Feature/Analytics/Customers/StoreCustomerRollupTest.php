<?php

namespace Tests\Feature\Analytics\Customers;

use App\Domain\Analytics\Customers\StoreCustomerRollup;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Models\Branch;
use App\Models\Order;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * T4 step 13 (design sections 4 and 8, "Definitions", "Reconciliation", "Jobs"): store_customer_stats and
 * store_cohort_stats as StoreCustomerRollup writes them from a store's orders.
 */
class StoreCustomerRollupTest extends TestCase
{
    use CustomerRollupFixtures;
    use RefreshDatabase;

    private function rollup(): StoreCustomerRollup
    {
        return app(StoreCustomerRollup::class);
    }

    /** @return array<string, mixed>|null */
    private function customerRow(int $storeId, int $userId): ?array
    {
        $row = DB::table('store_customer_stats')->where('store_id', $storeId)->where('user_id', $userId)->first();

        return $row === null ? null : (array) $row;
    }

    /** @return array<string, array{int, int, string}> "cohort+offset" => [customers, orders, revenue] */
    private function cells(int $storeId): array
    {
        $cells = [];
        foreach (DB::table('store_cohort_stats')->where('store_id', $storeId)->orderBy('cohort_month')->orderBy('month_offset')->get() as $cell) {
            $cells[substr((string) $cell->cohort_month, 0, 7) . '+' . $cell->month_offset] = [(int) $cell->customers, (int) $cell->orders, (string) $cell->revenue];
        }

        return $cells;
    }

    public function test_a_customers_row_is_built_from_their_delivered_orders_at_the_store(): void
    {
        $store = $this->rollupStore('Asosiy');
        $other = $this->rollupStore('Boshqa');
        $branch = Branch::create(['store_id' => $store->id, 'name' => 'Filial', 'is_active' => true]);
        $aziz = $this->rollupCustomer();
        $cashier = $this->rollupCustomer();

        // A refunded and a canceled order before the first delivered one: neither is the first order
        $this->placed($store, $aziz, '2026-09-01 10:00', '70000.00', ['status' => OrderStatus::REFUNDED]);
        $this->placed($store, $aziz, '2026-09-02 10:00', '10000.00', ['status' => OrderStatus::CANCELED]);
        $this->placed($store, $aziz, '2026-09-03 10:00', '120000.00', ['channel' => OrderChannel::MOBILE->value, 'branch_id' => $branch->id]);
        $this->placed($store, $aziz, '2026-09-20 18:30', '80000.50');
        $this->placed($store, $aziz, '2026-10-05 12:00', '50000.00');
        $this->placed($store, $aziz, '2026-10-06 12:00', '10000.00', ['status' => OrderStatus::REJECTED]);
        $this->placed($store, $aziz, '2026-10-07 12:00', '10000.00', ['status' => OrderStatus::PREPARING]);
        // Soft-deleted: not counted
        $this->placed($store, $aziz, '2026-10-08 12:00', '999999.00')->delete();
        // Another store's order is another store's customer
        $this->placed($other, $aziz, '2026-08-01 12:00', '33000.00');
        // A POS order carries the cashier who opened it, not a customer: no row
        $this->placed($store, $cashier, '2026-09-04 12:00', '45000.00', ['channel' => OrderChannel::POS_HALL->value]);
        $this->placed($store, $cashier, '2026-09-05 12:00', '45000.00', ['channel' => OrderChannel::POS_TAKEAWAY->value]);
        $this->placed($store, $cashier, '2026-09-06 12:00', '45000.00', ['channel' => OrderChannel::AGGREGATOR->value]);

        $this->moveTo('2026-10-10 03:00');
        $this->assertSame(['customers' => 1, 'cohort_cells' => 2], $this->rollup()->refreshStore($store->id, true));

        $this->assertSame([
            'store_id' => $store->id,
            'user_id' => $aziz->id,
            'first_order_at' => $this->utc('2026-09-03 10:00'),
            'second_order_at' => $this->utc('2026-09-20 18:30'),
            'last_order_at' => $this->utc('2026-10-05 12:00'),
            'delivered_orders' => 3,
            'revenue' => '250000.50',
            'canceled_orders' => 2,
            'first_channel' => 'mobile',
            'first_branch_id' => $branch->id,
            'computed_at' => $this->utc('2026-10-10 03:00'),
        ], $this->customerRow($store->id, $aziz->id));
        $this->assertNull($this->customerRow($store->id, $cashier->id));
        $this->assertSame(0, DB::table('store_customer_stats')->where('store_id', $other->id)->count(), 'only the store asked for is written');
        $this->assertSame(['2026-09+0' => [1, 2, '200000.50'], '2026-09+1' => [1, 1, '50000.00']], $this->cells($store->id));

        // One delivered order: no second order
        $this->rollup()->refreshStore($other->id, true);
        $this->assertNull($this->customerRow($other->id, $aziz->id)['second_order_at']);
        $this->assertSame(1, $this->customerRow($other->id, $aziz->id)['delivered_orders']);
    }

    public function test_the_cohort_month_is_the_first_orders_month_in_the_stores_own_timezone(): void
    {
        $tashkent = $this->rollupStore('Toshkent');
        $london = $this->rollupStore('London', 'Europe/London');
        $late = $this->rollupCustomer();
        $early = $this->rollupCustomer();

        foreach ([$tashkent, $london] as $store) {
            // One minute before and one after midnight of 1 October in Tashkent (19:59 and 20:01 of 30 September in London)
            $this->placed($store, $late, '2026-09-30 23:59');
            $this->placed($store, $early, '2026-10-01 00:01');
            // Both order again in November
            $this->placed($store, $late, '2026-11-10 12:00');
            $this->placed($store, $early, '2026-11-11 12:00');
        }
        $this->moveTo('2026-11-20 03:00');
        $this->rollup()->refreshStore($tashkent->id, true);
        $this->rollup()->refreshStore($london->id, true);

        $this->assertSame([
            '2026-09+0' => [1, 1, '100000.00'], '2026-09+2' => [1, 1, '100000.00'],
            '2026-10+0' => [1, 1, '100000.00'], '2026-10+1' => [1, 1, '100000.00'],
        ], $this->cells($tashkent->id));
        $this->assertSame(['2026-09+0' => [2, 2, '200000.00'], '2026-09+2' => [2, 2, '200000.00']], $this->cells($london->id));
        // The stored moment is the same (UTC) in both stores
        $this->assertSame($this->utc('2026-09-30 23:59'), $this->customerRow($london->id, $late->id)['first_order_at']);
        $this->assertSame($this->customerRow($tashkent->id, $early->id)['first_order_at'], $this->customerRow($london->id, $early->id)['first_order_at']);
    }

    public function test_cohort_cells_reconcile_with_the_customer_rows_and_the_orders(): void
    {
        $store = $this->rollupStore('Kogorta');
        $customers = array_map(fn () => $this->rollupCustomer(), range(1, 6));
        // Cohort August: 0, 1, 2; cohort September: 3, 4; cohort November: 5
        $plan = [
            [0, '2026-08-03 12:00', '10000.00'], [0, '2026-08-20 12:00', '20000.00'], [0, '2026-09-10 12:00', '30000.00'], [0, '2026-11-02 12:00', '40000.00'],
            [1, '2026-08-05 12:00', '15000.00'], [1, '2026-11-15 12:00', '25000.00'],
            [2, '2026-08-31 23:30', '11000.00'],
            [3, '2026-09-01 00:30', '12000.00'], [3, '2026-10-01 12:00', '13000.00'], [3, '2026-10-02 12:00', '14000.00'],
            [4, '2026-09-15 12:00', '16000.00'],
            [5, '2026-11-20 12:00', '17000.00'],
        ];
        foreach ($plan as [$who, $when, $total]) {
            $this->placed($store, $customers[$who], $when, $total);
        }
        $this->moveTo('2026-12-01 03:00');
        $this->rollup()->refreshStore($store->id, true);

        $this->assertSame([
            '2026-08+0' => [3, 4, '56000.00'], '2026-08+1' => [1, 1, '30000.00'], '2026-08+3' => [2, 2, '65000.00'],
            '2026-09+0' => [2, 2, '28000.00'], '2026-09+1' => [1, 2, '27000.00'],
            '2026-11+0' => [1, 1, '17000.00'],
        ], $this->cells($store->id));

        // Offset 0 holds every customer of the cohort (retention 100 %): its sum is the number of customer rows
        $this->assertSame(
            DB::table('store_customer_stats')->where('store_id', $store->id)->count(),
            (int) DB::table('store_cohort_stats')->where('store_id', $store->id)->where('month_offset', 0)->sum('customers'),
        );
        // Every delivered customer order is in exactly one cell
        $this->assertSame(count($plan), (int) DB::table('store_cohort_stats')->where('store_id', $store->id)->sum('orders'));
        $this->assertSame(
            (string) DB::table('store_customer_stats')->where('store_id', $store->id)->sum('revenue'),
            (string) DB::table('store_cohort_stats')->where('store_id', $store->id)->sum('revenue'),
        );
    }

    public function test_a_run_is_idempotent_and_takes_the_stores_advisory_lock_before_it_writes(): void
    {
        $store = $this->rollupStore('Ikki marta');
        $a = $this->rollupCustomer();
        $this->placed($store, $a, '2026-10-01 12:00');
        $this->placed($store, $a, '2026-11-01 12:00');
        $this->moveTo('2026-11-05 03:00');

        $statements = [];
        DB::listen(function (QueryExecuted $query) use (&$statements) {
            $statements[] = [$query->sql, $query->bindings];
        });
        $this->rollup()->refreshStore($store->id, true);
        $first = $this->storeRows();
        $run = $statements;
        $this->rollup()->refreshStore($store->id, true);
        $this->rollup()->refreshStore($store->id, false);

        $this->assertSame($first, $this->storeRows());
        $this->assertCount(1, $first[0]);

        $writes = array_keys(array_filter($run, fn (array $s) => preg_match('/^\s*(insert|update|delete)\b/i', $s[0]) === 1));
        $lock = array_keys(array_filter($run, fn (array $s) => str_contains($s[0], 'pg_advisory_xact_lock')));
        $this->assertCount(1, $lock);
        $this->assertSame(['store_customer_stats:' . $store->id], $run[$lock[0]][1]);
        $this->assertLessThan(min($writes), $lock[0], 'the lock is taken before the first write');
        // delete + insert ... select of each table: nothing is read into PHP and written back row by row
        $this->assertSame(4, count($writes));
        foreach ($writes as $i) {
            $this->assertMatchesRegularExpression('/^(delete from|insert into) "store_(customer|cohort)_stats"/', $run[$i][0]);
            $this->assertDoesNotMatchRegularExpression('/\breturning\b/i', $run[$i][0]);
        }
    }

    public function test_the_nightly_run_writes_the_same_rows_as_the_full_one_and_sees_a_late_refund(): void
    {
        $store = $this->rollupStore('Kechki');
        [$old, $regular, $fresh, $refunder] = array_map(fn () => $this->rollupCustomer(), range(1, 4));
        $this->placed($store, $old, '2026-06-10 12:00', '10000.00');
        $this->placed($store, $regular, '2026-07-01 12:00', '20000.00');
        $this->placed($store, $regular, '2026-10-20 12:00', '30000.00');
        $this->placed($store, $regular, '2026-11-25 12:00', '40000.00');
        $this->placed($store, $fresh, '2026-11-28 12:00', '50000.00');
        $first = $this->placed($store, $refunder, '2026-11-27 12:00', '60000.00');
        $this->placed($store, $refunder, '2026-11-29 12:00', '70000.00');

        // Nothing written yet: the nightly run alone cannot know the customers who ordered long ago
        $this->moveTo('2026-11-30 01:13');
        $this->rollup()->refreshStore($store->id, false);
        $this->assertNull($this->customerRow($store->id, $old->id), 'older than the nightly window: the backfill or the Sunday run writes it');
        $this->assertSame(3, $this->customerRow($store->id, $regular->id)['delivered_orders'], 'a recent customer is rebuilt from ALL their orders');

        $this->rollup()->refreshStore($store->id, true);
        $full = $this->storeRows();
        $this->rollup()->refreshStore($store->id, false);
        $this->assertSame($full, $this->storeRows(), 'the nightly run over full rows changes nothing');

        // The first order is refunded three days later: the next nightly run moves the first order and the cells
        $this->moveTo('2026-11-30 15:00');
        $first->forceFill(['status' => OrderStatus::REFUNDED])->saveQuietly();
        $this->moveTo('2026-12-01 01:13');
        $this->rollup()->refreshStore($store->id, false);
        $row = $this->customerRow($store->id, $refunder->id);
        $this->assertSame([$this->utc('2026-11-29 12:00'), null, 1, '70000.00'], [$row['first_order_at'], $row['second_order_at'], $row['delivered_orders'], $row['revenue']]);
        $this->assertSame([2, 2, '120000.00'], $this->cells($store->id)['2026-11+0'] ?? null);
        $nightly = $this->storeRows();
        $this->rollup()->refreshStore($store->id, true);
        $this->assertSame($nightly, $this->storeRows(), 'incremental rows = full rows');

        // An order older than the window that changes is seen by the full run only (design: the Sunday run)
        Order::whereKey(DB::table('orders')->where('user_id', $old->id)->value('id'))->update(['status' => OrderStatus::REFUNDED->value]);
        $this->rollup()->refreshStore($store->id, false);
        $this->assertNotNull($this->customerRow($store->id, $old->id));
        $this->rollup()->refreshStore($store->id, true);
        $this->assertNull($this->customerRow($store->id, $old->id), 'a row whose orders are gone goes with the full run');
        $this->assertArrayNotHasKey('2026-06+0', $this->cells($store->id));
    }

    public function test_orders_moved_to_another_account_are_picked_up_by_the_nightly_run(): void
    {
        $store = $this->rollupStore('Birlashgan');
        $kept = $this->rollupCustomer();
        $merged = $this->rollupCustomer();
        $this->placed($store, $kept, '2026-10-01 12:00', '10000.00');
        $this->placed($store, $merged, '2026-11-10 12:00', '20000.00');
        $this->placed($store, $merged, '2026-11-12 12:00', '30000.00');
        $this->moveTo('2026-11-15 03:00');
        $this->rollup()->refreshStore($store->id, true);
        $this->assertSame(2, $this->customerRow($store->id, $merged->id)['delivered_orders']);

        DB::table('orders')->where('user_id', $merged->id)->update(['user_id' => $kept->id]);
        $this->moveTo('2026-11-16 01:13');
        $this->rollup()->refreshStore($store->id, false);

        $this->assertNull($this->customerRow($store->id, $merged->id), 'the abandoned id has no orders left');
        $this->assertSame([3, '60000.00'], [$this->customerRow($store->id, $kept->id)['delivered_orders'], $this->customerRow($store->id, $kept->id)['revenue']]);
        $this->assertSame(['2026-10+0' => [1, 1, '10000.00'], '2026-10+1' => [1, 2, '50000.00']], $this->cells($store->id));
    }

    public function test_the_nightly_window_reaches_the_start_of_the_previous_month_and_at_least_35_days(): void
    {
        $now = \Carbon\CarbonImmutable::parse('2026-12-31 20:00:00', 'UTC');
        // 1 January 01:00 in Tashkent: the previous month began on 1 December (30 days ago) => 35 days win
        $this->assertSame('2026-11-26 20:00:00', StoreCustomerRollup::since($now, 'Asia/Tashkent')->format('Y-m-d H:i:s'));
        // Still 31 December in London: the previous month is November
        $this->assertSame('2026-11-01 00:00:00', StoreCustomerRollup::since($now, 'Europe/London')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-31 19:00:00', StoreCustomerRollup::since(\Carbon\CarbonImmutable::parse('2026-12-30 20:00:00', 'UTC'), 'Asia/Tashkent')->format('Y-m-d H:i:s'));
    }

    public function test_the_nightly_run_covers_the_stores_with_recent_orders_and_the_full_one_every_store(): void
    {
        $busy = $this->rollupStore('Band');
        $quiet = $this->rollupStore('Tinch');
        $empty = $this->rollupStore("Bo'sh");
        $a = $this->rollupCustomer();
        $this->placed($quiet, $a, '2026-06-01 12:00');
        $this->placed($busy, $a, '2026-11-20 12:00');
        $this->moveTo('2026-12-01 01:13');

        $this->assertSame([$busy->id], $this->rollup()->dueStoreIds(false));
        $this->assertSame([$busy->id, $quiet->id, $empty->id], $this->rollup()->dueStoreIds(true));
    }

    /**
     * Review A S2: the nightly run reads the customers it rebuilds ONCE. A dormant customer (a row, no order in the
     * window) who orders between the run's DELETE and its INSERT used to be in the INSERT's set and not in the
     * DELETE's: a primary key violation that failed the store. Now they are in neither and the next run takes them.
     */
    public function test_a_customer_who_orders_while_the_nightly_run_writes_does_not_break_it(): void
    {
        $store = $this->rollupStore('Poyga');
        [$dormant, $recent] = array_map(fn () => $this->rollupCustomer(), range(1, 2));
        $this->placed($store, $dormant, '2026-06-10 12:00', '10000.00');
        $this->placed($store, $recent, '2026-11-25 12:00', '20000.00');
        $this->moveTo('2026-11-30 01:13');
        $this->rollup()->refreshStore($store->id, true);

        // What another connection commits between the two statements (READ COMMITTED: the INSERT would see it)
        $raced = false;
        DB::listen(function (QueryExecuted $query) use (&$raced, $store, $dormant) {
            if (!$raced && str_starts_with($query->sql, 'delete from "store_customer_stats"')) {
                $raced = true;
                $this->placed($store, $dormant, '2026-11-30 01:13', '30000.00');
            }
        });
        $this->assertSame(1, $this->rollup()->refreshStore($store->id, false)['customers']);
        $this->assertTrue($raced);
        $this->assertSame(1, $this->customerRow($store->id, $dormant->id)['delivered_orders'], 'their row is as it was');

        // The next run sees the order, and the rows are the full run's
        $this->rollup()->refreshStore($store->id, false);
        $this->assertSame(2, $this->customerRow($store->id, $dormant->id)['delivered_orders']);
        $nightly = $this->storeRows();
        $this->rollup()->refreshStore($store->id, true);
        $this->assertSame($nightly, $this->storeRows());
    }

    /**
     * Review B 2: a customer's cohort can move while they are in the nightly window — their OLD first order is
     * refunded (the first order becomes a later one), or an old order of theirs is delivered late. Every cell of the
     * cohort they left and of the one they joined changes, also in months the nightly run does not rewrite: when it
     * sees such a move it rewrites all the store's cells.
     */
    public function test_the_nightly_run_rewrites_every_cell_when_a_customers_cohort_moved(): void
    {
        $store = $this->rollupStore('Kogorta');
        [$mover, $other] = array_map(fn () => $this->rollupCustomer(), range(1, 2));
        $oldFirst = $this->placed($store, $mover, '2026-08-05 12:00', '10000.00');
        $this->placed($store, $mover, '2026-09-07 12:00', '20000.00');
        $this->placed($store, $mover, '2026-10-09 12:00', '30000.00');
        $this->placed($store, $mover, '2026-11-25 12:00', '40000.00');
        $this->placed($store, $other, '2026-08-06 12:00', '50000.00');
        $this->placed($store, $other, '2026-09-08 12:00', '60000.00');
        $this->moveTo('2026-11-30 01:13');
        $this->rollup()->refreshStore($store->id, true);
        $this->assertSame([2, 2, '60000.00'], $this->cells($store->id)['2026-08+0']);

        // The August order is refunded in December; the customer is in the window by their November order
        $oldFirst->forceFill(['status' => OrderStatus::REFUNDED])->saveQuietly();
        $this->moveTo('2026-12-01 01:13');
        $this->rollup()->refreshStore($store->id, false);
        $this->assertSame($this->utc('2026-09-07 12:00'), $this->customerRow($store->id, $mover->id)['first_order_at']);
        $this->assertSame([
            '2026-08+0' => [1, 1, '50000.00'],
            '2026-08+1' => [1, 1, '60000.00'],
            '2026-09+0' => [1, 1, '20000.00'],
            '2026-09+1' => [1, 1, '30000.00'],
            '2026-09+2' => [1, 1, '40000.00'],
        ], $this->cells($store->id));
        $nightly = $this->storeRows();
        $this->rollup()->refreshStore($store->id, true);
        $this->assertSame($nightly, $this->storeRows(), 'nightly = full after an old first order was refunded');

        // And back (the refund is undone: an old order becomes the first again)
        $oldFirst->forceFill(['status' => OrderStatus::DELIVERED])->saveQuietly();
        $this->rollup()->refreshStore($store->id, false);
        $nightly = $this->storeRows();
        $this->assertSame([2, 2, '60000.00'], $this->cells($store->id)['2026-08+0']);
        $this->rollup()->refreshStore($store->id, true);
        $this->assertSame($nightly, $this->storeRows());
    }
}
