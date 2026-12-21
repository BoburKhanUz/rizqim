<?php

namespace Tests\Feature\Analytics\Customers;

use App\Domain\Analytics\Acquisition;
use App\Domain\Analytics\Customers\OrderCommission;
use App\Domain\Analytics\Customers\PlatformCustomerRollup;
use App\Domain\Analytics\Customers\StoreCustomerRollup;
use App\Enums\CampaignChannel;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Models\Campaign;
use App\Models\Order;
use App\Models\User;
use App\Services\Finance\Billing\CommissionStats;
use App\Support\Money;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * T4 step 13 (design sections 0 C4/C5, 4 and 8; B0 review outcomes): platform_customer_stats and platform_cohort_stats
 * as PlatformCustomerRollup writes them from every store's orders, the ledgers and the first-touch rows.
 */
class PlatformCustomerRollupTest extends TestCase
{
    use CustomerRollupFixtures;
    use RefreshDatabase;

    private function rollup(): PlatformCustomerRollup
    {
        return app(PlatformCustomerRollup::class);
    }

    /** A full run in this process, in batches of $limit users */
    private function fullRun(int $limit = PlatformCustomerRollup::BATCH): void
    {
        $startedAt = \Carbon\CarbonImmutable::now()->utc();
        $after = 0;
        do {
            $batch = $this->rollup()->refreshBatch(true, $after, null, $limit);
            $after = $batch['next'] ?? 0;
        } while ($batch['next'] !== null);
        $months = $this->rollup()->cohortMonths(true);
        $this->rollup()->sweep($startedAt, $months);
        foreach ($months as $month) {
            $this->rollup()->refreshCohortMonth($month);
        }
    }

    /** A nightly run in this process, as RefreshPlatformCustomerStatsJob chains it */
    private function nightlyRun(int $limit = PlatformCustomerRollup::BATCH): void
    {
        $after = 0;
        $movedFrom = null;
        do {
            $batch = $this->rollup()->refreshBatch(false, $after, null, $limit);
            $after = $batch['next'] ?? 0;
            $movedFrom = PlatformCustomerRollup::earlierMonth($movedFrom, $batch['cohort_from']);
        } while ($batch['next'] !== null);
        foreach ($this->rollup()->nightlyCohortMonths($movedFrom) as $month) {
            $this->rollup()->refreshCohortMonth($month);
        }
    }

    /** @return array<string, mixed>|null */
    private function customerRow(int $userId): ?array
    {
        $row = DB::table('platform_customer_stats')->where('user_id', $userId)->first();

        return $row === null ? null : (array) $row;
    }

    /** @return array<string, array{int, int, string, string}> "cohort+offset" => [customers, orders, gmv, commission] */
    private function cells(string $segment = 'all'): array
    {
        $cells = [];
        foreach (DB::table('platform_cohort_stats')->where('segment', $segment)->orderBy('cohort_month')->orderBy('month_offset')->get() as $cell) {
            $cells[substr((string) $cell->cohort_month, 0, 7) . '+' . $cell->month_offset] = [(int) $cell->customers, (int) $cell->orders, (string) $cell->gmv, (string) $cell->commission];
        }

        return $cells;
    }

    private function touch(User $user, ?int $campaignId = null, ?int $storeId = null, ?int $referrerId = null): void
    {
        DB::table('user_attributions')->insert([
            'user_id' => $user->id, 'campaign_id' => $campaignId, 'store_id' => $storeId, 'referrer_user_id' => $referrerId,
            'start_kind' => $campaignId !== null ? 1 : ($storeId !== null ? 3 : 2), 'source' => 1,
            'first_seen_at' => now()->utc()->format('Y-m-d H:i:s'), 'created_at' => now()->utc()->format('Y-m-d H:i:s'),
        ]);
    }

    private function campaign(string $code, ?int $storeId = null): Campaign
    {
        return Campaign::create(['code' => $code, 'name' => 'Kampaniya ' . $code, 'channel' => CampaignChannel::TELEGRAM_ADS, 'store_id' => $storeId, 'starts_at' => now()->subDay(), 'is_active' => true]);
    }

