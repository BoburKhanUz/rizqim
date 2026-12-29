<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Enums\OrderAlertKind;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PartnerContract;
use Tests\TestCase;

/**
 * Phase 8, H2-S3 (docs/PHASE8_PLAN.md 6.8, "Bugun"): the day's figures are the `summary` of GET /owner/reports/sales of
 * that day to the tiyin, for a branch and for the store, whatever happened to the orders and wherever the day begins.
 */
class PartnerTodayTest extends TestCase
{
    use PartnerFixtures;
    use RefreshDatabase;

    private const SUMMARY = ['orders_count', 'delivered_count', 'canceled_count', 'refunded_count', 'active_count', 'revenue', 'average_check'];

    protected function setUp(): void
    {
        parent::setUp();
        // 13:00 in Tashkent, 15 January there
        $this->travelTo('2027-01-15T08:00:00Z');
        $this->setUpLifecycleStore();
        $this->partnerApp(true);
    }

    /** @return array<string, array{string, string}> */
    public static function days(): array
    {
        return [
            'in the middle of the day' => ['Asia/Tashkent', '2027-01-15T08:00:00Z'],
            'a minute after midnight' => ['Asia/Tashkent', '2027-01-14T19:01:00Z'],
            'a second before midnight' => ['Asia/Tashkent', '2027-01-15T18:59:59Z'],
            'midnight itself' => ['Asia/Tashkent', '2027-01-15T19:00:00Z'],
            'a day with 25 hours' => ['Europe/Berlin', '2026-10-25T22:30:00Z'],
            'a time zone nobody knows' => ['Mars/Olympus', '2027-01-15T20:00:00Z'],
        ];
    }

    #[DataProvider('days')]
    public function test_the_figures_are_the_sales_reports_to_the_tiyin(string $timezone, string $now): void
    {
        DB::table('stores')->where('id', $this->store->id)->update(['timezone' => $timezone]);
        $this->travelTo($now);
        $local = now()->toImmutable()->setTimezone($timezone === 'Europe/Berlin' ? $timezone : 'Asia/Tashkent');
        [$start, $end] = [$local->startOfDay()->utc(), $local->addDay()->startOfDay()->utc()];

        // Every status, amounts with tiyin, on both edges of the day, in both branches and in none
        $amount = 1000;
        foreach ([$start->subSecond(), $start, $start->addMinutes(1), $local->utc()->min($end->subSecond()), $end->subSecond(), $end] as $at) {
            foreach ([$this->branch->id, $this->otherBranch->id, null] as $branchId) {
                foreach (OrderStatus::cases() as $status) {
                    $this->order($status, sprintf('%d.%02d', $amount += 777, $amount % 100), $at, ['branch_id' => $branchId]);
                }
            }
        }
        // Thirds that do not come out even
        foreach (['100.00', '100.00', '100.01'] as $total) {
            $this->order(OrderStatus::DELIVERED, $total, $local->utc());
        }
        $this->order(OrderStatus::DELIVERED, '999999.99', $local->utc())->delete();
        $other = $this->makeStore('Other Burger');
        $this->order(OrderStatus::DELIVERED, '5000000.00', $local->utc(), ['store_id' => $other->id, 'branch_id' => $this->makeBranch($other, 'Theirs')->id]);

        foreach ([null, $this->branch, $this->otherBranch] as $branch) {
            $today = $this->assertAgrees($this->owner, $branch);
            $this->assertSame($local->toDateString(), $today['date']);
            $this->assertGreaterThan(0, $today['orders_count']);
        }
        $this->assertAgrees($this->manager, null, $this->branch);
    }

    public function test_refunds_and_partial_refunds_are_counted_as_the_report_counts_them(): void
    {
        $paid = fn (string $total) => $this->order(OrderStatus::DELIVERED, $total, now(), ['payment_method' => 'click', 'payment_status' => 'paid']);
        $paid('70000.50');
        $part = $paid('50000.33');
        $whole = $paid('30000.10');
        // Some of the dishes given back: the order stays delivered and whole in both, as the report has it
        DB::table('orders')->where('id', $part->id)->update(['payment_status' => 'partially_refunded']);
        $before = $this->assertAgrees($this->owner, null);
        $this->assertSame(['150000.93', 3, 0], [$before['revenue'], $before['delivered_count'], $before['refunded_count']]);

        DB::table('orders')->where('id', $whole->id)->update(['status' => 'refunded', 'payment_status' => 'refunded', 'updated_at' => now()]);
        $after = $this->assertAgrees($this->owner, null);
        $this->assertSame(['120000.83', '60000.42', 2, 1], [$after['revenue'], $after['average_check'], $after['delivered_count'], $after['refunded_count']]);

        // Money given back today for an order of yesterday is yesterday's
        $this->order(OrderStatus::REFUNDED, '40000.00', now()->subDay());
        $this->assertSame($after['revenue'], $this->assertAgrees($this->owner, null)['revenue']);
    }

