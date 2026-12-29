<?php

namespace Tests\Feature\Courier\Earnings;

use App\Domain\Courier\Contracts\CourierEarningsBook;
use App\Domain\Courier\Earnings\CourierPay;
use App\Domain\Courier\Enums\CourierEarningKind;
use App\Domain\Courier\Enums\CourierPayMode;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Courier\Models\CourierEarning;
use App\Domain\Courier\Models\CourierShift;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Courier\CourierAppFixtures;
use Tests\Feature\Courier\DispatchRequests;
use Tests\Support\CourierContract;
use Tests\TestCase;

/**
 * Phase 7, K2-S4 (docs/PHASE7_PLAN.md 5.5): what a delivery pays its courier, once, by the rule of its pickup; what the
 * courier reads of it (GET /courier/earnings).
 */
class EarningsTest extends TestCase
{
    use CourierAppFixtures;
    use DispatchRequests;
    use RefreshDatabase;

    /** @var array{device: \App\Models\Device, token: string, user: User} */
    private array $phone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp(['pay_mode' => 'per_delivery', 'pay_amount' => '15000']);
        $this->phone = $this->phone($this->courier);
        $this->startShift($this->phone)->assertOk();
    }

    private function priced(array $more = []): array
    {
        return $more + ['total_price' => 62000, 'delivery_price' => 12000];
    }

    /** A delivery handed over by the courier with the app. */
    private function handedOver(array $attributes = []): Delivery
    {
        $delivery = $this->bring($this->phone, $this->assigned(null, $this->priced($attributes)), 'picked_up');
        $this->assertSame('applied', $this->act($this->phone, 'delivered', $delivery)['status']);

        return $delivery->refresh();
    }

    private function earningOf(Delivery $delivery): ?CourierEarning
    {
        return CourierEarning::query()->where('delivery_id', $delivery->id)->first();
    }

    private function earnings(array $query = [], ?array $phone = null): array
    {
        return $this->api($phone ?? $this->phone, 'GET', 'earnings' . ($query === [] ? '' : '?' . http_build_query($query)))->assertOk()->json('data');
    }

    // --- the two modes

    public function test_a_delivery_pays_the_stores_sum(): void
    {
        $delivery = $this->handedOver();
        $shift = $this->shiftOf($this->courier);
        $earning = $this->earningOf($delivery);

        $this->assertSame('15000.00', $delivery->earning_amount);
        $this->assertSame([$this->store->id, $delivery->branch_id, $this->courier->id, $shift->id, CourierEarningKind::DELIVERY, '15000.00'],
            [$earning->store_id, $earning->branch_id, $earning->courier_id, $earning->courier_shift_id, $earning->kind, $earning->amount]);
        $this->assertEquals(['pay_mode' => 'per_delivery', 'pay_amount' => '15000.00'], $earning->rule);
        $this->assertSame('15000.00', $shift->earnings);
        $this->assertSame('15000.00', $this->api($this->phone, 'GET', "deliveries/{$delivery->uuid}")->assertOk()->json('data.earning'));
    }

    public function test_the_delivery_fee_is_the_couriers_cash_or_online(): void
    {
        $this->settings(['pay_mode' => 'delivery_fee', 'pay_amount' => '15000']);
        foreach ([['payment_method' => 'cash'], ['payment_method' => 'click', 'payment_status' => 'paid']] as $payment) {
            $delivery = $this->handedOver($payment);
            $this->assertSame('12000.00', $delivery->earning_amount);
            $this->assertEquals(['pay_mode' => 'delivery_fee', 'pay_amount' => null], $this->earningOf($delivery)->rule);
            // What the cash account keeps back is the same sum
            $this->assertSame('12000.00', CourierPay::fee($delivery->order, $delivery)->toString());
        }

        // Delivered free of charge: nothing to earn
        $free = $this->handedOver(['delivery_price' => 0]);
        $this->assertSame([null, null], [$free->earning_amount, $this->earningOf($free)]);
        $this->assertSame('24000.00', $this->shiftOf($this->courier)->earnings);
    }

    public function test_a_store_that_pays_nothing_writes_and_reads_nothing(): void
    {
        $this->settings(['pay_mode' => 'none']);
        $delivery = $this->handedOver();
        $this->assertSame([null, CourierPayMode::NONE], [$delivery->earning_amount, $delivery->pay_mode]);
        $this->assertSame(0, CourierEarning::query()->count());

        $order = $delivery->order;
        DB::enableQueryLog();
        $this->assertNull(app(CourierEarningsBook::class)->delivered($order, $delivery));
        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();

        // The deliveries are counted all the same
        $read = $this->earnings();
        $this->assertSame(['0.00', 1, '0.00'], [$read['total'], $read['deliveries'], $read['days'][0]['amount']]);
    }

    // --- the rule of the pickup

    public function test_a_change_of_the_rule_is_for_the_pickups_after_it(): void
    {
        $before = $this->bring($this->phone, $this->assigned(null, $this->priced()), 'picked_up');
        $this->settings(['pay_amount' => '20000']);
        $between = $this->bring($this->phone, $this->assigned(null, $this->priced()), 'picked_up');
        $this->settings(['pay_mode' => 'delivery_fee', 'pay_amount' => '0']);
        $after = $this->bring($this->phone, $this->assigned(null, $this->priced()), 'picked_up');
        $this->settings(['pay_mode' => 'none']);

        foreach ([[$before, '15000.00'], [$between, '20000.00'], [$after, '12000.00']] as [$delivery, $amount]) {
            $this->act($this->phone, 'delivered', $delivery);
            $this->assertSame($amount, $delivery->refresh()->earning_amount);
            $this->assertSame($amount, $this->earningOf($delivery)->amount);
        }
        $this->assertNull($this->handedOver()->earning_amount);

        // What was earned stays as it was
        $this->assertSame('47000.00', $this->earnings()['total']);
    }

    /** The staff's button: the pickup and the hand-over without the app. */
    public function test_the_mini_app_and_the_staff_freeze_the_same_rule(): void
    {
        $order = $this->assigned(null, $this->priced())->order;
        $this->setStatus($order, $this->courier, 'on_the_way')->assertOk();
        $this->settings(['pay_amount' => '99000']);
        $this->setStatus($order, $this->manager, 'delivered')->assertOk();
        $this->assertSame('15000.00', $this->deliveryOf($order)->earning_amount);
    }

    public function test_food_picked_up_before_the_wave_is_paid_by_the_sum_of_now(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(null, $this->priced()), 'picked_up');
        DeliveryEvent::query()->where('delivery_id', $delivery->id)->where('type', 'picked_up')->update(['payload' => '{}']);
        $this->settings(['pay_amount' => '17000']);
        $this->act($this->phone, 'delivered', $delivery);
        $this->assertSame('17000.00', $delivery->refresh()->earning_amount);
    }

    /** On the way to another courier: whoever hands it over earns it, by the rule of the moment they took the food. */
    public function test_a_hand_over_on_the_way_pays_the_second_courier_only(): void
    {
        $second = $this->makeStaff(UserRole::COURIER, $this->branch);
        $theirs = $this->phone($second);
        $this->startShift($theirs)->assertOk();

        foreach ([true, false] as $confirmed) {
            $this->settings(['pay_amount' => '15000']);
            $delivery = $this->bring($this->phone, $this->assigned(null, $this->priced()), 'picked_up');
            $this->settings(['pay_amount' => '18000']);
            $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/reassign", ['courier_id' => $second->id])->assertOk();
            if ($confirmed) {
                $this->assertSame('applied', $this->act($theirs, 'picked_up', $delivery)['status']);
                $this->settings(['pay_amount' => '30000']);
                $this->assertSame('applied', $this->act($theirs, 'delivered', $delivery)['status']);
            } else {
                // Nobody confirmed: the first pickup is the only rule there is
                $this->setStatus($delivery->order, $this->manager, 'delivered')->assertOk();
            }
            $earning = $this->earningOf($delivery);
            $this->assertSame([$second->id, $confirmed ? '18000.00' : '15000.00'], [$earning->courier_id, $earning->amount]);
        }
        $this->assertSame(['0.00', '33000.00'], [$this->shiftOf($this->courier)->earnings, $this->shiftOf($second)->earnings]);
    }

    // --- once, and only for a hand-over

    public function test_a_repeated_delivered_pays_once(): void
    {
        $delivery = $this->bring($this->phone, $this->assigned(null, $this->priced()), 'picked_up');
        $op = $this->op('delivered', $delivery);
        $this->assertSame('applied', $this->sync($this->phone, [$op])->assertOk()->json('data.results.0.status'));
        $this->assertSame('duplicate', $this->sync($this->phone, [$op])->assertOk()->json('data.results.0.status'));
        $this->assertSame('duplicate', $this->act($this->phone, 'delivered', $delivery)['status']);
        $this->setStatus($delivery->order, $this->manager, 'delivered');

        // Asked again past every guard: the base says no, and nobody adds it to the shift once more
        Exceptions::fake();
        $this->assertNull(app(CourierEarningsBook::class)->delivered($delivery->order, $delivery->refresh()));
        Exceptions::assertNothingReported();
        $this->assertSame(1, CourierEarning::query()->count());
        $this->assertSame(['15000.00', 1], [$this->shiftOf($this->courier)->earnings, $this->shiftOf($this->courier)->deliveries_count]);
    }

    public function test_failed_cancelled_and_returned_pay_nothing(): void
    {
        $failed = $this->bring($this->phone, $this->assigned(null, $this->priced()), 'failed');
        $returned = $this->bring($this->phone, $this->assigned(null, $this->priced()), 'returned');
        $this->dispatch($this->manager, 'POST', "deliveries/{$returned->uuid}/returned", ['result' => 'received'])->assertOk();
        $canceled = $this->bring($this->phone, $this->assigned(null, $this->priced()), 'picked_up');
        $this->setStatus($canceled->order, $this->owner, 'canceled')->assertOk();
        $this->assertSame('order_canceled', $this->act($this->phone, 'delivered', $canceled)['reason']);

        foreach ([$failed, $returned, $canceled] as $delivery) {
            $this->assertNull($delivery->refresh()->earning_amount);
        }
        $this->assertSame(0, CourierEarning::query()->count());
        $this->assertSame('0.00', $this->shiftOf($this->courier)->earnings);
        $this->assertSame(['total' => '0.00', 'deliveries' => 0, 'cash_collected' => '0.00', 'days' => []], $this->earnings());
    }

    /** 5.4: a holder of courier_cash.manage keeps no fee and earns nothing; another courier_kind is nobody's here (7B). */
    public function test_a_manager_who_delivers_and_a_courier_of_the_fleet_earn_nothing(): void
    {
        foreach (['per_delivery', 'delivery_fee'] as $mode) {
            $this->settings(['pay_mode' => $mode]);
            $own = $this->assigned($this->manager, $this->priced());
            $this->setStatus($own->order, $this->manager, 'on_the_way')->assertOk();
            $this->setStatus($own->order, $this->manager, 'delivered')->assertOk();
            $this->assertSame([DeliveryState::DELIVERED, null], [$own->refresh()->state, $own->earning_amount]);

            $fleet = $this->bring($this->phone, $this->assigned(null, $this->priced()), 'picked_up');
            DB::table('deliveries')->where('id', $fleet->id)->update(['courier_kind' => 'fleet']);
            $this->act($this->phone, 'delivered', $fleet);
            $this->assertNull($fleet->refresh()->earning_amount);
            $this->assertSame('0.00', CourierPay::fee($fleet->order, $fleet)->toString());
        }
        $this->assertSame(0, CourierEarning::query()->count());
    }

    /** What the base refuses is reported; the order, the delivery and the shift go on. */
    public function test_what_fails_inside_is_reported_and_the_delivery_goes_on(): void
    {
        Exceptions::fake();
        // A real error of the base (its CHECK), which would leave a transaction without a savepoint unusable
        CourierEarning::creating(fn (CourierEarning $earning) => $earning->amount = '-1');
        $delivery = $this->handedOver();
        Exceptions::assertReported(QueryException::class);

        $this->assertSame([DeliveryState::DELIVERED, null], [$delivery->state, $delivery->earning_amount]);
        $this->assertSame(OrderStatus::DELIVERED, $delivery->order->refresh()->status);
        $this->assertSame(0, CourierEarning::query()->count());
        $this->assertSame([1, '0.00'], [$this->shiftOf($this->courier)->deliveries_count, $this->shiftOf($this->courier)->earnings]);
    }

    // --- what failed is written later (courier:cash-retry)

    /** A delivery whose earning the base refused; the next ones are fine. */
    private function unpaid(array $attributes = []): Delivery
    {
        $broken = true;
        CourierEarning::creating(function (CourierEarning $earning) use (&$broken) {
            $earning->amount = $broken ? '-1' : $earning->amount;
        });
        Exceptions::fake();
        $delivery = $this->handedOver($attributes);
        Exceptions::assertReported(QueryException::class);
        $broken = false;
        $this->assertSame([DeliveryState::DELIVERED, null, 0], [$delivery->state, $delivery->earning_amount, CourierEarning::query()->where('delivery_id', $delivery->id)->count()]);

        return $delivery;
    }

    private function retry(): void
    {
        $this->artisan('courier:cash-retry')->assertSuccessful();
    }

    /** @return array<string, array{array<string, mixed>, string|null}> */
    public static function ordersOfAFailedEarning(): array
    {
        return [
            'its cash is booked' => [['payment_method' => 'cash'], 'booked'],
            'paid online, no cash to book' => [['payment_method' => 'click', 'payment_status' => 'paid'], null],
        ];
    }

    #[DataProvider('ordersOfAFailedEarning')]
    public function test_an_earning_that_failed_is_written_later_once_by_the_rule_of_its_pickup(array $attributes, ?string $booking): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 23:50', 'Asia/Tashkent')->utc());
        $this->startShift($this->phone)->assertOk();
        $delivery = $this->unpaid($attributes);
        $this->assertSame($booking, $delivery->cash_booking?->value);
        $this->handedOver();
        $this->settings(['pay_amount' => '99000']);

        $this->travel(20)->minutes();
        foreach (['', 'again: once'] as $run) {
            $this->retry();
            $earning = CourierEarning::query()->where('delivery_id', $delivery->id)->sole();
            $shift = $this->shiftOf($this->courier);
            $this->assertSame(['15000.00', '15000.00', $shift->id, '2027-01-15'],
                [$delivery->refresh()->earning_amount, $earning->amount, $earning->courier_shift_id, $earning->business_date->toDateString()], $run);
            $this->assertEquals(['pay_mode' => 'per_delivery', 'pay_amount' => '15000.00'], $earning->rule);
            $this->assertSame(['30000.00', 2], [$shift->earnings, $shift->deliveries_count], $run);
        }
        $this->assertSame([['date' => '2027-01-15', 'deliveries' => 2, 'amount' => '30000.00']], $this->earnings(['from' => '2027-01-15'])['days']);
        // The journal has no trace of a debt that is paid
        $this->assertSame([], array_filter($delivery->hasMany(DeliveryEvent::class)->get()->map(fn (DeliveryEvent $line) => $line->payload['earning_due'] ?? null)->all()));
    }

    /** The sums of a shift that is over were shown to the courier and stay: the earning is in the days and on the delivery. */
    public function test_an_earning_written_after_its_shift_is_no_shifts(): void
    {
        $delivery = $this->unpaid();
        $ended = $this->shiftOf($this->courier);
        // Whatever they owe the store is another matter
        $ended->update(['ended_at' => now(), 'end_reason' => 'manual']);
        $this->startShift($this->phone)->assertOk();

        $this->retry();
        $this->assertSame(['15000.00', null], [$delivery->refresh()->earning_amount, $this->earningOf($delivery)?->courier_shift_id]);
        $this->assertSame(['0.00', '0.00'], [$ended->refresh()->earnings, $this->shiftOf($this->courier)->earnings]);
        $this->assertSame('15000.00', $this->earnings()['total']);
        $this->assertSame('15000.00', $this->api($this->phone, 'GET', "deliveries/{$delivery->uuid}")->assertOk()->json('data.earning'));
    }

    /** Who is paid was decided by who they were at the door: a courier promoted since has still earned it. */
    public function test_a_courier_promoted_before_the_retry_is_paid(): void
    {
        $delivery = $this->unpaid();
        $this->courier->forceFill(['role' => UserRole::MANAGER])->save();
        app()->forgetScopedInstances();
        $this->retry();
        $this->assertSame(['15000.00', '15000.00', (int) $this->courier->id],
            [$delivery->refresh()->earning_amount, $this->earningOf($delivery)?->amount, $this->earningOf($delivery)?->courier_id]);
    }

    /** And the other way round: a manager who delivered earned nothing, and is not paid once they are a courier. */
    public function test_a_manager_whose_earning_could_not_be_reckoned_is_not_paid_later(): void
    {
        $own = $this->assigned($this->manager, $this->priced());
        $this->setStatus($own->order, $this->manager, 'on_the_way')->assertOk();
        Exceptions::fake();
        $broken = true;
        DB::listen(function ($query) use (&$broken) {
            // The pickup's line of the journal cannot be read
            if ($broken && str_contains($query->sql, 'payload') && str_contains($query->sql, 'from "delivery_events"')) {
                throw new \RuntimeException('no journal today');
            }
        });
        $this->setStatus($own->order, $this->manager, 'delivered')->assertOk();
        $broken = false;
        Exceptions::assertReported(\RuntimeException::class);
        $this->manager->forceFill(['role' => UserRole::COURIER])->save();
        app()->forgetScopedInstances();
        $this->retry();
        $this->assertNull($this->earningOf($own));
    }

    public function test_a_store_that_switched_the_app_off_gets_it_when_it_is_on_again(): void
    {
        $delivery = $this->unpaid();
        $this->courierApp(false);
        $this->retry();
        $this->assertNull($this->earningOf($delivery));
        $this->courierApp(true);
        $this->retry();
        $this->assertSame('15000.00', $this->earningOf($delivery)?->amount);
    }

    public function test_only_what_failed_is_written_and_what_fails_again_waits(): void
    {
        // Handed over before earnings were kept: its row has a rule and no earning, and nothing failed
        $old = $this->handedOver();
        CourierEarning::query()->delete();
        $old->update(['earning_amount' => null]);
        $delivery = $this->unpaid();
        $second = $this->unpaid();
        $still = $delivery->id;
        CourierEarning::creating(function (CourierEarning $earning) use (&$still) {
            if ($earning->delivery_id === $still) {
                throw new \RuntimeException('still broken');
            }
        });

        $this->retry();
        Exceptions::assertReported(\RuntimeException::class);
        $this->assertSame([null, null, '15000.00'], [$this->earningOf($old), $this->earningOf($delivery), $this->earningOf($second)?->amount]);

        $still = null;
        $this->retry();
        $this->assertSame([null, '15000.00'], [$this->earningOf($old), $this->earningOf($delivery)?->amount]);
    }

    public function test_the_shifts_sum_is_the_sum_of_its_rows(): void
    {
        $this->settings(['pay_amount' => '7000.50']);
        $this->handedOver();
        $this->handedOver();
        $this->settings(['pay_mode' => 'delivery_fee']);
        $this->handedOver(['delivery_price' => 9999.99]);
        $this->api($this->phone, 'POST', 'shift/end')->assertOk();
        $this->startShift($this->phone)->assertOk();
        $this->handedOver();

        $sums = [];
        foreach (CourierShift::query()->where('courier_id', $this->courier->id)->orderBy('id')->get() as $shift) {
            $rows = CourierEarning::query()->where('courier_shift_id', $shift->id)->pluck('amount');
            $this->assertSame($shift->earnings, $rows->reduce(fn (string $sum, string $amount) => bcadd($sum, $amount, 2), '0.00'));
            $sums[] = $shift->earnings;
        }
        $this->assertSame(['24000.99', '12000.00'], $sums);
        $this->assertSame('36000.99', $this->earnings()['total']);

        // Off shift: earned, and no shift's
        $order = $this->assigned(null, $this->priced())->order;
        $this->setStatus($order, $this->courier, 'on_the_way')->assertOk();
        CourierShift::query()->open()->update(['ended_at' => now(), 'end_reason' => 'manual']);
        $this->setStatus($order, $this->courier, 'delivered')->assertOk();
        $earning = $this->earningOf($this->deliveryOf($order));
        $this->assertSame(['12000.00', null], [$earning->amount, $earning->courier_shift_id]);
    }

    // --- GET /courier/earnings

    public function test_the_answer_is_the_fixture(): void
    {
        $fixture = CourierContract::fixture('courier.earnings');
        CourierShift::query()->delete();
        [$first, $last] = $fixture['response']['data']['days'];
        $this->assertSame([1, 2], [$first['deliveries'], $last['deliveries']], 'the days this test plays');
        // The store pays the first day's sum for each; its owner raised or lowered it before the last pickup
        $pay = $first['amount'];
        foreach ([["{$first['date']} 10:00", 50000, 'cash', $pay], ["{$last['date']} 09:00", 120000, 'cash', $pay], ["{$last['date']} 12:00", 80000, 'click', bcsub($last['amount'], $pay, 2)]] as [$at, $total, $method, $amount]) {
            $this->travelTo(Carbon::parse($at, 'Asia/Tashkent')->utc());
            $this->startShift($this->phone)->assertOk();
            $this->settings(['pay_amount' => $amount]);
            $delivery = $this->handedOver(['total_price' => $total, 'payment_method' => $method, 'payment_status' => $method === 'cash' ? 'pending' : 'paid']);
            // The account took it
            $this->assertSame($method === 'cash' ? 'booked' : null, $delivery->refresh()->cash_booking?->value);
        }
        $answer = $this->api($this->phone, 'GET', 'earnings?' . http_build_query($fixture['request']['query']))->assertOk();
        CourierContract::assertMatches('courier.earnings', $answer->json());
        $this->assertSame($fixture['response'], $answer->json());
    }

    public function test_a_day_is_a_day_in_tashkent_and_the_day_of_the_hand_over(): void
    {
        // 18:59 UTC is 23:59 there, 19:01 UTC the next day
        foreach (['2027-01-14 18:50:00', '2027-01-14 19:01:00'] as $at) {
            $this->travelTo(Carbon::parse($at, 'UTC'));
            $this->handedOver();
        }
        $this->assertSame([['date' => '2027-01-14', 'deliveries' => 1, 'amount' => '15000.00'], ['date' => '2027-01-15', 'deliveries' => 1, 'amount' => '15000.00']], $this->earnings()['days']);
        $this->assertSame(['2027-01-14', '2027-01-15'], CourierEarning::query()->orderBy('id')->get()->map(fn (CourierEarning $e) => $e->business_date->toDateString())->all());
        $this->assertSame(['2027-01-15'], array_column($this->earnings(['from' => '2027-01-15'])['days'], 'date'));
        $this->assertSame('15000.00', $this->earnings(['from' => '2027-01-14', 'to' => '2027-01-14'])['total']);

        // Handed over without a connection on the 15th, told on the 16th: the 15th
        $delivery = $this->bring($this->phone, $this->assigned(null, $this->priced()), 'picked_up');
        $pressed = now()->addMinute();
        $this->travelTo(Carbon::parse('2027-01-16 05:00:00', 'UTC'));
        $this->act($this->phone, 'delivered', $delivery, [], $pressed, true);
        $this->assertSame(['2027-01-14' => 1, '2027-01-15' => 2], array_column($this->earnings()['days'], 'deliveries', 'date'));
        $this->assertSame('30000.00', $this->earnings()['days'][1]['amount']);
    }

    public function test_the_days_that_may_be_asked_for(): void
    {
        $this->travelTo(Carbon::parse('2027-01-31 12:00', 'Asia/Tashkent')->utc());
        $this->phone = $this->phone($this->courier);
        foreach ([['from' => '31.01.2027'], ['from' => '2027-01-20', 'to' => '2027-01-10'], ['from' => '2026-10-01', 'to' => '2027-01-31'], ['from' => '2027-02-05']] as $query) {
            $this->api($this->phone, 'GET', 'earnings?' . http_build_query($query))->assertStatus(422);
        }
        $this->api($this->phone, 'GET', 'earnings?from=2026-11-02&to=2027-01-31')->assertOk();
    }

    public function test_a_courier_reads_their_own_of_this_store_only(): void
    {
        $this->handedOver();
        $second = $this->makeStaff(UserRole::COURIER, $this->branch);
        $empty = ['total' => '0.00', 'deliveries' => 0, 'cash_collected' => '0.00', 'days' => []];
        $this->assertSame($empty, $this->earnings([], $this->phone($second)));

        // The same person, a courier of another store now
        $elsewhere = $this->makeStore('Boshqa');
        $branch = Branch::create(['store_id' => $elsewhere->id, 'name' => 'Begona', 'address' => 'Yunusobod', 'latitude' => 41.3, 'longitude' => 69.2]);
        $this->courierApp(true, $elsewhere);
        $this->courier->forceFill(['store_id' => $elsewhere->id, 'branch_id' => $branch->id])->save();
        $this->assertSame($empty, $this->earnings([], $this->phone($this->courier->refresh())));
        $this->assertSame(1, CourierEarning::query()->withoutGlobalScopes()->count());
    }

    /** The base refuses an earning that points into another store, whoever writes it. */
    public function test_an_earning_cannot_name_another_stores_delivery(): void
    {
        $delivery = $this->handedOver();
        $elsewhere = $this->makeStore('Boshqa');
        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/is not a delivery of store/');
        CourierEarning::create(['store_id' => $elsewhere->id, 'courier_id' => $this->courier->id, 'kind' => CourierEarningKind::ADJUSTMENT, 'amount' => '1', 'delivery_id' => $delivery->id, 'business_date' => '2027-01-15']);
    }

    // --- a store without the app

    public function test_a_store_without_the_flag_asks_nothing_of_the_app(): void
    {
        $order = $this->assign($this->deliveryOrder(OrderStatus::READY, $this->priced()), $this->courier);
        $this->courierApp(false);
        $this->app->forgetScopedInstances();
        $asked = [];
        DB::listen(function ($query) use (&$asked) {
            if (preg_match('/(from|into|update) "(courier_\w+|deliveries|delivery_events)"/', $query->sql) === 1) {
                $asked[] = $query->sql;
            }
        });
        $this->statuses()->transition($order, OrderStatus::ON_THE_WAY, $this->courier);
        $this->statuses()->transition($order->refresh(), OrderStatus::DELIVERED, $this->courier);
        $this->assertSame(OrderStatus::DELIVERED, Order::query()->find($order->id)->status);
        $this->assertSame([], $asked);
        $this->assertSame(0, CourierEarning::query()->count());
    }
}
