<?php

namespace App\Domain\Pos\Billing;

use App\Models\PosRefund;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Review L (LH 4): refunds of earlier sales as the reports name them (today's X/Z, day report, profit report): which
 * bill it was and when it was sold, how much went back and how.
 */
final class LateRefundLines
{
    /**
     * `number`: the bill as the guest's receipt has it (`POSAB12CD-1`); null for money that was on no bill. `sale_date`:
     * the business day of the shift that took the payment.
     */
    public const LINE = 'array{number: string|null, sale_date: string|null, amount: string, method: string}';

    /**
     * @param  Collection<int, PosRefund>  $refunds
     * @param  array<int, string>  $amounts  refund id => what to name of it, when not all (money taken again since: ProfitReport)
     * @return list<array{number: string|null, sale_date: string|null, amount: string, method: string}>
     */
    public static function of(Collection $refunds, array $amounts = []): array
    {
        if ($refunds->isEmpty()) {
            return [];
        }
        $rows = DB::table('pos_refunds')
            ->whereIn('pos_refunds.id', $refunds->pluck('id')->all())
            ->whereIn('pos_refunds.store_id', $refunds->pluck('store_id')->unique()->values()->all())
            ->leftJoin('orders', 'orders.id', '=', 'pos_refunds.order_id')
            ->leftJoin('order_bills', 'order_bills.id', '=', 'pos_refunds.bill_id')
            ->leftJoin('payments', 'payments.id', '=', 'pos_refunds.payment_id')
            ->leftJoin('pos_shifts', 'pos_shifts.id', '=', 'payments.shift_id')
            ->orderBy('pos_refunds.id')
            ->get(['pos_refunds.id', 'pos_refunds.amount', 'pos_refunds.method', 'orders.short_code', 'orders.business_date as order_date', 'order_bills.number', 'pos_shifts.business_date']);

        return array_values($rows->map(fn (object $row) => [
            'number' => $row->short_code !== null ? $row->short_code . ($row->number !== null ? '-' . (int) $row->number : '') : null,
            'sale_date' => ($date = $row->business_date ?? $row->order_date) !== null ? substr((string) $date, 0, 10) : null,
            'amount' => Money::of($amounts[(int) $row->id] ?? $row->amount)->toString(),
            'method' => (string) $row->method,
        ])->all());
    }

    /**
     * One line as a person reads it: "#POSAB12CD-1 (28.12.2026): 50 000 so'm, naqd". $som writes a sum of money.
     *
     * @param  array<string, mixed>  $line  LINE
     * @param  \Closure(string): string  $som
     */
    public static function text(array $line, \Closure $som): string
    {
        $methods = ['cash' => 'naqd', 'card' => 'karta', 'qr' => 'QR', 'prepayment' => 'zakladga', 'account' => 'nasiyadan', 'voucher' => 'sertifikatga'];
        $date = is_string($line['sale_date'] ?? null) ? implode('.', array_reverse(explode('-', $line['sale_date']))) : null;
        $method = (string) ($line['method'] ?? '');

        return (is_string($line['number'] ?? null) ? '#' . $line['number'] : 'Schyotsiz to\'lov') . ($date !== null ? " ({$date})" : '')
            . ': ' . $som((string) ($line['amount'] ?? '0')) . ', ' . ($methods[$method] ?? $method);
    }
}