    public function test_the_answer_has_the_frozen_shape(): void
    {
        foreach ([OrderStatus::CANCELED, OrderStatus::NEW, OrderStatus::REFUNDED, OrderStatus::DELIVERED, OrderStatus::REJECTED, OrderStatus::PREPARING, OrderStatus::PREPARING] as $status) {
            $this->order($status, '85000.00', now());
        }
        $this->alert($this->acked(['acked_at' => now()->addSeconds(38)]));
        $answer = $this->today($this->owner, $this->branch)->assertOk()->json();
        PartnerContract::assertMatches('today', $answer);
        $this->assertSame([
            ['status' => 'new', 'label' => 'Yangi', 'count' => 2], ['status' => 'preparing', 'label' => 'Tayyorlanmoqda', 'count' => 2],
            ['status' => 'delivered', 'label' => 'Yetkazildi', 'count' => 1], ['status' => 'canceled', 'label' => 'Bekor qilindi', 'count' => 1],
            ['status' => 'rejected', 'label' => 'Rad etildi', 'count' => 1], ['status' => 'refunded', 'label' => 'Qaytarildi', 'count' => 1],
        ], $answer['data']['by_status'], 'the alert\'s own order is the second new one');

        $all = $this->today($this->owner)->assertOk()->json();
        PartnerContract::assertMatches('today.all_branches', $all);
        $this->assertNull($all['data']['branch_id']);

        $empty = $this->today($this->owner, $this->otherBranch)->assertOk()->json();
        $expected = PartnerContract::response('today.empty');
        $expected['data'] = ['branch_id' => $this->otherBranch->id, 'computed_at' => '2027-01-15T08:00:00.000Z'] + $expected['data'];
        $this->assertEquals($expected, $empty);
    }

    // --- The alarm

    public function test_the_alarm_is_counted_as_the_pilots_question_counts_it(): void
    {
        $at = now()->startOfHour();
        $alert = fn (array $over, ?Order $order = null) => $this->alert($over + ['started_at' => $at], $order);
        $answered = fn (int $seconds) => $alert($this->acked(['acked_at' => $at->copy()->addSeconds($seconds)]));
        foreach ([10, 20, 41, 300, 301] as $seconds) {
            $answered($seconds);
        }
        $alert(['state' => OrderAlertState::EXPIRED, 'closed_at' => $at, 'next_ring_at' => null]);
        // The customer called it off: nobody missed anything. And one that rings yet is neither
        $alert(['state' => OrderAlertState::VOID, 'closed_at' => $at, 'next_ring_at' => null]);
        $alert(['kind' => OrderAlertKind::SEEN]);
        // Yesterday's
        $alert(['state' => OrderAlertState::EXPIRED, 'closed_at' => $at, 'next_ring_at' => null, 'started_at' => '2027-01-14T18:59:59Z']);
        // The other branch's
        $alert($this->acked(['acked_at' => $at->copy()->addSeconds(5)]), $this->makeOrder(OrderStatus::NEW, ['branch_id' => $this->otherBranch->id]));

        $this->assertSame(['answered_count' => 5, 'missed_count' => 2, 'median_seconds' => 41], $this->today($this->owner, $this->branch)->assertOk()->json('data.alarm'));
        $this->assertSame(['answered_count' => 6, 'missed_count' => 2, 'median_seconds' => 30], $this->today($this->owner)->assertOk()->json('data.alarm'), 'between 20 and 41: whole seconds');
    }

    // --- Kept for a minute

    public function test_it_is_a_minute_old_at_most_and_says_how_old(): void
    {
        $this->order(OrderStatus::DELIVERED, '50000.00', now());
        $first = $this->today($this->owner, null, false)->assertOk()->json('data');
        $this->order(OrderStatus::DELIVERED, '60000.00', now());
        $this->travel(59)->seconds();
        $again = $this->today($this->owner, null, false)->assertOk()->json('data');
        $this->assertSame([$first['revenue'], $first['computed_at'], '2027-01-15T08:00:59.000Z'], [$again['revenue'], $again['computed_at'], $again['server_time']]);
        // A branch is a page of its own
        $this->assertSame('110000.00', $this->today($this->owner, $this->branch, false)->assertOk()->json('data.revenue'));
        $this->travel(2)->seconds();
        $this->assertSame(['110000.00', '2027-01-15T08:01:01.000Z'], array_values(array_intersect_key($this->today($this->owner, null, false)->json('data'), ['revenue' => 1, 'computed_at' => 1])));
    }

