<?php

namespace Tests\Feature\Courier\Earnings;

use App\Domain\Courier\Models\CourierEarning;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Courier\Cash\CashFixtures;
use Tests\TestCase;

/**
 * The manager reads what each courier earned on the chosen days, the very number the courier reads, and marks it paid; an
 * earning is paid once.
 */
class StoreEarningsTest extends TestCase
{
    use CashFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-14 12:00', 'Asia/Tashkent')->utc());
        $this->setUpCash('1000000', ['pay_mode' => 'per_delivery', 'pay_amount' => '7000']);
    }

    /** @return array<string, mixed>|null the courier's row */
    private function row(?User $courier = null, string $from = '2027-01-14', string $to = '2027-01-14', ?User $staff = null): ?array
    {
        $rows = $this->dispatch($staff ?? $this->manager, 'GET', "earnings?from={$from}&to={$to}")->assertOk()->json('data.couriers');

        return collect($rows)->firstWhere('courier.id', ($courier ?? $this->courier)->id);
    }

    private function pay(string $amount, ?string $key = null, ?User $courier = null, ?User $staff = null, string $from = '2027-01-14', string $to = '2027-01-14'): TestResponse
    {
        return $this->dispatch($staff ?? $this->manager, 'POST', 'earnings/' . ($courier ?? $this->courier)->id . '/paid', ['from' => $from, 'to' => $to, 'amount' => $amount], $key !== null ? ['Idempotency-Key' => $key] : []);
    }

    private function unpay(string $paidAt, string $amount, ?string $key = null, ?User $courier = null, ?User $staff = null, ?string $reason = 'Boshqa kuryerniki belgilangan'): TestResponse
    {
        return $this->dispatch($staff ?? $this->manager, 'POST', 'earnings/' . ($courier ?? $this->courier)->id . '/unpaid', ['paid_at' => $paidAt, 'amount' => $amount, 'reason' => $reason], $key !== null ? ['Idempotency-Key' => $key] : []);
    }

    private function deliver(int $times = 1, ?array $phone = null, array $more = []): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->applied($phone ?? $this->phone, 'delivered', $this->away($phone, $more));
        }
    }

    public function test_the_store_reads_what_each_courier_reads(): void
    {
        $this->deliver(3);
        $this->deliver(1, $this->theirs);
        $rows = $this->dispatch($this->manager, 'GET', 'earnings?from=2027-01-14&to=2027-01-14')->assertOk()->json('data.couriers');
        $this->assertCount(2, $rows);

        foreach ([$this->phone, $this->theirs] as $phone) {
            $own = $this->api($phone, 'GET', 'earnings?from=2027-01-14&to=2027-01-14')->assertOk()->json('data');
            $row = $this->row($phone['user']);
            $this->assertSame([$own['total'], $own['deliveries']], [$row['total'], $row['deliveries']]);
        }
        $this->assertSame(['total' => '21000.00', 'in_cash_account' => '0.00', 'paid' => '0.00', 'unpaid' => '21000.00', 'unpaid_all' => '21000.00'],
            array_intersect_key($this->row(), array_flip(['total', 'in_cash_account', 'paid', 'unpaid', 'unpaid_all'])));
    }

    public function test_the_days_are_marked_paid_once_and_a_later_delivery_is_owed_again(): void
    {
        $this->deliver(2);
        $this->pay('14000', 'earnings-key-1')->assertOk()->assertJsonPath('data.paid', '14000.00');
        $this->assertSame(['14000.00', '0.00', '0.00'], [$this->row()['paid'], $this->row()['unpaid'], $this->row()['unpaid_all']]);

        // The answer was lost and the phone sends it again; somebody else presses too
        $this->pay('14000', 'earnings-key-1')->assertOk()->assertJsonPath('data.paid', '14000.00');
        $this->pay('14000', 'earnings-key-2', staff: $this->owner)->assertStatus(409)->assertJsonPath('data.reason', 'already_paid');
        $this->assertSame(1, AuditLog::where('action', 'courier_earnings.paid')->count());

        $this->deliver();
        $this->pay('14000', 'earnings-key-3')->assertStatus(409)->assertJsonPath('data.reason', 'earnings_changed')->assertJsonPath('data.unpaid', '7000.00');
        $this->assertSame('7000.00', $this->row()['unpaid']);
        $this->pay('7000', 'earnings-key-4')->assertOk();
        $this->assertSame(3, CourierEarning::where('courier_id', $this->courier->id)->whereNotNull('paid_at')->where('paid_by', $this->manager->id)->count());

        // The courier reads what they earned, paid or not
        $this->assertSame('21000.00', $this->api($this->phone, 'GET', 'earnings?from=2027-01-14&to=2027-01-14')->json('data.total'));
    }

    public function test_the_chosen_days_alone_are_paid_and_the_rest_is_still_said(): void
    {
        $this->deliver();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-15 12:00', 'Asia/Tashkent')->utc());
        $this->deliver(2);

        $this->assertSame(['14000.00', '21000.00'], [$this->row(null, '2027-01-15', '2027-01-15')['unpaid'], $this->row(null, '2027-01-15', '2027-01-15')['unpaid_all']]);
        $this->pay('14000', null, null, null, '2027-01-15', '2027-01-15')->assertOk();
        $this->assertSame('7000.00', $this->row()['unpaid']);
        // A day without any: the row is there for what is left of the others
        $row = $this->row(null, '2027-01-16', '2027-01-16');
        $this->assertSame(['0.00', '0.00', '7000.00'], [$row['total'], $row['unpaid'], $row['unpaid_all']]);
    }

    public function test_the_fee_a_courier_keeps_is_settled_in_their_cash_and_is_never_paid_here(): void
    {
        $this->settings(['pay_mode' => 'delivery_fee']);
        $this->deliver(1, null, ['delivery_price' => 12000]);

        $this->assertSame(['12000.00', '12000.00', '0.00', '0.00'], [$this->row()['total'], $this->row()['in_cash_account'], $this->row()['unpaid'], $this->row()['unpaid_all']]);
        $this->assertContains('fee_kept:-12000.00', $this->lines());
        $this->pay('12000')->assertStatus(409)->assertJsonPath('data.reason', 'already_paid');
    }

    public function test_a_courier_without_pay_is_listed_and_the_deliveries_that_brought_none_are_counted(): void
    {
        $read = fn (): array => $this->dispatch($this->manager, 'GET', 'earnings?from=2027-01-14&to=2027-01-14')->assertOk()->json('data');
        $of = fn (User $courier): array => array_intersect_key($this->row($courier) ?? [], array_flip(['deliveries', 'total', 'unpaid', 'without_pay', 'app_off']));
        // Nobody delivered: the couriers are there, whoever only may deliver is not
        $this->assertSame('per_delivery', $read()['pay_mode']);
        $this->assertEqualsCanonicalizing([$this->courier->id, $this->second->id], array_column(array_column($read()['couriers'], 'courier'), 'id'));
        $nothing = ['deliveries' => 0, 'total' => '0.00', 'unpaid' => '0.00', 'without_pay' => 0, 'app_off' => 0];
        $this->assertSame($nothing, $of($this->courier));

        // The app is off: delivered the old way, and nothing is written of it
        $this->courierApp(false);
        $order = $this->deliveryOrder(OrderStatus::READY);
        $this->assign($order, $this->courier);
        $this->setStatus($order, $this->courier, 'on_the_way')->assertOk();
        $this->setStatus($order, $this->courier, 'delivered')->assertOk();
        $this->courierApp(true);
        $this->assertSame(['app_off' => 1] + $nothing, ['app_off' => $of($this->courier)['app_off'] ?? null] + $of($this->courier));
        $this->assertSame(0, $this->row(null, '2027-01-13', '2027-01-13')['app_off'], 'the day it was delivered');

        // The store pays nothing by the app, then does
        $this->settings(['pay_mode' => 'none']);
        $this->assertSame('none', $read()['pay_mode']);
        $this->deliver();
        $this->settings(['pay_mode' => 'per_delivery', 'pay_amount' => '7000']);
        $this->deliver();
        $this->assertSame(['deliveries' => 2, 'total' => '7000.00', 'unpaid' => '7000.00', 'without_pay' => 1, 'app_off' => 1], $of($this->courier));
        $this->assertSame($nothing, $of($this->second));
    }

    public function test_who_left_the_store_is_there_until_paid_and_the_owner_is_told_before_the_removal(): void
    {
        $this->deliver();
        $this->receive($this->courier, '50000')->assertOk();
        $this->api($this->phone, 'POST', 'shift/end')->assertOk();
        $this->actingAs($this->owner, 'sanctum')->getJson("/api/v1/owner/employees/{$this->courier->id}/unpaid")->assertOk()->assertJsonPath('data.courier_earnings', '7000.00');
        $name = $this->courier->name;
        $this->actingAs($this->owner, 'sanctum')->deleteJson("/api/v1/owner/employees/{$this->courier->id}")->assertOk();

        $this->assertSame(['id' => $this->courier->id, 'name' => $name, 'active' => false], $this->row()['courier']);
        $this->pay('7000')->assertOk();
        $this->assertSame($this->store->id, AuditLog::where('action', 'courier_earnings.paid')->value('store_id'));
        $this->assertNull($this->row(null, '2027-01-15', '2027-01-15'));
    }

    public function test_a_mark_put_by_mistake_is_undone_once_and_the_days_are_paid_again_once(): void
    {
        $this->deliver(2);
        $this->pay('14000')->assertOk();
        $this->travel(5)->minutes();
        $this->deliver();
        $this->pay('7000', staff: $this->owner)->assertOk();

        // Each press is a mark of its own, the newest first
        $payments = $this->row()['payments'];
        $this->assertSame([['7000.00', 1, $this->owner->name], ['14000.00', 2, $this->manager->name]], array_map(fn (array $one) => [$one['amount'], $one['deliveries'], $one['paid_by']], $payments));
        $this->assertSame(['2027-01-14', '2027-01-14'], [$payments[1]['from'], $payments[1]['to']]);
        $mistake = $payments[1]['paid_at'];

        $this->unpay($mistake, '14000', reason: null)->assertStatus(422);
        $this->unpay($mistake, '21000')->assertStatus(409)->assertJsonPath('data.reason', 'earnings_changed')->assertJsonPath('data.paid', '14000.00');
        $this->unpay($mistake, '14000', 'undo-key-1')->assertOk()->assertJsonPath('data.unpaid', '14000.00');
        // The answer was lost; somebody else presses too
        $this->unpay($mistake, '14000', 'undo-key-1')->assertOk()->assertJsonPath('data.unpaid', '14000.00');
        $this->unpay($mistake, '14000', 'undo-key-2', staff: $this->owner)->assertStatus(409)->assertJsonPath('data.reason', 'not_paid');

        $row = $this->row();
        $this->assertSame(['7000.00', '14000.00', '14000.00', 1], [$row['paid'], $row['unpaid'], $row['unpaid_all'], count($row['payments'])]);
        $line = AuditLog::where('action', 'courier_earnings.paid_undone')->sole();
        $this->assertSame([$this->store->id, $this->manager->id, 'Boshqa kuryerniki belgilangan'], [$line->store_id, $line->user_id, $line->payload_json['reason'] ?? null]);
        $this->assertSame(['14000.00', $this->manager->id, 2], [$line->payload_json['amount'], $line->payload_json['paid_by'], $line->payload_json['deliveries']]);

        // Payable again, once; the undo of the first mark does not reach the second one of the same days
        $this->travel(1)->minutes();
        $this->pay('14000')->assertOk();
        $this->pay('14000')->assertStatus(409)->assertJsonPath('data.reason', 'already_paid');
        $this->unpay($mistake, '14000')->assertStatus(409)->assertJsonPath('data.reason', 'not_paid');
        $this->assertSame('21000.00', $this->row()['paid']);
    }

    public function test_who_may_undo_and_whose(): void
    {
        $this->deliver();
        $this->pay('7000')->assertOk();
        $mark = $this->row()['payments'][0]['paid_at'];
        $cashier = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $this->unpay($mark, '7000', staff: $cashier)->assertForbidden();
        $this->unpay($mark, '7000', staff: $this->courier)->assertForbidden();
        $this->unpay($mark, '7000', courier: $this->second)->assertNotFound();

        // Nobody makes their own work payable again
        $this->receive($this->courier, '50000')->assertOk();
        $this->api($this->phone, 'POST', 'shift/end')->assertOk();
        $this->courier->refresh()->update(['role' => UserRole::MANAGER]);
        $this->unpay($mark, '7000', staff: $this->courier)->assertStatus(422)->assertJsonPath('data.reason', 'self_pay');

        $other = $this->makeStore('Boshqa');
        \Laravel\Pennant\Feature::for($other)->activate(\App\Features\Features::COURIER_APP);
        $this->unpay($mark, '7000', staff: User::factory()->create(['store_id' => $other->id, 'role' => UserRole::OWNER]))->assertNotFound();
        $this->assertSame(1, CourierEarning::whereNotNull('paid_at')->count());
    }

    public function test_who_may_and_whose(): void
    {
        $this->deliver();
        $cashier = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $this->dispatch($cashier, 'GET', 'earnings')->assertForbidden();
        $this->pay('7000', staff: $cashier)->assertForbidden();
        $this->pay('7000', staff: $this->courier)->assertForbidden();

        // Nobody marks their own, whatever they are allowed since
        $this->receive($this->courier, '50000')->assertOk();
        $this->api($this->phone, 'POST', 'shift/end')->assertOk();
        $this->courier->refresh()->update(['role' => UserRole::MANAGER]);
        $this->pay('7000', staff: $this->courier)->assertStatus(422)->assertJsonPath('data.reason', 'self_pay');

        // Another store: neither reads nor marks
        $other = $this->makeStore('Boshqa');
        \Laravel\Pennant\Feature::for($other)->activate(\App\Features\Features::COURIER_APP);
        $theirs = User::factory()->create(['store_id' => $other->id, 'role' => UserRole::OWNER]);
        $this->assertSame([], $this->dispatch($theirs, 'GET', 'earnings')->assertOk()->json('data.couriers'));
        $this->pay('7000', staff: $theirs)->assertNotFound();
        $this->assertSame(0, CourierEarning::whereNotNull('paid_at')->count());
    }

    public function test_a_period_is_ninety_days_at_most_and_a_sum_is_asked_for(): void
    {
        $this->dispatch($this->manager, 'GET', 'earnings?from=2026-01-01&to=2027-01-14')->assertStatus(422);
        $this->dispatch($this->manager, 'POST', "earnings/{$this->courier->id}/paid", ['from' => '2027-01-14', 'to' => '2027-01-14'])->assertStatus(422);
        $this->pay('0')->assertStatus(422);
    }
}
