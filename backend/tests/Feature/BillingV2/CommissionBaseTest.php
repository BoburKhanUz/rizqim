<?php

namespace Tests\Feature\BillingV2;

use App\Actions\Order\CreateOrderAction;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\StoreTransactionType;
use App\Models\Order;
use App\Models\OrderRefundRequest;
use App\Models\Payment;
use App\Models\PromoCode;
use App\Models\StoreTransaction;
use App\Models\StoreWalletTransaction;
use App\Services\Auth\ReferralService;
use App\Services\Finance\Billing\CommissionPolicy;
use App\Services\Finance\LedgerService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\TestCase;

/**
 * Owner decision 30.12.2026 (docs/BILLING.md "Komissiya asosi"): RIZQIM's commission is taken from the food, never from
 * the delivery fee: (total_price − delivery_price) × rate, for the store's own courier and RIZQIM's alike. An order
 * placed before keeps the amount it was placed with. Whatever the base, the store's share and the commission add up to
 * exactly what was paid.
 */
class CommissionBaseTest extends TestCase
{
    use OrderLifecycleFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpLifecycleStore();
        $this->store->forceFill(['commission_rate' => null, 'credit_limit' => -10000000])->save();
        $this->deliveryFee(12000);
    }

    private function deliveryFee(int $fee): void
    {
        $this->store->forceFill(['payment_settings' => ['delivery_fee' => $fee] + $this->store->payment_settings])->save();
    }

    private function ledger(): LedgerService
    {
        return app(LedgerService::class);
    }

    /** Paid to RIZQIM through Click (or keshbek) and delivered: the ledger as production books it. */
    private function delivered(Order $order, string $method = 'click'): Order
    {
        $order->forceFill([
            'status' => OrderStatus::DELIVERED, 'payment_method' => $method, 'payment_owner' => 'PLATFORM', 'payment_status' => PaymentStatus::PAID,
        ])->save();
        Payment::where('order_id', $order->id)->update(['provider' => $method, 'status' => 'paid', 'paid_at' => now()]);
        $this->ledger()->processOrderDelivered(Order::findOrFail($order->id));

        return $order->fresh();
    }

    /** What the order's ledger rows leave: [the store's share (wallet up, debt down), RIZQIM's commission]. */
    private function shares(Order $order): array
    {
        $rows = fn (string $model) => $model::where('order_id', $order->id)->get();
        $net = Money::zero();
        $commission = Money::zero();
        foreach ($rows(StoreWalletTransaction::class) as $row) {
            $net = $net->plus($row->amount);
            $type = $row->getRawOriginal('type');
            if ($type === StoreTransactionType::COMMISSION->value || ($type === StoreTransactionType::REFUND->value && Money::of($row->amount)->isPositive())) {
                $commission = $commission->minus($row->amount);
            }
        }
        foreach ($rows(StoreTransaction::class) as $row) {
            $net = $net->minus($row->amount);
            $type = $row->getRawOriginal('type');
            if ($type === StoreTransactionType::COMMISSION->value || ($type === StoreTransactionType::REFUND->value && Money::of($row->amount)->isNegative())) {
                $commission = $commission->plus($row->amount);
            }
        }

        return [$net->toString(), $commission->toString()];
    }

    private function refundPart(Order $order, string $amount, string $soFar): array
    {
        $request = OrderRefundRequest::create([
            'order_id' => $order->id, 'store_id' => $order->store_id, 'amount' => $amount, 'status' => OrderRefundRequest::APPROVED, 'reason' => 'Qisman',
        ]);

        return array_map(fn (Money $value) => $value->toString(), $this->ledger()->reverseDeliveredOrderShare($order, (int) $request->id, Money::of($soFar), Money::of($order->total_price)));
    }

    public function test_the_owners_example_for_both_kinds_of_courier(): void
    {
        foreach (['own' => 'own_delivery', 'fleet' => 'rizqim_courier'] as $courier => $channel) {
            $this->store->forceFill(['delivery_courier' => $courier])->save();
            $order = $this->checkout($this->customer, 2, 'cash', 'delivery')->fresh();

            // Food 100 000 + delivery 12 000: 10 000, not 11 200
            $this->assertSame(['112000.00', '12000.00'], [$order->total_price, $order->delivery_price]);
            $this->assertSame([$channel, '10.00', '10000.00'], [$order->commission_channel, $order->commission_rate, $order->commission_amount]);
        }

        // A pickup has no delivery fee, whatever the store's price for one
        $pickup = $this->checkout($this->customer, 2, 'cash', 'pickup')->fresh();
        $this->assertSame(['100000.00', '0.00', '10000.00'], [$pickup->total_price, $pickup->delivery_price, $pickup->commission_amount]);
    }

    public function test_free_delivery_and_a_promo_code(): void
    {
        $this->deliveryFee(0);
        $free = $this->checkout($this->customer, 2, 'cash', 'delivery')->fresh();
        $this->assertSame(['100000.00', '10000.00'], [$free->total_price, $free->commission_amount]);

        // The discount stays off the base, as before: (100 000 − 20 000) × 10 %, with the fee on top of the total
        $this->deliveryFee(12000);
        PromoCode::create(['code' => 'TAOM20', 'type' => 'fixed', 'value' => 20000, 'is_active' => true]);
        $promo = $this->checkout($this->customer, 2, 'cash', 'delivery', 'TAOM20')->fresh();
        $this->assertSame(['92000.00', '20000.00', '8000.00'], [$promo->total_price, $promo->discount, $promo->commission_amount]);

        // The code pays for all the food: only the fee is left to pay, and it bears no commission
        PromoCode::create(['code' => 'HAMMASI', 'type' => 'fixed', 'value' => 100000, 'is_active' => true]);
        $all = $this->checkout($this->customer, 2, 'cash', 'delivery', 'HAMMASI')->fresh();
        $this->assertSame(['12000.00', '0.00'], [$all->total_price, $all->commission_amount]);
    }

    public function test_the_base_is_never_below_zero_and_keeps_the_tiyin(): void
    {
        $this->assertSame('100000.00', CommissionPolicy::baseOf('112000', '12000')->toString());
        $this->assertSame('112000.00', CommissionPolicy::baseOf('112000', null)->toString());
        $this->assertSame('0.00', CommissionPolicy::baseOf('5000', '12000')->toString());
        $this->assertSame('0.00', CommissionPolicy::amountOf('5000', '12000', '10')->toString());
        $this->assertSame('3333.35', CommissionPolicy::amountOf('45333.45', '12000', '10')->toString());
    }

    public function test_the_stores_share_and_the_commission_are_exactly_what_was_paid(): void
    {
        // Click at an uneven rate and fee, and keshbek (RIZQIM pays the store in money)
        $this->store->forceFill(['commission_overrides' => ['own_delivery' => '7.77']])->save();
        $this->variant->forceFill(['price' => 33333])->save();
        $this->deliveryFee(11111);
        $click = $this->delivered($this->checkout($this->customer, 1, 'cash', 'delivery'));
        // 33 333 × 7,77 % = 2 589,9741
        $this->assertSame(['44444.00', '2589.97'], [$click->total_price, $click->commission_amount]);
        $this->assertSame(['41854.03', '2589.97'], $this->shares($click));

        $payer = $this->makeCustomer(200000);
        $keshbek = $this->delivered($this->checkout($payer, 1, 'keshbek', 'delivery'), 'keshbek');
        $this->assertSame(['41854.03', '2589.97'], $this->shares($keshbek));

        $store = $this->store->fresh();
        $this->assertSame('83708.06', Money::of($store->wallet_balance)->minus($store->debt_balance)->toString());
    }

    public function test_parts_and_the_whole_given_back(): void
    {
        $order = $this->delivered($this->checkout($this->customer, 2, 'cash', 'delivery'));
        $this->assertSame(['102000.00', '10000.00'], $this->shares($order));

        // A request names a sum, not what it is for: 12 000 of 112 000 takes back its share of everything booked, whether
        // it was meant as the delivery fee or as food. 10 000 × 12 / 112 = 1 071,43
        $this->assertSame(['commission' => '1071.43', 'settlement' => '12000.00', 'added_to_debt' => '0.00'], $this->refundPart($order, '12000', '12000'));
        $this->assertSame(['91071.43', '8928.57'], $this->shares($order));

        // Half of the rest, then the order's own refund: all of it is back, to the tiyin
        $this->refundPart($order, '50000', '62000');
        [$share, $commission] = $this->shares($order);
        $this->assertSame('50000.00', Money::of($share)->plus($commission)->toString());
        $this->ledger()->reverseDeliveredOrder($order);
        $this->assertSame(['0.00', '0.00'], $this->shares($order));
        $this->assertSame(['0.00', '0.00'], [$this->store->fresh()->debt_balance, $this->store->fresh()->wallet_balance]);
    }

    public function test_an_order_placed_under_the_old_rule_keeps_its_commission_when_delivered_and_refunded_later(): void
    {
        $order = $this->checkout($this->customer, 2, 'cash', 'delivery');
        $order->forceFill(['commission_amount' => '11200.00'])->save(); // 112 000 × 10 %, as checkout stored it until 30.12.2026
        $this->store->forceFill(['commission_overrides' => ['own_delivery' => '5']])->save();

        $order = $this->delivered($order);
        $this->assertSame('11200.00', $order->commission_amount);
        $this->assertSame(['100800.00', '11200.00'], $this->shares($order));

        $this->assertSame('11200.00', $this->ledger()->reverseDeliveredOrder($order)['commission']->toString());
        $this->assertSame(['0.00', '0.00'], $this->shares($order));
    }

    public function test_a_stored_order_read_without_its_snapshot_is_still_charged_the_snapshot(): void
    {
        $order = $this->checkout($this->customer, 2, 'cash', 'delivery');
        $order->forceFill(['commission_amount' => '11200.00', 'status' => OrderStatus::DELIVERED])->save();

        $this->ledger()->processOrderDelivered(Order::findOrFail($order->id, ['id', 'uuid', 'short_code', 'store_id', 'user_id', 'status', 'payment_status', 'payment_method', 'payment_owner', 'total_price', 'delivery_price', 'order_type', 'channel']));

        $this->assertSame(['11200.00'], StoreTransaction::where('order_id', $order->id)->where('type', StoreTransactionType::COMMISSION->value)->pluck('amount')->all());
    }

    public function test_an_order_built_in_memory_without_a_snapshot_is_charged_by_checkouts_rule(): void
    {
        $order = Order::create([
            'store_id' => $this->store->id, 'user_id' => $this->customer->id, 'status' => OrderStatus::DELIVERED,
            'order_type' => 'delivery', 'payment_method' => 'cash', 'total_price' => 112000, 'delivery_price' => 12000,
        ]);
        $this->ledger()->processOrderDelivered($order);

        $this->assertSame(['10000.00'], StoreTransaction::where('order_id', $order->id)->pluck('amount')->all());
    }

    public function test_the_referral_bonus_is_covered_by_the_foods_commission(): void
    {
        // The food alone has to bring the bonus' 5 000: a delivery fee no longer lifts a small order over it
        $small = app(CreateOrderAction::class)->execute($this->customer, [['variant_id' => $this->variant->uuid, 'quantity' => 1]], [
            'store_id' => $this->store->id, 'type' => 'delivery', 'payment_method' => 'cash', 'address' => 'Amir Temur 1', 'latitude' => 41.311081, 'longitude' => 69.240562,
        ]);
        $this->assertSame(['62000.00', '5000.00'], [$small->fresh()->total_price, $small->fresh()->commission_amount]);
        $this->assertNull(ReferralService::whyNotQualifying($this->payThroughPaylov($small)));

        $this->variant->forceFill(['price' => 45000])->save();
        $below = $this->checkout($this->customer, 1, 'cash', 'delivery');
        $this->assertSame(['57000.00', '4500.00'], [$below->fresh()->total_price, $below->fresh()->commission_amount]);
        $this->assertSame('commission_below_bonus', ReferralService::whyNotQualifying($this->payThroughPaylov($below)));
    }
}
