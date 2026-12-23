<?php

namespace Tests\Feature\Costing\Reports;

use App\Domain\Pos\Costing\IngredientPrices;
use App\Domain\Pos\Reports\DayReport;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RecipeTarget;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderBillItem;
use App\Models\OrderItem;
use App\Models\OrderItemCost;
use App\Models\Payment;
use App\Models\PosShift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Costing\Sweep\SoldLineFixtures;
use Tests\TestCase;

/**
 * Wave S (speed fixes): the profit report's queries were reshaped (the online part names the store on `payments`,
 * the rows by day are summed in the database). Not one figure may move, so this test holds the answers the report
 * gave BEFORE the change (tests/Fixtures/profit_report_mixed.json, written by the old code) for a mixed data set:
 * till sales in two shifts of one day and in two branches, a line billed in thirds over three shifts (cost shares
 * that round differently by day and by dish), a refunded bill, an order paid in part (one bill paid, one open), a line voided after payment, a line sold
 * after the sweep (pending), and online orders: unpaid, paid online, paid at the till, refunded at the till, with a
 * payment that never completed on a shift, without a branch, cancelled, late at night (the branch's day start), and a
 * till-channel order that is not online at all.
 */
class ProfitReportSameNumbersTest extends TestCase
{
    use RefreshDatabase;
    use SoldLineFixtures;

    private const GOLDEN = __DIR__ . '/../../../Fixtures/profit_report_mixed.json';