    public function test_a_customers_row_sums_their_delivered_orders_of_every_store_and_the_30_day_window_starts_at_sign_up(): void
    {
        $a = $this->rollupStore('Birinchi');
        $b = $this->rollupStore('Ikkinchi');
        $this->moveTo('2026-09-01 09:00');
        $customer = $this->rollupCustomer();
        $cashier = $this->rollupCustomer();
        $signedUp = $customer->created_at->copy()->utc();

        $this->placed($a, $customer, '2026-09-02 10:00', '50000.00', ['status' => OrderStatus::REFUNDED]);
        $this->placed($b, $customer, '2026-09-03 10:00', '100000.00', ['channel' => OrderChannel::MOBILE->value]);
        $this->placed($a, $customer, '2026-09-10 10:00', '200000.00');
        // One second before 30 days after the sign-up: inside the window; exactly 30 days after: outside
        $this->placed($a, $customer, '2026-10-01 08:59:59', '30000.00');
        $this->placed($a, $customer, '2026-10-01 09:00:00', '4000.00');
        $this->placed($b, $customer, '2026-11-15 10:00', '500.25');
        $this->placed($a, $customer, '2026-11-16 10:00', '70000.00', ['status' => OrderStatus::CANCELED]);
        $this->placed($a, $cashier, '2026-09-05 10:00', '90000.00', ['channel' => OrderChannel::POS_TAKEAWAY->value]);

        $this->moveTo('2026-11-20 03:00');
        $this->assertSame(1, $this->rollup()->refreshUsers([$customer->id, $cashier->id]));

        $this->assertSame([
            'user_id' => $customer->id,
            'signed_up_at' => $signedUp->format('Y-m-d H:i:s'),
            'first_order_at' => $this->utc('2026-09-03 10:00'),
            'second_order_at' => $this->utc('2026-09-10 10:00'),
            'last_order_at' => $this->utc('2026-11-15 10:00'),
            'first_store_id' => $b->id,
            'first_channel' => 'mobile',
            'delivered_orders' => 5,
            'gmv' => '334500.25',
            'gmv_30d' => '330000.00',
            'commission' => '0.00',
            'commission_30d' => '0.00',
            'stores_count' => 2,
            'campaign_id' => null,
            'referred' => false,
            'acquisition' => Acquisition::ORGANIC->value,
            'attributed_store_id' => null,
            'computed_at' => $this->utc('2026-11-20 03:00'),
        ], $this->customerRow($customer->id));
        $this->assertNull($this->customerRow($cashier->id), 'a POS order has no customer');

        // An account without created_at: the sign-up is the first order
        DB::table('users')->where('id', $customer->id)->update(['created_at' => null]);
        $this->rollup()->refreshUsers([$customer->id]);
        $row = $this->customerRow($customer->id);
        $this->assertSame([$this->utc('2026-09-03 10:00'), '334000.00'], [$row['signed_up_at'], $row['gmv_30d']]);
        // ... and exactly 30 days after it is outside again
        Order::where('total_price', '4000.00')->update(['created_at' => $this->utc('2026-10-03 09:59:59')]);
        Order::where('total_price', '30000.00')->update(['created_at' => $this->utc('2026-10-03 10:00:00')]);
        $this->rollup()->refreshUsers([$customer->id]);
        $this->assertSame('304000.00', $this->customerRow($customer->id)['gmv_30d']);
    }

