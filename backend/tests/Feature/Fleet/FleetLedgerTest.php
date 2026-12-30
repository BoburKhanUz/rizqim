<?php

namespace Tests\Feature\Fleet;

use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\Models\FleetEntry;
use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreTransaction;
use App\Models\StoreWalletTransaction;
use App\Services\Admin\Orders\AdminOrderException;
use App\Services\Finance\SettlementRecoveryService;
use App\Services\Order\OrderStatusService;
use App\Services\Order\OrderTransitionException;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** docs/BILLING.md "RIZQIM kuryeri": who gets what of an order placed at RIZQIM's price, by who carried it and what came back. */
class FleetLedgerTest extends TestCase
{
    use FleetLedgerFixtures;
    use RefreshDatabase;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        config(['fleet.enabled' => true]);
        $this->store = $this->v2Store('Haq');
    }

    private function cancel(Order $order, CancelReason $reason = CancelReason::DELIVERY_FAILED_ABSENT): Order
    {
        // The reasons of the door are of a store with the courier app
        \Laravel\Pennant\Feature::for($order->store)->activate(\App\Features\Features::COURIER_APP);
        app(OrderStatusService::class)->transition($order, OrderStatus::CANCELED, null, ['reason' => $reason->value, 'cancel_reason' => $reason->value]);

        return $order->refresh();
    }

    private function refusedRefund(callable $ask): AdminOrderException
    {
        try {
            $ask();
        } catch (AdminOrderException $e) {
            return $e;
        }
        $this->fail('the refund was accepted');
    }

    // --- Delivered

    public function test_the_fee_leaves_the_stores_wallet_once_and_is_shared(): void
    {
        $order = $this->brought($this->store);
        // The commission is a debt the settlement pays at once (netting), as with any order
        $rows = ['debt commission 10000.00', 'debt topup -10000.00', 'wallet settlement 102000.00', 'wallet delivery_service -12000.00'];
        $this->assertEqualsCanonicalizing($rows, $this->rows($order));
        $this->assertSame(['90000.00', '10200.00', '11800.00'], $this->sides($order));
        $delivery = Delivery::query()->where('order_id', $order->id)->sole();
        $this->assertSame(['10200.00', '1800.00'], [$delivery->courier_pay, $delivery->platform_part]);
        $entry = FleetEntry::query()->sole();
        $this->assertSame(["delivery:{$delivery->uuid}", $this->rider()->id, $order->id, $delivery->id, 'delivery', '10200.00'], [$entry->op_id, $entry->courier_id, $entry->order_id, $entry->delivery_id, $entry->type, $entry->amount]);
        $this->assertSame('90000.00', $this->store->fresh()->wallet_balance);

        // Asked again (a retry, a replayed payment): not a row
        app(SettlementRecoveryService::class)->book($order);
        app(SettlementRecoveryService::class)->settleLatePayment($order, true);
        $this->assertEqualsCanonicalizing($rows, $this->rows($order));
        $this->assertSame(1, FleetEntry::query()->count());
    }

    public function test_carried_by_the_store_the_fee_is_the_stores(): void
    {
        foreach (['own', null] as $carrier) {
            $order = $this->brought($this->store, $carrier);
            $this->assertStringNotContainsString('delivery_service', implode(' ', $this->rows($order)));
            $this->assertSame(['102000.00', '0.00', '10000.00'], $this->sides($order));
        }
        // An order at the store's own price, with a RIZQIM courier written on it by hand in the database: still the store's
        $order = $this->fleetOrder($this->store, 'own', ['delivery_by' => null]);
        DB::table('deliveries')->where('order_id', $order->id)->update(['courier_kind' => 'fleet', 'courier_id' => $this->rider()->id]);
        app(OrderStatusService::class)->transition($order, OrderStatus::DELIVERED, null);
        $this->assertSame('102000.00', $this->rowsOf($order)->toString());
        $this->assertSame(0, FleetEntry::query()->count());
    }

    public function test_a_store_that_collects_itself_owes_the_fee(): void
    {
        $order = $this->brought($this->store, attributes: ['payment_owner' => 'STORE']);
        $this->assertEqualsCanonicalizing(['debt delivery_service 12000.00'], array_values(array_filter($this->rows($order), fn (string $row) => !str_contains($row, 'commission'))));
        // It holds the customer's 112 000 and owes 22 000 of it
        $this->assertSame(['-22000.00', '10200.00', '11800.00'], $this->sides($order));

        // At its limit it is blocked, as by a commission
        $small = $this->v2Store('Kichik');
        $small->forceFill(['credit_limit' => -15000])->save();
        $this->brought($small, attributes: ['payment_owner' => 'STORE']);
        $this->assertSame('PAYMENT_REQUIRED', strtoupper($small->fresh()->status->value));
    }

    public function test_the_fee_never_pays_the_stores_debt(): void
    {
        $owing = $this->storeWithTwoInvoices('Qarzli');
        $order = $this->brought($owing);
        // Of 112 000 only the food's 100 000 is the store's to pay its debt with; the commission is what the debt grows by
        $this->assertSame('100000.00', Money::of((string) StoreTransaction::where('order_id', $order->id)->where('amount', '<', 0)->sum('amount'))->negated()->toString());
        $this->assertSame(['wallet settlement 12000.00', 'wallet delivery_service -12000.00'], array_values(array_filter($this->rows($order), fn (string $row) => str_starts_with($row, 'wallet') && !str_contains($row, 'commission'))));
        $this->assertSame(['90000.00', '10200.00', '11800.00'], $this->sides($order));
        $this->assertFalse(Money::of($owing->fresh()->wallet_balance)->isNegative());
    }

    public function test_the_pay_is_rounded_once_and_the_rest_is_rizqims(): void
    {
        foreach ([['0.01', '0.01', '0.00'], ['0.03', '0.03', '0.00'], ['0.10', '0.09', '0.01'], ['12345.67', '10493.82', '1851.85']] as [$fee, $pay, $rest]) {
            $order = $this->brought($this->store, attributes: ['total_price' => Money::of($fee)->plus('100000')->toString(), 'delivery_price' => $fee]);
            $delivery = Delivery::query()->where('order_id', $order->id)->sole();
            $this->assertSame([$pay, $rest], [$delivery->courier_pay, $delivery->platform_part], $fee);
        }
        // A discount ate into the fee: the courier made the whole way, the discount is RIZQIM's loss
        $order = $this->brought($this->store, attributes: ['total_price' => '7000.00', 'commission_rate' => '10.00']);
        $this->assertSame(['0.00', '10200.00', '-3200.00'], $this->sides($order));
    }

    public function test_a_late_payment_books_the_fee_with_the_settlement(): void
    {
        $order = $this->fleetOrder($this->store);
        // Paid when the courier took it, taken back and paid again: the settlement comes after the delivery
        $order->forceFill(['payment_status' => PaymentStatus::PENDING])->saveQuietly();
        app(OrderStatusService::class)->transition($order, OrderStatus::DELIVERED, null);
        $this->assertSame([], array_values(array_filter($this->rows($order), fn (string $row) => str_contains($row, 'delivery_service'))));
        $this->assertSame('10200.00', $this->earned($order)->toString());
        $order->refresh()->forceFill(['payment_status' => PaymentStatus::PAID])->saveQuietly();
        app(SettlementRecoveryService::class)->settleLatePayment($order);
        $this->assertSame(['90000.00', '10200.00', '11800.00'], $this->sides($order));
    }

    public function test_the_database_refuses_a_second_charge_and_a_changed_earning(): void
    {
        $order = $this->brought($this->store);
        $refused = function (\Closure $write, string $by) {
            try {
                DB::transaction($write);
                $this->fail("not refused: {$by}");
            } catch (QueryException $e) {
                $this->assertStringContainsString($by, $e->getMessage());
            }
        };
        $row = StoreWalletTransaction::where('order_id', $order->id)->where('type', 'delivery_service')->sole();
        $refused(fn () => $row->replicate()->save(), 'store_wallet_transactions_delivery_service_unique');
        $refused(fn () => FleetEntry::query()->sole()->replicate()->save(), 'op_id');
        $refused(fn () => DB::table('fleet_entries')->update(['amount' => 1]), 'never changed');
        $refused(fn () => DB::table('fleet_entries')->delete(), 'never changed');

        $own = $this->brought($this->store, attributes: ['payment_owner' => 'STORE']);
        $debt = StoreTransaction::where('order_id', $own->id)->where('type', 'delivery_service')->sole();
        $refused(fn () => $debt->replicate()->save(), 'store_transactions_delivery_service_unique');
    }

    // --- Who may carry

    public function test_only_a_paid_order_placed_as_rizqims_goes_to_its_courier(): void
    {
        $refusal = function (array $attributes, string $provider = 'click') {
            try {
                $this->fleetOrder($this->store, 'fleet', $attributes, $provider);
            } catch (OrderTransitionException $e) {
                return $e->reason ?? $e->getMessage();
            }

            return null;
        };
        $this->assertNull($refusal([]));
        $this->assertNull($refusal([], 'keshbek'));
        $this->assertSame('fleet_not_chosen', $refusal(['delivery_by' => null]));
        $this->assertSame('fleet_prepaid_only', $refusal([], 'cash'));
        $this->assertSame('fleet_prepaid_only', $refusal(['payment_status' => PaymentStatus::PENDING]));

        // The store's own courier takes it over: it is the store's again, the fee with it. Whoever had left with the food is paid
        $order = $this->fleetOrder($this->store);
        $own = \App\Models\User::create(['name' => 'Oz', 'phone' => '+998901110099', 'password' => bcrypt('x'), 'store_id' => $this->store->id]);
        Delivery::query()->where('order_id', $order->id)->sole()->update(['courier_id' => $own->id]);
        $this->assertSame(CourierKind::OWN, Delivery::query()->where('order_id', $order->id)->sole()->courier_kind);
        app(OrderStatusService::class)->transition($order, OrderStatus::DELIVERED, null);
        $this->assertSame(['102000.00', '10200.00', '-200.00'], $this->sides($order));
        $entry = FleetEntry::query()->where('order_id', $order->id)->sole();
        $this->assertSame([$this->rider()->id, FleetEntry::FAILED_TRIP], [$entry->courier_id, $entry->type]);

        // Before the food was theirs: nothing
        $order = $this->fleetOrder($this->store);
        Delivery::query()->where('order_id', $order->id)->sole()->update(['state' => 'accepted', 'picked_up_at' => null]);
        Delivery::query()->where('order_id', $order->id)->sole()->update(['courier_id' => $own->id]);
        app(OrderStatusService::class)->transition($order, OrderStatus::DELIVERED, null);
        $this->assertSame(['102000.00', '0.00', '10000.00'], $this->sides($order));
    }

    // --- Not taken at the door

    public function test_failed_at_the_door_the_courier_is_paid_by_rizqim_and_the_store_nothing(): void
    {
        foreach (['PLATFORM', 'STORE'] as $owner) {
            $order = $this->fleetOrder($this->store, attributes: ['payment_owner' => $owner]);
            $this->cancel($order);
            $this->assertSame([], $this->rows($order), 'nothing was booked and nothing is');
            $delivery = Delivery::query()->where('order_id', $order->id)->sole();
            $this->assertSame(['10200.00', '-10200.00'], [$delivery->courier_pay, $delivery->platform_part]);
            $entry = FleetEntry::query()->where('order_id', $order->id)->sole();
            $this->assertSame(['failed_trip', "failed_trip:{$delivery->uuid}"], [$entry->type, $entry->op_id]);
        }
    }

    /** The store's own request takes the tenant role (CI job tests-app-role), which has no right on RIZQIM's tables */
    public function test_in_the_stores_own_request_it_is_all_the_same(): void
    {
        [$kept, $failed] = [$this->fleetOrder($this->store), $this->fleetOrder($this->store)];
        app(\App\Support\Tenancy\TenantContext::class)->runAs($this->store->id, function () use ($kept, $failed) {
            app(OrderStatusService::class)->transition($kept, OrderStatus::DELIVERED, null);
            $this->cancel($failed);
        });
        $this->assertNull($kept->refresh()->settlement_failed_at, (string) $kept->settlement_error);
        $this->assertSame(['90000.00', '10200.00', '11800.00'], $this->sides($kept));
        $this->assertSame([[], '10200.00'], [$this->rows($failed), $this->earned($failed)->toString()]);
    }

    public function test_only_a_trip_that_was_made_is_paid(): void
    {
        // The store carried it; the food was not taken yet
        $own = $this->fleetOrder($this->store, 'own');
        $this->cancel($own);
        $waiting = $this->fleetOrder($this->store, attributes: ['status' => OrderStatus::COURIER_ASSIGNED]);
        Delivery::query()->where('order_id', $waiting->id)->sole()->update(['state' => 'accepted', 'picked_up_at' => null]);
        $this->cancel($waiting, CancelReason::STORE_CLOSED);
        $this->assertSame(0, FleetEntry::query()->count());

        // They had left with the food: whatever the reason
        foreach ([CancelReason::OTHER, CancelReason::STORE_CLOSED, CancelReason::DELIVERY_FAILED_REFUSED] as $reason) {
            $order = $this->fleetOrder($this->store);
            $this->cancel($order, $reason);
            $this->assertSame([[], '10200.00', '-10200.00'], [$this->rows($order), $this->earned($order)->toString(), (string) Delivery::query()->where('order_id', $order->id)->sole()->platform_part], $reason->value);
        }
    }

    // --- Given back

    /** @return array<string, array{0: string, 1: list<array{0: string, 1: string|null, 2: bool}>, 3: array{0: string, 1: string, 2: string}}> owner, refunds, [store, courier, RIZQIM] */
    public static function refunds(): array
    {
        return [
            'nothing' => ['PLATFORM', [], ['90000.00', '10200.00', '11800.00']],
            'everything' => ['PLATFORM', [['112000', null, false]], ['0.00', '10200.00', '-10200.00']],
            'half the food' => ['PLATFORM', [['50000', 'goods', false]], ['45000.00', '10200.00', '6800.00']],
            'all the food' => ['PLATFORM', [['100000', 'goods', false]], ['0.00', '10200.00', '1800.00']],
            'the fee' => ['PLATFORM', [['12000', 'delivery_fee', false]], ['90000.00', '10200.00', '-200.00']],
            'half the fee' => ['PLATFORM', [['6000', 'delivery_fee', false]], ['90000.00', '10200.00', '5800.00']],
            'the fee, then the food' => ['PLATFORM', [['12000', 'delivery_fee', false], ['100000', 'goods', false]], ['0.00', '10200.00', '-10200.00']],
            'the food, then the fee' => ['PLATFORM', [['100000', 'goods', false], ['12000', 'delivery_fee', false]], ['0.00', '10200.00', '-10200.00']],
            'everything, the courier\'s fault' => ['PLATFORM', [['112000', null, true]], ['90000.00', '10200.00', '-100200.00']],
            'half the food, the courier\'s fault' => ['PLATFORM', [['50000', 'goods', true]], ['90000.00', '10200.00', '-38200.00']],
            'half by the store, the rest by the fault' => ['PLATFORM', [['50000', 'goods', false], ['62000', null, true]], ['45000.00', '10200.00', '-55200.00']],
            'half by the fault, the rest by the store' => ['PLATFORM', [['50000', 'goods', true], ['62000', null, false]], ['45000.00', '10200.00', '-55200.00']],
            // The store collected 112 000 itself and gives it back itself: its rows are what it owes RIZQIM (- = it owes)
            'own account, nothing' => ['STORE', [], ['-22000.00', '10200.00', '11800.00']],
            'own account, everything' => ['STORE', [['112000', null, false]], ['0.00', '10200.00', '-10200.00']],
            'own account, half the food' => ['STORE', [['50000', 'goods', false]], ['-17000.00', '10200.00', '6800.00']],
            'own account, the fee' => ['STORE', [['12000', 'delivery_fee', false]], ['-10000.00', '10200.00', '-200.00']],
            'own account, everything, the fault' => ['STORE', [['112000', null, true]], ['90000.00', '10200.00', '-100200.00']],
        ];
    }

    /**
     * @param  list<array{0: string, 1: string|null, 2: bool}>  $refunds
     * @param  array{0: string, 1: string, 2: string}  $sides
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('refunds')]
    public function test_the_table_of_refunds(string $owner, array $refunds, array $sides): void
    {
        $order = $this->brought($this->store, attributes: ['payment_owner' => $owner]);
        foreach ($refunds as [$amount, $kind, $fault]) {
            $this->giveBack($order, $amount, $kind, $fault);
        }
        $this->assertSame($sides, $this->sides($order));
        $service = array_values(array_filter($this->rows($order), fn (string $row) => str_contains($row, 'delivery_service')));
        $this->assertSame($owner === 'PLATFORM' ? 'wallet delivery_service -12000.00' : 'debt delivery_service 12000.00', $service[0], 'the charge itself is never moved');

        // Everything booked is found again by a retry: not a row, not a tiyin
        app(SettlementRecoveryService::class)->book($order->fresh());
        $this->assertSame($sides, $this->sides($order));
    }

    public function test_a_store_in_debt_gets_the_same_table(): void
    {
        foreach (self::refunds() as $case => [$owner, $refunds, $sides]) {
            $order = $this->brought($this->storeWithTwoInvoices("Qarzli {$case}"), attributes: ['payment_owner' => $owner]);
            foreach ($refunds as [$amount, $kind, $fault]) {
                $this->giveBack($order, $amount, $kind, $fault);
            }
            $this->assertSame($sides, $this->sides($order), $case);
        }
    }

    public function test_the_fault_is_only_of_a_courier_who_brought_it(): void
    {
        foreach (['own', null] as $carrier) {
            $order = $this->brought($this->store, $carrier);
            $this->assertSame('not_by_fleet_courier', $this->refusedRefund(fn () => $this->giveBack($order, '50000', 'goods', true))->reason);
            $this->giveBack($order, '12000', 'delivery_fee');
            $this->assertSame(['90000.00', '0.00', '10000.00'], $this->sides($order), "the store's own delivery: its own fee");
        }
        $canceled = $this->cancel($this->fleetOrder($this->store), CancelReason::OTHER);
        $this->assertContains($this->refusedRefund(fn () => $this->giveBack($canceled, '50000', null, true))->reason, ['not_by_fleet_courier', 'nothing_to_refund']);

        // The booking is still to come: who bears it cannot be booked yet
        $order = $this->brought($this->store);
        $order->forceFill(['settlement_failed_at' => now()])->saveQuietly();
        $this->assertSame('settlement_pending', $this->refusedRefund(fn () => $this->giveBack($order, '50000', 'goods', true))->reason);
    }

    public function test_a_refund_before_the_booking_is_caught_up_with_it(): void
    {
        foreach ([[['12000', 'delivery_fee']], [['50000', 'goods']], [['50000', 'goods'], ['12000', 'delivery_fee']]] as $refunds) {
            $sound = $this->brought($this->store);
            $late = $this->fleetOrder($this->store);
            // Delivered, and its booking failed
            Order::whereKey($late->id)->update(['status' => 'delivered', 'settlement_failed_at' => now()]);
            Delivery::query()->where('order_id', $late->id)->update(['state' => 'delivered', 'completed_at' => now(), 'ended_at' => now()]);
            foreach ($refunds as [$amount, $kind]) {
                $this->giveBack($sound, $amount, $kind);
                $this->giveBack($late, $amount, $kind);
            }
            $this->assertSame([], $this->rows($late));
            $this->assertTrue(app(SettlementRecoveryService::class)->book($late->fresh()));
            $this->assertNull($late->fresh()->settlement_failed_at);
            $this->assertSame($this->sides($sound), $this->sides($late));
        }
    }

    // --- The switch

    public function test_the_switch_decides_new_orders_only(): void
    {
        config(['fleet.enabled' => false]);
        // On its way when it was switched off: it ends as it began
        $this->assertSame(['90000.00', '10200.00', '11800.00'], $this->sides($this->brought($this->store)));

        // An order of the store itself asks nothing of RIZQIM's tables and books what it always did
        $asked = [];
        DB::listen(function ($query) use (&$asked) {
            $asked[] = $query->sql;
        });
        $order = $this->brought($this->store, null, ['delivery_by' => null, 'commission_channel' => 'own_delivery']);
        $this->giveBack($order, '50000', 'goods');
        $this->giveBack($order, '12000', 'delivery_fee');
        $this->assertSame([], array_values(array_filter($asked, fn (string $sql) => preg_match('/fleet_|"deliveries"/', $sql) === 1)));
        $this->assertSame(['45000.00', '0.00', '5000.00'], $this->sides($order));
    }
}