    /** @var array<string, Order> */
    private array $online = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
        $this->dataset();
    }

    private function dataset(): void
    {
        $this->at('2026-12-10 07:00:00');
        // 150 g of 100 000.3333 + a bun of 2 000 = 17 000.05 a burger: a third of it is not a whole tiyin
        app(IngredientPrices::class)->set($this->meat, '100000.3333');
        $soup = $this->makeVariant($this->makeProduct('Mastava'), '30000', ['name' => 'Katta']);
        $this->recipe(RecipeTarget::VARIANT, $soup->id, [[$this->meat, 100, 'g'], [$this->ingredient('Guruch', 'kg'), 50, 'g']]);
        // The main branch's business day starts at 04:00 (local); the other one keeps the default
        Branch::whereKey($this->branch->id)->update(['business_day_starts_at' => '04:00']);
        $burger = fn (string $quantity, string $amount) => ['Cheeseburger', $quantity, $amount, $this->variant->id];
        // Each till order below carries a queue number of its own: they are all made "now" and then moved to their day

        $this->at('2026-12-16 12:00:00');
        $morning = $this->shiftOn('2026-12-14', null, '2026-12-14 03:00:00', '2026-12-14 09:00:00');
        $evening = $this->shiftOn('2026-12-14', null, '2026-12-14 09:00:00', '2026-12-14 20:00:00');
        $next = $this->shiftOn('2026-12-15');

        // Morning: two burgers and tea, 5 000 off the burgers
        [$first] = $this->sold($morning, [$burger('2', '100000'), ['Choy', '3', '15000']], '2026-12-14 04:00:00', ['queue_number' => 101]);
        OrderBill::whereKey($first->id)->update(['discount' => '5000', 'total' => '110000']);
        OrderBillItem::where('bill_id', $first->id)->orderBy('id')->firstOrFail()->update(['discount_amount' => '5000']);

        // One burger billed in thirds, each third paid in another shift: 0.333 x 17 000.05 = 5 661.01665, so the three
        // shares round to 5 661.02 + 5 661.02 + 5 678.02 = 17 000.06 by shift and day, and to 17 000.05 by dish
        [$third, [$line]] = $this->sold($morning, [$burger('1', '50000')], '2026-12-14 05:00:00', ['queue_number' => 102]);
        OrderBillItem::where('bill_id', $third->id)->update(['quantity' => '0.333', 'amount' => '16666.67']);
        foreach ([2 => $evening, 3 => $next] as $number => $shift) {
            $copy = $third->replicate()->fill(['number' => $number, 'uuid' => (string) Str::uuid(), 'shift_id' => $shift->id]);
            $copy->save();
            OrderBillItem::create(['bill_id' => $copy->id, 'order_item_id' => $line->id, 'quantity' => $number === 2 ? '0.333' : '0.334', 'amount' => $number === 2 ? '16666.67' : '16666.66', 'discount_amount' => '0']);
        }

        // Evening: a bill that was refunded (it stays a sale), 7 000 off
        $refunded = $this->sale($evening, [$burger('3', '150000')], '2026-12-14 12:00:00', 'card', ['discount' => '7000'], null, 'refunded');
        OrderItem::where('order_id', $refunded->order_id)->update(['created_at' => '2026-12-14 12:00:00']);
        Order::whereKey($refunded->order_id)->update(['created_at' => '2026-12-14 12:00:00', 'business_date' => '2026-12-14', 'queue_number' => 100]);
        OrderBillItem::where('bill_id', $refunded->id)->update(['discount_amount' => '7000']);

        // An order paid in part: the burger's bill is paid, the soup's bill is still open
        [$paid, [, $unpaid]] = $this->sold($evening, [$burger('1', '50000'), ['Mastava', '1', '30000', $soup->id, ['variant_name' => 'Katta']]], '2026-12-14 13:00:00', ['queue_number' => 103]);
        $open = $paid->replicate()->fill(['number' => 2, 'uuid' => (string) Str::uuid(), 'status' => 'open', 'shift_id' => null, 'paid_at' => null, 'subtotal' => '30000', 'total' => '30000']);
        $open->save();
        OrderBillItem::where('bill_id', $paid->id)->where('order_item_id', $unpaid->id)->update(['bill_id' => $open->id]);

        // A line voided after its bill was paid; the other line of the bill stays
        [, [, $voided]] = $this->sold($evening, [$burger('1', '50000'), $burger('2', '100000')], '2026-12-14 14:00:00', ['queue_number' => 104]);
        $voided->forceFill(['voided_at' => '2026-12-14 14:30:00', 'void_reason' => 'qaytarildi'])->saveQuietly();

        // The other branch, and the next day
        $this->sold($this->shiftOn('2026-12-14', $this->otherBranch->id), [$burger('1', '50000')], '2026-12-14 09:00:00', ['queue_number' => 105]);
        $this->sold($next, [$burger('1', '50000'), ['Mastava', '1', '30000', $soup->id, ['variant_name' => 'Katta']]], '2026-12-15 08:00:00', ['queue_number' => 106]);

        // Online, delivered, never at the till: 2 burgers + tea, 12 345.67 off the order (the burgers' five sixths of
        // it is 10 288.0583...: rounded once, in the sum)
        $this->online('plain', '2026-12-15 10:30:00', [[$this->variant->id, 'Cheeseburger', '2', '100000'], [null, 'Choy', '1', '20000']], ['discount' => '12345.67']);
        // 21:00 UTC on the 14th is 02:00 on the 15th in Tashkent: before the branch's day start, so still the 14th
        $night = $this->online('night', '2026-12-14 21:00:00', [[$this->variant->id, 'Cheeseburger', '1', '50000']]);
        $this->payment($night, PaymentStatus::PAID, null, 'click');
        // Paid at the till, and refunded at the till: their money is in a shift, they are not online sales
        $this->payment($this->online('till', '2026-12-15 09:00:00', [[$this->variant->id, 'Cheeseburger', '4', '200000']]), PaymentStatus::PAID, $next);
        $this->payment($this->online('till_refunded', '2026-12-15 09:10:00', [[$this->variant->id, 'Cheeseburger', '5', '250000']]), PaymentStatus::REFUNDED, $next);
        // A payment that never completed on a shift and one paid online: still an online sale
        $tried = $this->online('tried', '2026-12-15 09:20:00', [[$soup->id, 'Mastava', '2', '60000', 'Katta']], ['discount' => '3000']);
        $this->payment($tried, PaymentStatus::PENDING, $next);
        $this->payment($tried, PaymentStatus::FAILED, $next);
        $this->payment($tried, PaymentStatus::PAID, null, 'payme');
        // Without a branch (whole-store reports only), the other branch, cancelled, and a till-channel order
        $this->online('no_branch', '2026-12-15 11:00:00', [[$this->variant->id, 'Cheeseburger', '1', '50000']], ['branch_id' => null]);
        $this->online('other', '2026-12-14 11:00:00', [[$this->variant->id, 'Cheeseburger', '2', '100000']], ['branch_id' => $this->otherBranch->id, 'discount' => '1000.55']);
        $this->online('cancelled', '2026-12-15 11:10:00', [[$this->variant->id, 'Cheeseburger', '6', '300000']], [], OrderStatus::CANCELED);
        $this->online('takeaway', '2026-12-15 11:20:00', [[$this->variant->id, 'Cheeseburger', '7', '350000']], ['channel' => 'pos_takeaway']);

        $this->sweep();
        // Sold after the sweeper's run: no cost row yet
        $this->sold($next, [$burger('1', '50000')], '2026-12-15 11:50:00', ['queue_number' => 107]);
        $this->online('late', '2026-12-15 11:55:00', [[$this->variant->id, 'Cheeseburger', '1', '50000']]);
    }

    /**
     * @param  list<array{0: int|null, 1: string, 2: string, 3: string, 4?: string}>  $lines  variant, name, quantity, amount, variant name
     * @param  array<string, mixed>  $attributes
     */
    private function online(string $name, string $placedAt, array $lines, array $attributes = [], OrderStatus $status = OrderStatus::DELIVERED): Order
    {
        $order = $this->makeOrder($status, $attributes + ['channel' => 'telegram']);
        Order::whereKey($order->id)->update(['created_at' => $placedAt]);
        foreach ($lines as $line) {
            $item = OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $line[0], 'product_name' => $line[1], 'variant_name' => $line[4] ?? null, 'quantity' => $line[2], 'unit' => 'piece', 'unit_price' => $line[3], 'total_price' => $line[3]]);
            OrderItem::whereKey($item->id)->update(['created_at' => $placedAt]);
        }

        return $this->online[$name] = $order;
    }

    private function payment(Order $order, PaymentStatus $status, ?PosShift $shift, string $provider = 'cash'): void
    {
        Payment::create([
            'order_id' => $order->id, 'store_id' => $this->store->id, 'provider' => $provider, 'amount' => '50000', 'status' => $status->value,
            'paid_at' => $status === PaymentStatus::PENDING || $status === PaymentStatus::FAILED ? null : Carbon::parse('2026-12-15 09:30:00', 'UTC'),
            'shift_id' => $shift?->id, 'device_id' => $shift !== null ? $this->till['device']->id : null,
        ]);
    }

    /**
     * The totals and rows of a report with the ids of this run taken out (they differ from run to run).
     *
     * @return array{totals: array<string, mixed>, rows: list<array<string, mixed>>}
     */
    private function figures(string $query): array
    {
        $data = $this->ask($this->owner, '/owner/reports/profit?from=2026-12-13&to=2026-12-16' . str_replace(['MAIN', 'OTHER'], [(string) $this->branch->id, (string) $this->otherBranch->id], $query))->assertOk()->json('data');
        $rows = array_map(function (array $row) {
            $row['key'] = preg_replace('/^([vc]):\d+/', '$1:' . ($row['product_variant_id'] === null && $row['category_id'] === null ? '0' : '#'), (string) $row['key']);
            $row['product_variant_id'] = $row['product_variant_id'] === null ? null : '#';
            $row['category_id'] = $row['category_id'] === null ? null : '#';

            return $row;
        }, $data['rows']);

        return ['totals' => $data['totals'], 'rows' => $rows];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function views(): array
    {
        $views = [];
        foreach (['', '&branch_id=MAIN', '&branch_id=OTHER'] as $branch) {
            foreach (['dish', 'day', 'category'] as $group) {
                foreach (['recorded', 'current'] as $basis) {
                    $views["{$group}, {$basis}" . ($branch !== '' ? ', ' . strtolower(substr($branch, 11)) . ' branch' : '')] = ["&group_by={$group}&basis={$basis}{$branch}"];
                }
            }
        }

        return $views;
    }

    #[DataProvider('views')]
    public function test_every_view_gives_the_figures_it_gave_before_the_queries_were_reshaped(string $query): void
    {
        $golden = json_decode((string) file_get_contents(self::GOLDEN), true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey($query, $golden);
        $this->assertSame($golden[$query], $this->figures($query));
    }

    /** The data set really holds what its name says: every kind of sale is in the figures or out of them as designed. */
    public function test_the_mixed_data_set_is_counted_as_designed(): void
    {
        $totals = $this->figures('&group_by=day')['totals'];
        // Till: 100 000 + 15 000 + 50 000 (thirds) + 150 000 (refunded bill) + 50 000 (the paid bill of the order paid
        // in part) + 50 000 (its neighbour was voided) + 50 000 (other branch) + 80 000 + 50 000 (pending) = 595 000.
        // Online: 120 000 + 50 000 (night) + 60 000 (tried) + 50 000 (no branch) + 100 000 (other) + 50 000 (late)
        $this->assertSame('1025000.00', $totals['revenue']);
        $this->assertSame('100000.00', $totals['uncosted']['pending']);
        // Bills 5 000 + 7 000; online 12 345.67 + 3 000 + 1 000.55
        $this->assertSame('28346.22', $totals['discount']);
        // On the covered lines: 5 000 + 7 000, five sixths of 12 345.67 (10 288.06) and 1 000.55
        $this->assertSame('23288.61', $totals['costed_discount']);

        $days = array_column($this->figures('&group_by=day')['rows'], 'revenue', 'date');
        // The 14th: the till's 465 000 without the third paid on the 15th (16 666.66), the other branch's online
        // 100 000 and the night order (02:00 in Tashkent, before the branch's 04:00)
        $this->assertSame(['2026-12-14' => '598333.34', '2026-12-15' => '426666.66'], $days);
        // The thirds round by shift here and by dish there: a tiyin apart, as before
        $this->assertSame(['272000.81', '272000.80'], [$totals['cost'], $this->figures('&group_by=dish')['totals']['cost']]);
    }

    /** The index the online part reads the store's till payments from (2027_01_03_100300) is there and usable. */
    public function test_the_till_payments_of_a_store_have_their_partial_index(): void
    {
        $index = DB::selectOne("select i.indexdef, x.indisvalid from pg_indexes i join pg_index x on x.indexrelid = (i.schemaname || '.' || i.indexname)::regclass where i.schemaname = current_schema() and i.indexname = 'payments_shift_store_order_index'");

        $this->assertNotNull($index);
        $this->assertTrue((bool) $index->indisvalid);
        $this->assertStringContainsString('(store_id, order_id)', $index->indexdef);
        $this->assertStringContainsString('shift_id IS NOT NULL', $index->indexdef);
        $this->assertMatchesRegularExpression("/status.*'paid'.*'refunded'/", $index->indexdef);
    }

    /**
     * The rows by day are added up in the database with a shortcut that holds for shares that are not negative
     * (ProfitReport::billed). No code bills a negative quantity; if a row ever holds one, the day is added up the long
     * way. Here the two ways differ: a whole line of 1.00 and a share of -0.005 are round(0.995) = 1.00 per dish and
     * shift, and would be 1.00 + round(-0.005) = 0.99 by the shortcut.
     */
    public function test_a_negative_share_is_added_up_the_long_way(): void
    {
        $shift = $this->shiftOn('2026-12-16', null, '2026-12-16 03:00:00', '2026-12-16 11:00:00');
        [$bill, [$whole, $part]] = $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id], ['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-16 05:00:00', ['queue_number' => 201]);
        $this->sweep();
        OrderItemCost::whereKey($whole->id)->update(['cost_total' => '1.00']);
        OrderItemCost::whereKey($part->id)->update(['cost_total' => '0.01']);
        OrderBillItem::where('bill_id', $bill->id)->where('order_item_id', $part->id)->update(['quantity' => '-0.5']);

        $cost = fn (string $group) => $this->ask($this->owner, "/owner/reports/profit?from=2026-12-16&to=2026-12-16&group_by={$group}")->assertOk()->json('data.totals.cost');

        // One shift, one dish: by dish and by day are the same sum
        $this->assertSame(['1.00', '1.00'], [$cost('dish'), $cost('day')]);
    }

    /**
     * The online part (DayReport::onlineScopes, shared by the day report, the hourly sales and the workbook) picks the
     * very orders the old definition picked: delivered, another channel, placed in the days, and no paid or refunded
     * payment on a shift, here written out without the store condition on `payments`.
     */
    public function test_the_online_part_picks_the_orders_the_old_condition_picked(): void
    {
        $branches = Branch::where('store_id', $this->store->id)->orderBy('id')->get()->all();
        $scopes = app(DayReport::class)->onlineScopes($this->store, $branches, '2026-12-13', '2026-12-16', true);

        $picked = [];
        foreach ($scopes as $branchId => $scope) {
            foreach ($scope(DB::table('orders'))->pluck('orders.id') as $id) {
                $picked[(int) $id] = $branchId;
            }
        }
        $old = DB::table('orders')
            ->where('store_id', $this->store->id)->whereNull('deleted_at')
            ->whereNotIn('channel', ['pos_hall', 'pos_takeaway'])->where('status', OrderStatus::DELIVERED->value)
            ->whereRaw("not exists (select 1 from payments where payments.order_id = orders.id and payments.shift_id is not null and payments.status in ('paid', 'refunded'))")
            ->pluck('branch_id', 'id')->map(fn ($branchId) => (int) $branchId)->all();

        ksort($picked);
        ksort($old);
        $this->assertSame($old, $picked);
        $names = array_flip(array_map(fn (Order $order) => (int) $order->id, $this->online));
        $this->assertEqualsCanonicalizing(['plain', 'night', 'tried', 'no_branch', 'other', 'late'], array_map(fn (int $id) => $names[$id], array_keys($picked)));
    }
}