    public function test_commission_is_the_ledgers_by_the_billing_rules_for_wallet_debt_refunds_and_a_retried_settlement(): void
    {
        $store = $this->rollupStore('Komissiya');
        $this->moveTo('2026-09-01 09:00');
        [$cash, $online, $partial, $refunded, $late] = array_map(fn () => $this->rollupCustomer(), range(1, 5));

        // Cash: the commission goes onto the debt; online: out of the money RIZQIM collected (the wallet)
        $this->moveTo('2026-09-04 12:00');
        $cashOrder = $this->cashOrder($store, '250000.00', '25000.00', ['user_id' => $cash->id]);
        $this->moveTo('2026-09-08 12:00');
        $onlineOrder = $this->onlineOrder($store, 'click', '333333.33', '41666.67', $online);
        $this->moveTo('2026-09-09 12:00');
        $partialOrder = $this->onlineOrder($store, 'payme', '300000.00', '30000.00', $partial);
        $this->moveTo('2026-09-10 12:00');
        $refundedOrder = $this->cashOrder($store, '80000.00', '8000.00', ['user_id' => $refunded->id]);
        $second = $this->cashOrder($store, '60000.00', '6000.00', ['user_id' => $refunded->id]);
        // A reward charged to the store the old way is a COMMISSION row that is not commission
        $this->legacyReferralRow($store);
        // The settlement booked again (a retry) books nothing twice
        $this->ledger()->processOrderDelivered($cashOrder->refresh());
        $this->ledger()->processOrderDelivered($onlineOrder->refresh());
        $this->moveTo('2026-09-20 12:00');
        $this->refundPart($partialOrder, '100000.00', '100000.00');
        $this->moveTo('2026-09-22 12:00');
        $this->refundFully($refundedOrder);
        // An order placed 30 days after the sign-up or later: in `commission`, not in `commission_30d`
        $this->moveTo('2026-10-05 12:00');
        $this->cashOrder($store, '100000.00', '15000.00', ['user_id' => $late->id]);
        $this->moveTo('2026-10-06 12:00');
        $lateOnline = $this->onlineOrder($store, 'click', '200000.00', '20000.00', $late);
        DB::table('orders')->where('id', $lateOnline->id)->update(['created_at' => $this->utc('2026-09-15 12:00')]);

        $this->moveTo('2026-11-02 03:00');
        $this->fullRun();

        $commission = fn (User $user) => [$this->customerRow($user->id)['commission'], $this->customerRow($user->id)['commission_30d']];
        $this->assertSame(['25000.00', '25000.00'], $commission($cash));
        $this->assertSame(['41666.67', '41666.67'], $commission($online));
        $this->assertSame(['20000.00', '20000.00'], $commission($partial), 'a third of the order was refunded: a third of the commission went back');
        $this->assertSame(['6000.00', '6000.00'], $commission($refunded), 'the refunded order is no longer delivered; its commission went back in full');
        $this->assertSame(['35000.00', '20000.00'], $commission($late));
        $this->assertSame(1, $this->customerRow($refunded->id)['delivered_orders']);
        $this->assertSame($second->created_at->copy()->utc()->format('Y-m-d H:i:s'), $this->customerRow($refunded->id)['first_order_at']);

        // The rollup against the billing month's figure, from the same ledgers (CommissionStats: by ledger month)
        $stats = app(CommissionStats::class);
        $september = Money::of('25000.00')->plus('41666.67')->plus('20000.00')->plus('6000.00');
        $this->assertSame($stats->inMonth($store->id, '2026-09')->toString(), $september->toString());
        $this->assertSame(
            $stats->inMonth($store->id, '2026-09')->plus($stats->inMonth($store->id, '2026-10'))->toString(),
            Money::of((string) DB::table('platform_customer_stats')->sum('commission'))->toString(),
        );
        // ... and the cohort cells carry the same money: every delivered order's commission, once
        $this->assertSame((string) DB::table('platform_customer_stats')->sum('commission'), (string) DB::table('platform_cohort_stats')->where('segment', 'all')->sum('commission'));
        $this->assertSame((string) DB::table('platform_customer_stats')->sum('gmv'), (string) DB::table('platform_cohort_stats')->where('segment', 'all')->sum('gmv'));

        // OrderCommission itself: one row per order with ledger rows, never below zero
        $perOrder = OrderCommission::perOrder(DB::table('orders')->select('id'))->pluck('commission', 'order_id')->map(fn ($amount) => (string) $amount)->all();
        $this->assertSame('25000.00', $perOrder[$cashOrder->id]);
        $this->assertSame('20000.00', $perOrder[$partialOrder->id]);
        $this->assertSame('0.00', $perOrder[$refundedOrder->id]);
        $this->assertCount(7, $perOrder);
    }