    public function test_yesterdays_figures_are_not_shown_after_midnight(): void
    {
        $this->travelTo('2027-01-15T18:59:50Z');
        $this->order(OrderStatus::DELIVERED, '50000.00', now());
        $this->assertSame('50000.00', $this->today($this->owner, null, false)->json('data.revenue'));
        $this->travel(15)->seconds();
        $this->assertSame(['2027-01-16', '0.00'], array_values(array_intersect_key($this->today($this->owner, null, false)->json('data'), ['date' => 1, 'revenue' => 1])));
    }

    // --- Whose figures

    public function test_a_branch_bound_manager_and_another_store_see_nothing_foreign(): void
    {
        $other = $this->makeStore('Other Burger');
        $foreign = $this->makeBranch($other, 'Other Branch');
        $stranger = $this->makeStaff(UserRole::OWNER, null, $other);
        $this->partnerApp(true, $other);
        $this->order(OrderStatus::DELIVERED, '10000.00', now());
        $this->order(OrderStatus::DELIVERED, '20000.00', now(), ['branch_id' => $this->otherBranch->id]);
        $this->order(OrderStatus::DELIVERED, '40000.00', now(), ['store_id' => $other->id, 'branch_id' => $foreign->id]);
        $this->alert($this->acked(), $this->makeOrder(OrderStatus::NEW, ['store_id' => $other->id, 'branch_id' => $foreign->id]));

        // The owner first: what is kept for them must not reach the manager
        $this->assertSame(['30000.00', null], $this->seen($this->owner));
        $this->assertSame(['10000.00', $this->branch->id], $this->seen($this->manager));
        $this->assertSame(['10000.00', $this->branch->id], $this->seen($this->manager, $this->branch));
        $this->assertSame(['40000.00', null], $this->seen($stranger));
        $this->assertSame(0, $this->today($this->owner)->json('data.alarm.answered_count'));

        $gone = PartnerContract::response('pause.start.404.not_found');
        foreach ([[$this->manager, $this->otherBranch->id], [$this->manager, $foreign->id], [$this->owner, $foreign->id], [$stranger, $this->branch->id], [$this->owner, 999999999]] as [$who, $id]) {
            $this->assertSame($gone, $this->signedIn($who)->getJson("/api/v1/partner/today?branch_id={$id}")->assertNotFound()->json());
        }
    }

    // ---

    /** @return array<string, mixed> today's data */
    private function assertAgrees(User $who, ?Branch $branch, ?Branch $isBranch = null): array
    {
        $today = $this->today($who, $branch)->assertOk()->json('data');
        $query = http_build_query(['from' => $today['date'], 'to' => $today['date']] + ($branch !== null ? ['branch_id' => $branch->id] : []));
        $report = $this->signedIn($who)->getJson("/api/v1/owner/reports/sales?{$query}")->assertOk()->json('data');

        $this->assertSame($report['summary'], array_intersect_key($today, array_flip(self::SUMMARY)));
        $this->assertEquals($report['by_status'], array_column($today['by_status'], 'count', 'status'));
        $this->assertSame([$report['branch_id'], $report['period']['from']], [$today['branch_id'], $today['date']]);
        $this->assertSame(($isBranch ?? $branch)?->id, $today['branch_id']);

        return $today;
    }

    private function order(OrderStatus $status, string $total, \DateTimeInterface $at, array $over = []): Order
    {
        $order = $this->makeOrder($status, $over + ['total_price' => $total]);
        DB::table('orders')->where('id', $order->id)->update(['created_at' => \Illuminate\Support\Carbon::instance($at)->utc()->format('Y-m-d H:i:s'), 'status' => $status->value]);

        return $order;
    }

    private function today(User $who, ?Branch $branch = null, bool $fresh = true): TestResponse
    {
        if ($fresh) {
            \Illuminate\Support\Facades\Cache::flush();
        }

        return $this->signedIn($who)->getJson('/api/v1/partner/today' . ($branch !== null ? "?branch_id={$branch->id}" : ''));
    }

    /** @return array{string, int|null} */
    private function seen(User $who, ?Branch $branch = null): array
    {
        $data = $this->today($who, $branch, false)->assertOk()->json('data');

        return [$data['revenue'], $data['branch_id']];
    }

    private function signedIn(User $who): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($who, 'sanctum');
    }
}
