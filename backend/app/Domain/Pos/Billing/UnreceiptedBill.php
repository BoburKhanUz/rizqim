<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Fiscal\FiscalDocument;
use App\Domain\Fiscal\FiscalException;
use App\Domain\Fiscal\FiscalLine;
use App\Domain\Fiscal\FiscalLineBuilder;
use App\Domain\Fiscal\FiscalPayment;
use App\Domain\Fiscal\FiscalPaymentForm;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Fiscal\FiscalSettings;
use App\Domain\Fiscal\FiscalVat;
use App\Domain\Fiscal\TaxRegime;
use App\Domain\Pos\Contracts\PosTender;
use App\Models\OrderBill;
use App\Models\OrderBillItem;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Store;
use App\Support\Money;
use App\Support\Quantity;
use Closure;

/**
 * The sale document of a paid-for bill that has no receipt row, for a mark by hand (ManualFiscalMark): our own check
 * refused it (a dish without its MXIK), so it was never written and never sent. It is our record of the sale and is
 * NEVER sent to a provider: a line that has no code is kept without one, and the parts of a deposit or a certificate
 * are `prepayment` in cash, whatever form they were taken in. The key is the one BillFiscalizer asks with, so a bill
 * has one receipt whichever of the two is first.
 */
final class UnreceiptedBill
{
    public function __construct(
        private readonly BillFiscalizer $fiscalizer,
        private readonly FiscalLineBuilder $builder,
    ) {}

    /**
     * @param  list<Payment>  $payments  the payments that cover it, oldest first
     */
    public function document(OrderBill $bill, array $payments): FiscalDocument
    {
        $last = $payments !== [] ? $payments[count($payments) - 1] : null;
        $device = $last?->getAttribute('device_id');

        return new FiscalDocument(
            type: FiscalReceiptType::SALE,
            storeId: (int) $bill->store_id,
            branchId: $bill->branch_id !== null ? (int) $bill->branch_id : null,
            deviceId: $device !== null ? (int) $device : null,
            lines: $this->lines($bill),
            payments: array_map(fn (Payment $payment) => self::payment($payment), $payments),
            total: Money::of($bill->total),
            idempotencyKey: "pos-bill:{$bill->uuid}:sale",
            subjectType: OrderBill::FISCAL_SUBJECT,
            subjectId: (int) $bill->id,
            soldAt: $last?->offline_paid_at,
        );
    }

    /**
     * @return list<FiscalLine>
     */
    private function lines(OrderBill $bill): array
    {
        try {
            return $this->fiscalizer->lines($bill);
        } catch (FiscalException) {
            // One of them cannot be sent: each by itself, that one without what it lacks
        }

        $store = Store::findOrFail($bill->store_id);
        $rate = TaxRegime::ofStore($store->tax_regime)->defaultVatRate();
        $lines = [];
        $shares = OrderBillItem::where('bill_id', $bill->id)->orderBy('order_item_id')->get();
        $items = OrderItem::withTrashed()->whereIn('id', $shares->pluck('order_item_id'))->get()->keyBy('id');
        foreach ($shares as $share) {
            $item = $items->get($share->order_item_id);
            $amount = Money::of($share->amount)->minus($share->discount_amount);
            $quantity = BillableOrder::thousandths($share->quantity);
            if (!$item instanceof OrderItem || ($quantity === 0 && $amount->isZero())) {
                continue;
            }
            $quantity = BillableOrder::quantityOf(max(1, $quantity));
            $name = trim((string) $item->product_name) . (filled($item->variant_name) ? " ({$item->variant_name})" : '');
            $lines[] = self::coded(fn () => $this->builder->forOrderItem($item, $quantity, $amount), $name, $item->unit->label(), $quantity, Money::of($item->unit_price), $amount, $rate);
        }
        foreach (OrderBill::CHARGES as $charge => $column) {
            $amount = Money::of($bill->getAttribute($column));
            if ($amount->isPositive()) {
                $known = in_array($charge, FiscalSettings::CHARGES, true) ? FiscalSettings::of($store)->charge($charge) : ['name' => 'Banket xizmati', 'unit' => 'xizmat'];
                $lines[] = self::coded(fn () => $this->builder->forCharge($store, $charge, $amount), $known['name'], $known['unit'], Quantity::of(1), $amount, $amount, $rate);
            }
        }

        return $lines;
    }

    /**
     * The line as it would be sent, or the same one without its code.
     *
     * @param  Closure(): FiscalLine  $build
     */
    private static function coded(Closure $build, string $name, string $unit, Quantity $quantity, Money $price, Money $amount, string $rate): FiscalLine
    {
        try {
            return $build();
        } catch (FiscalException) {
            return new FiscalLine(
                name: mb_substr($name, 0, 255), mxikCode: '', packageCode: null, unit: $unit, quantity: $quantity, unitPrice: $price,
                amount: $amount, vatRate: $rate, vatAmount: FiscalVat::included($amount, $rate),
            );
        }
    }

    private static function payment(Payment $payment): FiscalPayment
    {
        $amount = Money::of($payment->amount);

        return match (PosTender::tryFrom((string) $payment->provider)) {
            PosTender::CARD => new FiscalPayment(FiscalPaymentForm::CARD, $amount, cardType: $payment->getAttribute('card_type'), transactionId: $payment->getAttribute('transaction_id'), cardLast4: $payment->getAttribute('card_last4')),
            PosTender::QR => new FiscalPayment(FiscalPaymentForm::QR, $amount),
            PosTender::PREPAYMENT, PosTender::VOUCHER => new FiscalPayment(FiscalPaymentForm::CASH, $amount, prepayment: true),
            PosTender::ACCOUNT => new FiscalPayment(FiscalPaymentForm::CASH, $amount, credit: true),
            default => new FiscalPayment(FiscalPaymentForm::CASH, $amount),
        };
    }
}
