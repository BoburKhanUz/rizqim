<?php

namespace Tests\Feature\PosOwnerReports;

use App\Domain\Pos\Shifts\ShiftStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderBillItem;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PosShift;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\PosBilling\PosBillingFixtures;

/**
 * H wave helpers (hourly sales, accountant's workbook): closed shifts on chosen business days, paid bills with their
 * lines, charges and payments at chosen moments, and owner-API requests as a given person.
 */
trait OwnerReportFixtures
{
    use PosBillingFixtures;

    /**
     * A closed shift of a branch on a business day (UTC moments).
     */
    protected function shiftOn(string $businessDate, ?int $branchId = null, ?string $openedAt = null, ?string $closedAt = null, ?int $zNumber = null): PosShift
    {
        $branchId ??= $this->branch->id;
        $openedAt ??= "{$businessDate} 03:00:00";
        $closedAt ??= Carbon::parse($openedAt, 'UTC')->addHours(18)->toDateTimeString();

        return PosShift::create([
            'store_id' => $this->store->id,
            'branch_id' => $branchId,
            'device_id' => $branchId === $this->branch->id ? $this->till['device']->id : null,
            'business_date' => $businessDate,
            'status' => ShiftStatus::CLOSED->value,
            'opened_by' => $this->cashier->id,
            'opened_at' => Carbon::parse($openedAt, 'UTC'),
            'closed_by' => $this->cashier->id,
            'closed_at' => Carbon::parse($closedAt, 'UTC'),
            'opening_cash' => '0',
            'z_number' => $zNumber,
        ]);
    }

    /**
     * A paid bill of a POS order with one payment.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3?: int|null}>  $lines  name, quantity, amount, variant id
     * @param  array<string, string>  $bill  discount, service_charge_amount, packaging_amount, ... of the bill
     */
    protected function sale(PosShift $shift, array $lines, string $paidAt, string $tender = 'cash', array $bill = [], ?string $offlineAt = null, string $status = 'paid'): OrderBill
    {
        $order = Order::create([
            'store_id' => $this->store->id,
            'branch_id' => $shift->branch_id,
            'user_id' => $this->cashier->id,
            'status' => OrderStatus::DELIVERED,
            'order_type' => 'dine_in',
            'channel' => 'pos_hall',
            'payment_method' => 'cash',
            'payment_owner' => 'STORE',
            'commission_amount' => 0,
            'guests_count' => 2,
            'device_id' => $this->till['device']->id,
            'version' => 1,
        ]);

        $subtotal = Money::zero();
        $items = [];
        foreach ($lines as $line) {
            [$name, $quantity, $amount] = $line;
            $items[] = [OrderItem::create([
                'order_id' => $order->id,
                'product_variant_id' => $line[3] ?? null,
                'product_name' => $name,
                'quantity' => $quantity,
                'unit' => 'piece',
                'unit_price' => Money::of($amount)->toString(),
                'total_price' => Money::of($amount)->toString(),
            ]), $quantity, $amount];
            $subtotal = $subtotal->plus($amount);
        }

        $charges = ['service_charge_amount', 'room_fee_amount', 'min_spend_topup_amount', 'place_fee_amount', 'packaging_amount', 'banquet_amount'];
        $total = $subtotal->minus($bill['discount'] ?? 0);
        foreach ($charges as $column) {
            $total = $total->plus($bill[$column] ?? 0);
        }

        $order->forceFill(['subtotal' => $subtotal->toString(), 'total_price' => $total->toString()])->save();

        $row = OrderBill::create($bill + [
            'store_id' => $this->store->id,
            'branch_id' => $shift->branch_id,
            'order_id' => $order->id,
            'number' => 1,
            'status' => 'paid',
            'subtotal' => $subtotal->toString(),
            'total' => $total->toString(),
            'basis' => Str::random(16),
            'paid_at' => Carbon::parse($paidAt, 'UTC'),
            'shift_id' => $shift->id,
            'created_by' => $this->cashier->id,
        ]);
        foreach ($items as [$item, $quantity, $amount]) {
            OrderBillItem::create(['bill_id' => $row->id, 'order_item_id' => $item->id, 'quantity' => $quantity, 'amount' => Money::of($amount)->toString(), 'discount_amount' => '0']);
        }

        Payment::create([
            'order_id' => $order->id,
            'store_id' => $this->store->id,
            'provider' => $tender,
            'amount' => $total->toString(),
            'status' => $status === 'refunded' ? PaymentStatus::REFUNDED->value : PaymentStatus::PAID->value,
            'paid_at' => Carbon::parse($paidAt, 'UTC'),
            'offline_paid_at' => $offlineAt !== null ? Carbon::parse($offlineAt, 'UTC') : null,
            'shift_id' => $shift->id,
            'bill_id' => $row->id,
            'device_id' => $this->till['device']->id,
        ]);

        return $row;
    }

    protected function ask(User $user, string $uri): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($user, 'sanctum')->getJson('/api/v1' . $uri);
    }
}
