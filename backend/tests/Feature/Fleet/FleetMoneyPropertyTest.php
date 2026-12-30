<?php

namespace Tests\Feature\Fleet;

use App\Models\Order;
use App\Models\Store;
use App\Models\StoreTransaction;
use App\Models\StoreWalletTransaction;
use App\Services\Finance\SettlementRecoveryService;
use App\Support\Money;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Whoever carries, whoever holds the money, whatever ate into the price and whatever was given back: what the customer
 * paid is what the store, the courier and RIZQIM have of it, to the tiyin, and each has what docs/BILLING.md "RIZQIM
 * kuryeri" says. What the payment provider (Click, Payme) keeps of a payment is left out: no ledger here knows it.
 */
class FleetMoneyPropertyTest extends TestCase
{
    use FleetLedgerFixtures;
    use RefreshDatabase;

    /** @return array<string, array{0: string|null, 1: string, 2: bool}> */
    public static function carriers(): array
    {
        $cases = [];
        foreach (['fleet', 'own', null] as $carrier) {
            foreach (['PLATFORM', 'STORE'] as $owner) {
                foreach ([false, true] as $inDebt) {
                    $cases[($carrier ?? 'nobody written') . ", {$owner}" . ($inDebt ? ', a store in debt' : '')] = [$carrier, $owner, $inDebt];
                }
            }
        }

        return $cases;
    }

    /**
     * What the customer paid and how much of it is the fee, in tiyin: a plain order, one with odd tiyin, one with a promo
     * code on the food, one whose discount ate into the fee, one it left only a part of the fee of, and a free delivery.
     *
     * @return array<string, array{0: int, 1: int}> total, delivery_price
     */
    private static function prices(): array
    {
        return [
            'plain' => [11_200_000, 1_200_000], 'odd' => [7_433_333, 1_234_567], 'promo' => [9_700_000, 1_200_000],
            'the fee eaten into' => [700_000, 1_200_000], 'a tiyin' => [10_000_001, 1], 'free delivery' => [10_000_000, 0],
        ];
    }

    /** @return array<string, list<array{0: string, 1: float, 2: bool}>> of the food or of the fee, its share, the courier's fault */
    private static function refunds(bool $fleet): array
    {
        return [
            'none' => [],
            'full' => [['all', 1, false]],
            'food' => [['goods', 1, false]],
            'part of the food' => [['goods', 1 / 3, false]],
            'fee' => [['delivery_fee', 1, false]],
            'fee, a third of the food, the rest' => [['delivery_fee', 1, false], ['goods', 1 / 3, false], ['all', 1, false]],
            'three parts' => [['goods', 1 / 7, false], ['delivery_fee', 1 / 2, false], ['goods', 1 / 3, false]],
        ] + ($fleet ? [
            'full, the fault' => [['all', 1, true]],
            'food, then the fault' => [['goods', 1 / 3, false], ['all', 1, true]],
            'the fault, then food' => [['goods', 1 / 3, true], ['goods', 1 / 3, false]],
        ] : []);
    }