    public function test_the_first_touch_is_copied_as_acquisition_and_the_cohort_cells_are_split_by_segment(): void
    {
        $store = $this->rollupStore('Segment');
        $linked = $this->rollupStore('Havola');
        $this->moveTo('2026-08-01 09:00');
        $spring = $this->campaign('spring');
        $own = $this->campaign('own', $linked->id);
        $referrer = $this->rollupCustomer();
        [$organic, $byCampaign, $byOwnCampaign, $byLink, $byFriend, $friendNoTouch] = array_map(fn () => $this->rollupCustomer(), range(1, 6));
        $this->touch($byCampaign, $spring->id);
        // A store's own campaign carries the store too; a friend's invite beside a campaign stays a campaign
        $this->touch($byOwnCampaign, $own->id, $linked->id, $referrer->id);
        $this->touch($byLink, null, $linked->id);
        $this->touch($byFriend, null, null, $referrer->id);
        foreach ([$byOwnCampaign, $byFriend, $friendNoTouch] as $invited) {
            $invited->forceFill(['referred_by' => $referrer->id])->save();
        }

        $this->placed($store, $organic, '2026-08-10 12:00', '10000.00');
        $this->placed($store, $organic, '2026-10-10 12:00', '11000.00');
        $this->placed($store, $byCampaign, '2026-08-31 23:59', '20000.00');
        $this->placed($store, $byCampaign, '2026-09-01 00:01', '21000.00');
        $this->placed($linked, $byOwnCampaign, '2026-09-01 00:01', '30000.00');
        $this->placed($linked, $byLink, '2026-09-05 12:00', '40000.00');
        $this->placed($store, $byFriend, '2026-09-06 12:00', '50000.00');
        $this->placed($store, $byFriend, '2026-10-06 12:00', '51000.00');
        $this->placed($store, $friendNoTouch, '2026-10-07 12:00', '60000.00');

        $this->moveTo('2026-10-20 03:00');
        $this->fullRun(2);

        $copy = fn (User $user) => array_values(array_intersect_key($this->customerRow($user->id), array_flip(['campaign_id', 'referred', 'acquisition', 'attributed_store_id'])));
        $this->assertSame([null, false, Acquisition::ORGANIC->value, null], $copy($organic));
        $this->assertSame([$spring->id, false, Acquisition::CAMPAIGN->value, null], $copy($byCampaign));
        $this->assertSame([$own->id, true, Acquisition::CAMPAIGN->value, $linked->id], $copy($byOwnCampaign));
        $this->assertSame([null, false, Acquisition::STORE_LINK->value, $linked->id], $copy($byLink));
        $this->assertSame([null, true, Acquisition::REFERRAL->value, null], $copy($byFriend));
        // No first-touch row (attribution was off, or it was erased): organic, while the account's own field stays
        $this->assertSame([null, true, Acquisition::ORGANIC->value, null], $copy($friendNoTouch));
        $this->assertNull($this->customerRow($referrer->id));

        $this->assertSame([
            '2026-08+0' => [2, 2, '30000.00', '0.00'], '2026-08+1' => [1, 1, '21000.00', '0.00'], '2026-08+2' => [1, 1, '11000.00', '0.00'],
            '2026-09+0' => [3, 3, '120000.00', '0.00'], '2026-09+1' => [1, 1, '51000.00', '0.00'],
            '2026-10+0' => [1, 1, '60000.00', '0.00'],
        ], $this->cells());
        $this->assertSame(['2026-08+0' => [1, 1, '10000.00', '0.00'], '2026-08+2' => [1, 1, '11000.00', '0.00'], '2026-10+0' => [1, 1, '60000.00', '0.00']], $this->cells('organic'));
        $this->assertSame(['2026-08+0' => [1, 1, '20000.00', '0.00'], '2026-08+1' => [1, 1, '21000.00', '0.00']], $this->cells("campaign:{$spring->id}"));
        $this->assertSame(['2026-09+0' => [1, 1, '30000.00', '0.00']], $this->cells("campaign:{$own->id}"));
        $this->assertSame(['2026-09+0' => [1, 1, '40000.00', '0.00']], $this->cells('store_link'));
        $this->assertSame(['2026-09+0' => [1, 1, '50000.00', '0.00'], '2026-09+1' => [1, 1, '51000.00', '0.00']], $this->cells('referral'));

        // The segments are a partition of `all`, cell by cell
        $sum = fn (string $where) => DB::table('platform_cohort_stats')->whereRaw($where)->selectRaw('cohort_month, month_offset, SUM(customers) AS customers, SUM(orders) AS orders, SUM(gmv) AS gmv')
            ->groupBy('cohort_month', 'month_offset')->orderBy('cohort_month')->orderBy('month_offset')->get()->map(fn ($row) => (array) $row)->all();
        $this->assertSame($sum("segment = 'all'"), $sum("segment <> 'all'"));

        // Reconciliation (design 8): the months of the cohort table against a direct count over the orders
        $direct = DB::select("SELECT to_char(date_trunc('month', (o.created_at AT TIME ZONE 'UTC') AT TIME ZONE 'Asia/Tashkent'), 'YYYY-MM') AS month,
                COUNT(DISTINCT o.user_id) AS active, COUNT(*) AS orders, SUM(o.total_price) AS gmv
            FROM orders o WHERE o.status = 'delivered' AND o.channel IN ('telegram', 'mobile') AND o.deleted_at IS NULL GROUP BY 1 ORDER BY 1");
        $rolled = DB::select("SELECT to_char(cohort_month + make_interval(months => month_offset::int), 'YYYY-MM') AS month,
                SUM(customers) AS active, SUM(orders) AS orders, SUM(gmv) AS gmv
            FROM platform_cohort_stats WHERE segment = 'all' GROUP BY 1 ORDER BY 1");
        $this->assertEquals($direct, $rolled);
        $new = DB::select("SELECT to_char(cohort_month, 'YYYY-MM') AS month, SUM(customers) AS customers FROM platform_cohort_stats WHERE segment = 'all' AND month_offset = 0 GROUP BY 1 ORDER BY 1");
        $this->assertSame([['2026-08', 2], ['2026-09', 3], ['2026-10', 1]], array_map(fn ($row) => [$row->month, (int) $row->customers], $new));
        $this->assertSame(DB::table('platform_customer_stats')->count(), (int) DB::table('platform_cohort_stats')->where('segment', 'all')->where('month_offset', 0)->sum('customers'));
    }

    public function test_the_nightly_run_in_batches_writes_the_same_rows_as_the_full_one_and_the_full_one_sweeps(): void
    {
        $store = $this->rollupStore('Kechki');
        $other = $this->rollupStore('Kechki 2');
        $this->moveTo('2026-06-01 09:00');
        $customers = array_map(fn () => $this->rollupCustomer(), range(1, 7));
        $this->placed($store, $customers[0], '2026-06-10 12:00', '10000.00');
        $this->placed($store, $customers[1], '2026-07-01 12:00', '20000.00');
        $this->placed($other, $customers[1], '2026-11-25 12:00', '30000.00');
        foreach ([2, 3, 4, 5] as $i) {
            $this->placed($store, $customers[$i], "2026-11-2{$i} 12:00", "{$i}0000.00");
        }
        $refundedFirst = $this->placed($store, $customers[6], '2026-11-27 12:00', '60000.00');
        $this->placed($other, $customers[6], '2026-11-29 12:00', '70000.00');

        $this->moveTo('2026-11-30 01:43');
        $this->nightlyRun(2);
        $this->assertNull($this->customerRow($customers[0]->id), 'older than the nightly window');
        $this->assertSame([2, '50000.00', 2], array_values(array_intersect_key($this->customerRow($customers[1]->id), array_flip(['delivered_orders', 'gmv', 'stores_count']))));
        $this->assertSame(6, DB::table('platform_customer_stats')->count());

        $this->fullRun(3);
        $full = $this->platformRows();
        $this->assertCount(7, $full[0]);
        $this->nightlyRun(2);
        $this->assertSame($full, $this->platformRows(), 'the nightly run over full rows changes nothing');
        $this->fullRun();
        $this->assertSame($full, $this->platformRows(), 'run twice = the same rows');

        // A refund three days later: the next nightly run moves the first order, the first store and the cells
        $refundedFirst->forceFill(['status' => OrderStatus::REFUNDED])->saveQuietly();
        // A new first touch written yesterday for a customer whose orders are older than the window
        $this->moveTo('2026-11-30 12:00');
        $campaign = $this->campaign('late');
        $this->touch($customers[0], $campaign->id);
        $this->moveTo('2026-12-01 01:43');
        $this->nightlyRun(2);
        $row = $this->customerRow($customers[6]->id);
        $this->assertSame([$this->utc('2026-11-29 12:00'), $other->id, 1, '70000.00'], [$row['first_order_at'], $row['first_store_id'], $row['delivered_orders'], $row['gmv']]);
        $this->assertSame([5, 5, '210000.00', '0.00'], $this->cells()['2026-11+0']);
        $this->assertSame($campaign->id, $this->customerRow($customers[0]->id)['campaign_id']);
        $nightly = $this->platformRows();
        $this->fullRun(4);
        // The full run also moves the old customer's cells to the campaign's segment (the nightly one rewrites two months)
        $this->assertSame($nightly[0], $this->platformRows()[0], 'incremental customer rows = full rows');
        $this->assertSame(['2026-06+0' => [1, 1, '10000.00', '0.00']], $this->cells("campaign:{$campaign->id}"));

        // Stale rows: a customer whose orders are gone, a row of no user at all, a cell of a month before the first order
        Order::where('user_id', $customers[2]->id)->update(['status' => OrderStatus::REFUNDED->value]);
        DB::table('platform_customer_stats')->insert(['user_id' => 999999, 'signed_up_at' => now(), 'first_order_at' => now(), 'last_order_at' => now(), 'first_store_id' => 1, 'first_channel' => 'telegram', 'computed_at' => $this->utc('2026-11-01 00:00')]);
        DB::table('platform_cohort_stats')->insert(['cohort_month' => '2025-01-01', 'month_offset' => 2, 'segment' => 'all', 'computed_at' => now()]);
        $this->moveTo('2026-12-06 02:47');
        $this->fullRun(3);
        $this->assertNull($this->customerRow($customers[2]->id));
        $this->assertNull($this->customerRow(999999));
        $this->assertSame(0, DB::table('platform_cohort_stats')->where('cohort_month', '2025-01-01')->count());
        $this->assertSame(6, DB::table('platform_customer_stats')->count());
    }

    public function test_orders_moved_to_another_account_are_picked_up_by_the_nightly_run(): void
    {
        $store = $this->rollupStore('Birlashgan');
        $this->moveTo('2026-10-01 09:00');
        $kept = $this->rollupCustomer();
        $merged = $this->rollupCustomer();
        $bystander = $this->rollupCustomer();
        $this->placed($store, $kept, '2026-10-01 12:00', '10000.00');
        $this->placed($store, $merged, '2026-11-10 12:00', '20000.00');
        $this->placed($store, $bystander, '2026-11-11 12:00', '5000.00');
        $this->moveTo('2026-11-15 03:00');
        $this->fullRun();

        DB::table('orders')->where('user_id', $merged->id)->update(['user_id' => $kept->id]);
        $this->moveTo('2026-11-16 01:43');
        $this->nightlyRun(1);

        $this->assertNull($this->customerRow($merged->id));
        $this->assertSame([2, '30000.00'], [$this->customerRow($kept->id)['delivered_orders'], $this->customerRow($kept->id)['gmv']]);
        $this->assertSame(1, $this->customerRow($bystander->id)['delivered_orders']);
        $this->assertSame(['2026-10+0' => [1, 1, '10000.00', '0.00'], '2026-10+1' => [1, 1, '20000.00', '0.00'], '2026-11+0' => [1, 1, '5000.00', '0.00']], $this->cells());
    }

    public function test_cohort_months_are_the_previous_and_current_month_nightly_and_every_month_since_the_first_order_in_full(): void
    {
        $this->moveTo('2027-01-01 00:30');
        $this->assertSame(['2026-12-01', '2027-01-01'], $this->rollup()->cohortMonths(false));
        $this->assertSame([], $this->rollup()->cohortMonths(true), 'no customer yet');

        $store = $this->rollupStore('Oylar');
        $customer = $this->rollupCustomer();
        // 31 October 23:30 in Tashkent is still October there (18:30 UTC)
        $this->placed($store, $customer, '2026-10-31 23:30');
        $this->moveTo('2027-01-01 00:30');
        $this->rollup()->refreshUsers([$customer->id]);
        $this->assertSame(['2026-10-01', '2026-11-01', '2026-12-01', '2027-01-01'], $this->rollup()->cohortMonths(true));
        $this->assertSame(StoreCustomerRollup::CHANNELS, [OrderChannel::TELEGRAM->value, OrderChannel::MOBILE->value]);
    }

    /**
     * Review B 2: a customer whose OLD first order is refunded (or whose old order is delivered late) changes cohort;
     * every order month since the earlier of the two cohorts has cells that change. The nightly batch reports that
     * month (`cohort_from`) and the run rewrites the cells from it, not only the last two months.
     */
    public function test_the_nightly_run_rewrites_the_cells_since_the_cohort_a_customer_left(): void
    {
        $store = $this->rollupStore('Kogorta');
        $this->moveTo('2026-07-01 09:00');
        [$mover, $other] = array_map(fn () => $this->rollupCustomer(), range(1, 2));
        $oldFirst = $this->placed($store, $mover, '2026-08-05 12:00', '10000.00');
        $this->placed($store, $mover, '2026-09-07 12:00', '20000.00');
        $this->placed($store, $mover, '2026-10-09 12:00', '30000.00');
        $this->placed($store, $mover, '2026-11-25 12:00', '40000.00');
        $this->placed($store, $other, '2026-08-06 12:00', '50000.00');
        $this->placed($store, $other, '2026-09-08 12:00', '60000.00');
        $this->moveTo('2026-11-30 01:43');
        $this->fullRun();
        $this->assertSame([2, 2, '60000.00', '0.00'], $this->cells()['2026-08+0']);
        $this->assertNull($this->rollup()->refreshBatch(false)['cohort_from'], 'nobody moved');

        $oldFirst->forceFill(['status' => OrderStatus::REFUNDED])->saveQuietly();
        $this->moveTo('2026-12-01 01:43');
        $this->assertSame('2026-08-01', $this->rollup()->refreshBatch(false)['cohort_from']);
        $this->assertSame(['2026-08-01', '2026-09-01', '2026-10-01', '2026-11-01', '2026-12-01'], $this->rollup()->nightlyCohortMonths('2026-08-01'));
        $this->assertSame(['2026-11-01', '2026-12-01'], $this->rollup()->nightlyCohortMonths(null));
        $this->assertSame(['2026-11-01', '2026-12-01'], $this->rollup()->nightlyCohortMonths('2026-12-01'), 'a move inside the window needs no more');

        // The rows are as the batch left them; the run as a whole
        $oldFirst->forceFill(['status' => OrderStatus::DELIVERED])->saveQuietly();
        $this->fullRun();
        $oldFirst->forceFill(['status' => OrderStatus::REFUNDED])->saveQuietly();
        $this->nightlyRun();
        $this->assertSame([
            '2026-08+0' => [1, 1, '50000.00', '0.00'],
            '2026-08+1' => [1, 1, '60000.00', '0.00'],
            '2026-09+0' => [1, 1, '20000.00', '0.00'],
            '2026-09+1' => [1, 1, '30000.00', '0.00'],
            '2026-09+2' => [1, 1, '40000.00', '0.00'],
        ], $this->cells());
        $nightly = $this->platformRows();
        $this->fullRun();
        $this->assertSame($nightly, $this->platformRows(), 'nightly = full after an old first order was refunded');
    }

    /**
     * Review B 6 (and A N6): a month's cells are ONE statement — `all` and the segments come from the same rows of the
     * same snapshot (GROUPING SETS), so `all` is exactly the sum of the segments.
     */
    public function test_a_months_cells_are_one_statement_and_all_is_the_sum_of_the_segments(): void
    {
        $store = $this->rollupStore('Segmentlar');
        $this->moveTo('2026-09-01 09:00');
        $referrer = $this->rollupCustomer();
        [$organic, $referred, $viaCampaign, $viaStore] = array_map(fn () => $this->rollupCustomer(), range(1, 4));
        $campaign = $this->campaign('kuz');
        $this->touch($referred, null, null, $referrer->id);
        $this->touch($viaCampaign, $campaign->id);
        $this->touch($viaStore, null, $store->id);
        $this->moveTo('2026-09-05 12:00');
        $this->cashOrder($store, '100000.00', '10000.00', ['user_id' => $organic->id]);
        $this->cashOrder($store, '33333.33', '3333.33', ['user_id' => $referred->id]);
        $this->onlineOrder($store, 'click', '200000.00', '20000.01', $viaCampaign);
        $this->cashOrder($store, '50000.00', '5000.00', ['user_id' => $viaStore->id]);
        $this->moveTo('2026-10-05 12:00');
        $this->cashOrder($store, '70000.00', '7000.00', ['user_id' => $organic->id]);
        $this->onlineOrder($store, 'click', '10000.00', '999.99', $viaCampaign);
        $this->moveTo('2026-10-20 03:00');
        $this->rollup()->refreshBatch(true);

        $inserts = [];
        DB::listen(function (QueryExecuted $query) use (&$inserts) {
            if (str_starts_with($query->sql, 'insert into "platform_cohort_stats"')) {
                $inserts[] = $query->sql;
            }
        });
        $this->assertSame(5, $this->rollup()->refreshCohortMonth('2026-09-01'), 'all + four segments');
        $this->assertSame(3, $this->rollup()->refreshCohortMonth('2026-10-01'), 'all + two segments');
        $this->assertCount(2, $inserts, 'one INSERT a month');
        $this->assertStringContainsString('GROUPING SETS', $inserts[0]);

        $sum = fn (bool $all) => array_map('strval', (array) DB::table('platform_cohort_stats')
            ->where('segment', $all ? '=' : '<>', 'all')
            ->selectRaw('SUM(customers) AS customers, SUM(orders) AS orders, SUM(gmv) AS gmv, SUM(commission) AS commission')->first());
        $this->assertSame($sum(true), $sum(false));
        $this->assertSame(['customers' => '6', 'orders' => '6', 'gmv' => '463333.33', 'commission' => '46333.33'], $sum(true));
        foreach (DB::table('platform_cohort_stats')->where('segment', 'all')->get() as $cell) {
            $segments = DB::table('platform_cohort_stats')->where('segment', '<>', 'all')->where('cohort_month', $cell->cohort_month)->where('month_offset', $cell->month_offset);
            $this->assertSame([(int) $cell->customers, (string) $cell->gmv, (string) $cell->commission], [(int) $segments->sum('customers'), (string) $segments->sum('gmv'), (string) $segments->sum('commission')]);
        }
    }

    /**
     * Review A N2: the full run's sweep goes by what is true in the database (the user row is gone), not by comparing
     * `computed_at` with a clock read in another process.
     */
    public function test_the_sweep_removes_the_rows_of_users_that_are_gone_whatever_their_computed_at(): void
    {
        $store = $this->rollupStore('Supurgi');
        $this->moveTo('2026-11-01 09:00');
        $customer = $this->rollupCustomer();
        $this->placed($store, $customer, '2026-11-02 12:00');
        $this->moveTo('2026-11-10 03:00');
        $this->rollup()->refreshUsers([$customer->id]);
        // A row of nobody, "computed" after the run started (another server's clock, a batch of a run beside this one)
        DB::table('platform_customer_stats')->insert(['user_id' => 999999, 'signed_up_at' => now(), 'first_order_at' => now(), 'last_order_at' => now(), 'first_store_id' => $store->id, 'first_channel' => 'telegram', 'computed_at' => $this->utc('2026-11-10 04:00')]);

        // The run "started" after the customer's row was computed: the row is a real customer's and stays
        $this->assertSame(1, $this->rollup()->sweep(\Carbon\CarbonImmutable::parse('2026-11-10 03:30', 'Asia/Tashkent'), ['2026-11-01']));
        $this->assertNotNull($this->customerRow($customer->id));
        $this->assertNull($this->customerRow(999999));
    }

    /**
     * Review B 1: the commission of an order is read by probing the two ledgers' (order_id, type) indexes for that
     * order; a full batch names its users by an id range, not by 5 000 literals written six times.
     */
    public function test_the_ledgers_are_probed_by_order_and_a_full_batch_is_a_range_of_user_ids(): void
    {
        $store = $this->rollupStore('Reja');
        $this->moveTo('2026-09-01 09:00');
        $customers = array_map(fn () => $this->rollupCustomer(), range(1, 3));
        foreach ($customers as $customer) {
            $this->cashOrder($store, '100000.00', '10000.00', ['user_id' => $customer->id]);
            $this->onlineOrder($store, 'click', '50000.00', '5000.00', $customer);
        }
        $this->moveTo('2026-09-10 03:00');

        $statements = [];
        DB::listen(function (QueryExecuted $query) use (&$statements) {
            if (preg_match('/^(insert|delete)/', $query->sql) === 1) {
                $statements[] = $query;
            }
        });
        $this->assertSame(['next' => $customers[1]->id, 'users' => 2, 'rows' => 2, 'cohort_from' => null], $this->rollup()->refreshBatch(true, $customers[0]->id - 1, null, 2));
        // The last batch has no upper bound (other users of the fixtures follow the customers)
        $this->assertSame(['next' => null, 'rows' => 1, 'cohort_from' => null], array_diff_key($this->rollup()->refreshBatch(true, $customers[1]->id, null, 500), ['users' => 0]));
        $this->assertCount(4, $statements);
        $this->assertStringContainsString('"user_id" <= ?', $statements[0]->sql);
        $this->assertStringNotContainsString('"user_id" <= ?', $statements[2]->sql);
        foreach ($statements as $statement) {
            $this->assertDoesNotMatchRegularExpression('/"user_id" in \(/', $statement->sql);
            $this->assertStringContainsString('"user_id" > ?', $statement->sql);
        }
        $this->assertSame('45000.00', (string) DB::table('platform_customer_stats')->sum('commission'));

        $plan = function (string $sql, array $bindings): string {
            return DB::transaction(function () use ($sql, $bindings) {
                DB::statement('SET LOCAL enable_seqscan = off');
                DB::statement('SET LOCAL enable_hashjoin = off');
                DB::statement('SET LOCAL enable_mergejoin = off');

                return collect(DB::select('EXPLAIN ' . $sql, $bindings))->pluck('QUERY PLAN')->implode("\n");
            });
        };
        $insert = $plan($statements[1]->sql, $statements[1]->bindings);
        $this->rollup()->refreshCohortMonth('2026-09-01');
        $perOrder = OrderCommission::perOrder(DB::table('orders')->where('store_id', $store->id)->select('id'));
        foreach ([$insert, $plan($perOrder->toSql(), $perOrder->getBindings())] as $text) {
            $this->assertDoesNotMatchRegularExpression('/Seq Scan on store_(wallet_)?transactions/', $text, $text);
            $this->assertMatchesRegularExpression('/store_transactions_order_type_index/', $text, $text);
            $this->assertMatchesRegularExpression('/store_wallet_transactions_order_type_index/', $text, $text);
            // The probe is per order: the index condition names the outer order, it is not a join over a list
            $this->assertMatchesRegularExpression('/Index Cond: \(+order_id = \w+\.\w+\)/', $text, $text);
        }
    }
}
