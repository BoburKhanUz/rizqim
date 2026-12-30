<?php

namespace Tests\Feature\Fleet;

use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Fleet\Models\FleetEntry;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderLedgerReversal;
use App\Models\OrderRefundRequest;
use App\Models\Payment;
use App\Models\Store;
use App\Models\StoreTransaction;
use App\Models\StoreWalletTransaction;
use App\Models\User;
use App\Services\Admin\Orders\RefundRequestService;
use App\Services\Finance\Billing\CommissionPolicy;
use App\Support\Money;
use Tests\Feature\AdminFinance\FinanceFixtures;

/** Orders priced by RIZQIM's tariff: 100 000 of food and a fee of 12 000, 10% commission, 85% of the fee the courier's. */
trait FleetLedgerFixtures
{
    use FinanceFixtures;

    private ?User $rider = null;

    /** A RIZQIM courier: an account of no store. */
    protected function rider(): User
    {
        return $this->rider ??= User::create(['name' => 'Yetkazuvchi', 'phone' => '+998901110088', 'password' => bcrypt('x')]);
    }

    /**
     * On its way, paid; $carrier: `fleet`, `own` (the store's own courier) or null (no delivery row at all).
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function fleetOrder(Store $store, ?string $carrier = 'fleet', array $attributes = [], string $provider = 'click'): Order
    {
        $attributes += ['total_price' => '112000.00', 'delivery_price' => '12000.00', 'commission_rate' => '10.00', 'payment_owner' => 'PLATFORM', 'delivery_by' => 'rizqim'];
        $courier = match ($carrier) {
            'fleet' => $this->rider(),
            'own' => User::query()->firstOrCreate(['phone' => "+99890222{$store->id}"], ['name' => 'Oz kuryeri', 'password' => bcrypt('x'), 'store_id' => $store->id]),
            default => null,
        };
        $order = $this->financeOrder($store, $attributes + [
            'courier_id' => $courier?->id,
            'status' => OrderStatus::ON_THE_WAY, 'order_type' => 'delivery', 'payment_method' => $provider, 'commission_channel' => 'rizqim_courier',
            'payment_status' => PaymentStatus::PAID,
            'delivery_fee_breakdown' => ($attributes['delivery_by'] ?? null) === 'rizqim' ? ['delivery_by' => 'rizqim', 'courier_share' => '85.00'] : null,
            'commission_amount' => CommissionPolicy::amountOf($attributes['total_price'], $attributes['delivery_price'], $attributes['commission_rate'])->toString(),
        ]);
        if (Money::of($order->total_price)->isPositive()) {
            Payment::create(['order_id' => $order->id, 'store_id' => $store->id, 'provider' => $provider, 'amount' => $order->total_price, 'status' => 'paid', 'paid_at' => now()]);
        }
        if ($carrier !== null) {
            Delivery::query()->create([
                'store_id' => $store->id, 'order_id' => $order->id, 'state' => 'picked_up', 'picked_up_at' => now(), 'assigned_at' => now(),
                'courier_id' => $courier?->id, 'courier_kind' => $carrier === 'fleet' ? CourierKind::FLEET : CourierKind::OWN,
            ]);
        }

        return $order->refresh();
    }

    /** @param  array<string, mixed>  $attributes */
    protected function brought(Store $store, ?string $carrier = 'fleet', array $attributes = [], string $provider = 'click'): Order
    {
        $order = $this->fleetOrder($store, $carrier, $attributes, $provider);
        app(\App\Services\Order\OrderStatusService::class)->transition($order, OrderStatus::DELIVERED, null);
        $this->assertNull($order->refresh()->settlement_failed_at, (string) $order->settlement_error);

        return $order;
    }

    protected function giveBack(Order $order, string $amount, ?string $kind = null, bool $fault = false): OrderRefundRequest
    {
        $this->asker ??= $this->makeMember(\App\Enums\PlatformRole::OPERATOR);
        $this->approver ??= $this->makeMember(\App\Enums\PlatformRole::FINANCE);
        $service = app(RefundRequestService::class);

        return $service->approve($service->request($order->fresh(), $this->asker, $amount, 'Qaytarish', $kind, $fault), $this->approver, null)['request'];
    }

    private ?User $asker = null;

    private ?User $approver = null;

    /** What the rows of the order left the store: its wallet up, its debt down. */
    protected function rowsOf(Order $order): Money
    {
        return Money::of((string) StoreWalletTransaction::where('order_id', $order->id)->sum('amount'))->minus((string) StoreTransaction::where('order_id', $order->id)->sum('amount'));
    }

    /** The courier's earning by the order. */
    protected function earned(Order $order): Money
    {
        return Money::of((string) FleetEntry::query()->where('order_id', $order->id)->sum('amount'));
    }

    /** RIZQIM's side, counted from what was frozen and recorded: its commission, its part of the fee, less what it bore of refunds. */
    protected function platformOf(Order $order): Money
    {
        $commission = Money::of($order->commission_amount);
        $platform = Money::of((string) ($order->newQuery()->whereKey($order->id)->join('deliveries', 'deliveries.order_id', '=', 'orders.id')->value('platform_part') ?? '0'));
        foreach (OrderLedgerReversal::where('order_id', $order->id)->get() as $reversal) {
            $commission = $commission->minus($reversal->components['commission_wallet'])->minus($reversal->components['commission_debt']);
            $platform = $platform->minus((string) ($reversal->components['platform'] ?? '0'));
        }

        return $commission->plus($platform);
    }

    /** @return list<string> "wallet settlement 112000.00", in the order they were written */
    protected function rows(Order $order): array
    {
        $of = fn (string $ledger, string $name) => $ledger::where('order_id', $order->id)->orderBy('id')->get()->map(fn ($row) => "{$name} {$row->getRawOriginal('type')} " . Money::of((string) $row->amount)->toString())->all();

        return [...$of(StoreWalletTransaction::class, 'wallet'), ...$of(StoreTransaction::class, 'debt')];
    }

    /** @return array{0: string, 1: string, 2: string} what is left to the store by the ledger, the courier and RIZQIM */
    protected function sides(Order $order): array
    {
        return [$this->rowsOf($order)->toString(), $this->earned($order)->toString(), $this->platformOf($order)->toString()];
    }
}