    #[DataProvider('carriers')]
    public function test_what_the_customer_paid_is_what_the_three_have(?string $carrier, string $owner, bool $inDebt): void
    {
        config(['fleet.enabled' => true]);
        $store = $inDebt ? $this->storeWithTwoInvoices('Qarzli') : $this->v2Store('Haq');
        $twin = $inDebt ? $this->storeWithTwoInvoices('Egizak') : $this->v2Store('Egizak');
        $providers = $owner === 'PLATFORM' ? ['click', 'payme', 'keshbek'] : ['click', 'payme'];
        $n = 0;
        foreach (self::prices() as $price => [$total, $deliveryPrice]) {
            foreach (self::refunds($carrier === 'fleet') as $name => $refunds) {
                $case = "{$price}, {$name}";
                $provider = $providers[$n++ % count($providers)];
                $attributes = ['total_price' => Money::fromTiyin($total)->toString(), 'delivery_price' => Money::fromTiyin($deliveryPrice)->toString(), 'payment_owner' => $owner];
                $order = $this->brought($store, $carrier, $attributes, $provider);
                // The same order at the store's own price: what it was before there was a RIZQIM courier
                $before = $carrier === 'fleet' ? null : $this->brought($twin, $carrier, $attributes + ['delivery_by' => null], $provider);

                $fee = min($deliveryPrice, $total);
                [$left, $given, $borne, $fault] = [['goods' => $total - $fee, 'delivery_fee' => $fee], 0, ['goods' => 0, 'delivery_fee' => 0], 0];
                foreach ([[null, 0, false], ...$refunds] as [$what, $share, $byFault]) {
                    if ($what !== null) {
                        $amount = $what === 'all' ? array_sum($left) : (int) floor($left[$what] * $share);
                        if ($amount === 0) {
                            continue;
                        }
                        foreach (array_filter([$order, $before]) as $one) {
                            $this->giveBack($one, Money::fromTiyin($amount)->toString(), $what === 'all' ? null : $what, $byFault);
                        }
                        foreach ($what === 'all' ? $left : [$what => $amount] as $kind => $part) {
                            $left[$kind] -= $part;
                            $borne[$kind] += $byFault ? 0 : $part;
                            $fault += $byFault ? $part : 0;
                        }
                        $given += $amount;
                    }
                    $this->assertSides($order, $carrier === 'fleet', $owner, $total, $fee, $given, $borne, $case);
                }
                app(SettlementRecoveryService::class)->book($order->fresh());
                $this->assertSides($order, $carrier === 'fleet', $owner, $total, $fee, $given, $borne, "{$case}, booked again");
                if ($before !== null) {
                    $this->assertSame($this->written($before), $this->written($order), "{$case}: a store that delivers itself has the rows it always had");
                }
            }
        }
        if ($carrier !== 'fleet') {
            $this->assertSame([$twin->fresh()->debt_balance, $twin->fresh()->wallet_balance], [$store->fresh()->debt_balance, $store->fresh()->wallet_balance]);
        }
        foreach ([[StoreWalletTransaction::class, 'wallet_balance'], [StoreTransaction::class, 'debt_balance']] as [$ledger, $balance]) {
            $this->assertSame($store->fresh()->{$balance}, Money::of((string) $ledger::where('store_id', $store->id)->sum('amount'))->toString(), 'the balance is the sum of its rows');
        }
    }

    /** @param  array{goods: int, delivery_fee: int}  $borne  given back not for the courier's fault, in tiyin */
    private function assertSides(Order $order, bool $fleet, string $owner, int $total, int $fee, int $given, array $borne, string $case): void
    {
        // A store that holds the money gave it back itself
        $store = $this->rowsOf($order)->toTiyin() + ($owner === 'STORE' ? $total - $given : 0);
        [$courier, $rizqim] = [$this->earned($order)->toTiyin(), $this->platformOf($order)->toTiyin()];
        $this->assertSame($total - $given, $store + $courier + $rizqim, "{$case}: it does not add up");

        $food = $total - $fee;
        $commission = Money::of($order->commission_amount)->toTiyin();
        $back = $food === 0 ? 0 : BigInteger::of($commission)->multipliedBy($borne['goods'])->dividedBy($food, RoundingMode::HalfUp)->toInt();
        $pay = $fleet ? BigInteger::of(Money::of($order->delivery_price)->toTiyin())->multipliedBy(85)->dividedBy(100, RoundingMode::HalfUp)->toInt() : 0;
        $expected = $food - $borne['goods'] - ($commission - $back) + ($fleet ? 0 : $fee - $borne['delivery_fee']);
        $this->assertSame([$expected, $pay, $total - $given - $expected - $pay], [$store, $courier, $rizqim], "{$case}: store, courier, RIZQIM");
        $this->assertSame($fleet && $fee > 0 ? 1 : 0, StoreWalletTransaction::where('order_id', $order->id)->where('type', 'delivery_service')->count()
            + StoreTransaction::where('order_id', $order->id)->where('type', 'delivery_service')->where('amount', '>', 0)->count(), "{$case}: the fee is charged once");
    }

    /** @return list<array<string, mixed>> the order's rows on both ledgers, everything but whose they are */
    private function written(Order $order): array
    {
        $rows = [];
        foreach ([StoreWalletTransaction::class, StoreTransaction::class] as $ledger) {
            foreach ($ledger::where('order_id', $order->id)->orderBy('id')->get() as $row) {
                $values = array_diff_key($row->getRawOriginal(), array_flip(['id', 'store_id', 'order_id', 'subscription_invoice_id', 'created_at', 'updated_at']));
                $rows[] = [$ledger, $row->getRawOriginal('subscription_invoice_id') !== null] + array_map(fn ($value) => is_string($value)
                    ? preg_replace('/OB-\d{6}-\d{6}/', 'OB', str_replace([(string) $order->short_code, (string) $order->uuid], ['CODE', 'UUID'], $value)) : $value, $values);
            }
        }

        return $rows;
    }
}
