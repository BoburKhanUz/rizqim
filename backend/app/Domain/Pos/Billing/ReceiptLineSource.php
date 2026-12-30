<?php

namespace App\Domain\Pos\Billing;

use App\Domain\Fiscal\ComboFiscalMode;
use App\Domain\Fiscal\ComboFiscalSplit;
use App\Domain\Fiscal\FiscalException;
use App\Domain\Fiscal\FiscalLine;
use App\Domain\Fiscal\FiscalLineBuilder;
use App\Domain\Fiscal\FiscalSettings;
use App\Domain\Fiscal\FiscalSnapshot;
use App\Domain\Fiscal\FiscalVat;
use App\Domain\Fiscal\TaxRegime;
use App\Domain\Pos\Banquet\Ops\BanquetFiscal;
use App\Domain\Pos\Takeaway\PackagingFiscal;
use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderBillItem;
use App\Models\OrderItem;
use App\Models\PosRefund;
use App\Models\Product;
use App\Models\Store;
use App\Support\Money;
use App\Support\Quantity;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Closure;

/**
 * Where the lines of a POS receipt come from: a bill's sale receipt from the bill's own shares and today's menu, a
 * refund's from the REGISTERED sale receipt it gives (part of) back. Sums, quantities and prices are always those of
 * the bill; only the fiscal data (MXIK, package code, unit, VAT rate) are read anew, in the tax regime of the sale's day.
 */
final class ReceiptLineSource
{
    /** How a part's quantity and price follow its sum when only a share of it is given back */
    private const ITEM = 'item'; // the quantity in proportion, the price as sold
    private const FEE = 'fee'; // one service at the price of the share
    private const SPREAD = 'spread'; // the quantity in proportion, the price what the sum makes it

    public function __construct(private readonly FiscalLineBuilder $builder) {}

    /**
     * The lines of the bill's sale receipt, in $regime (null: the store's of now).
     *
     * @return list<FiscalLine>
     *
     * @throws FiscalException 422 when a line cannot be receipted (no MXIK...)
     */
    public function saleLines(OrderBill $bill, ?TaxRegime $regime = null): array
    {
        $lines = array_map(fn (array $part) => $part['line'](Money::fromTiyin($part['amount']), $part['quantity']), $this->parts($bill));

        return self::under($regime, Store::findOrFail($bill->store_id), $lines);
    }

    /**
     * Lines made in the store's regime of now, at the rates of $regime.
     *
     * @param  list<FiscalLine>  $lines
     * @return list<FiscalLine>
     */
    private static function under(?TaxRegime $regime, Store $store, array $lines): array
    {
        if ($regime === null || $regime === TaxRegime::ofStore($store->tax_regime)) {
            return $lines;
        }
        $rates = Product::withTrashed()->whereIn('id', array_filter(array_map(fn (FiscalLine $line) => $line->productId, $lines)))->pluck('vat_rate', 'id');

        return array_map(fn (FiscalLine $line) => $line->atRate($regime->vatRateOf($line->productId !== null ? $rates->get($line->productId) : null)), $lines);
    }

    /**
     * The refunded share of the bill's lines: the amount spread over them in proportion (largest remainder), each
     * line's quantity in the same proportion (at least 0.001).
     *
     * $sale: the registered receipt of the sale. The refund then says ITS codes, units, names and VAT rates, in its tax
     * regime: the menu may have been put right (or emptied) since. When its lines carry no codes while the store must
     * send them (sold before its fiscal mode was on), today's menu gives them, in the sale's regime still. A sale marked by
     * hand keeps its lines also without codes: its refund is never sent by us. Without it: all of today.
     *
     * @return list<FiscalLine>
     *
     * @throws FiscalException
     */
    public function refundLines(OrderBill $bill, Money $amount, ?FiscalReceipt $sale = null): array
    {
        $hand = $sale?->markedByHand() === true;
        try {
            $parts = $this->parts($bill);
        } catch (FiscalException $e) {
            // They only say which registered line is a fee
            $parts = $hand ? [] : throw $e;
        }
        $store = Store::findOrFail($bill->store_id);
        $made = $sale !== null ? TaxRegime::ofStore($sale->tax_regime) : null;
        $registered = $sale !== null ? array_map(fn (array $row) => FiscalSnapshot::line($row), $sale->lines) : [];
        if ($sale !== null && $registered !== [] && ($hand || !FiscalSettings::of($store)->enabled() || !array_filter($registered, fn (FiscalLine $line) => trim($line->mxikCode) === ''))) {
            $parts = $this->registeredParts($registered, $parts);
            $made = null; // at the sale's rates already
        }
        $shares = Allocation::proportional($amount->toTiyin(), array_column($parts, 'amount'));

        $lines = [];
        foreach ($parts as $k => $part) {
            if ($shares[$k] === 0) {
                continue;
            }
            $quantity = $part['amount'] > 0
                ? BigInteger::of(BillableOrder::thousandths($part['quantity']->toString()))
                    ->multipliedBy($shares[$k])->plus(intdiv($part['amount'], 2))->quotient($part['amount'])->toInt()
                : 0;
            $lines[] = $part['line'](Money::fromTiyin($shares[$k]), BillableOrder::quantityOf(max(1, $quantity)));
        }

        return self::under($made, $store, $lines);
    }

    /**
     * The sale receipt a refund of the bill names, whatever its state.
     */
    public function saleReceipt(OrderBill $bill): ?FiscalReceipt
    {
        $uuid = $bill->getAttribute('fiscal_receipt_uuid');

        return $uuid !== null ? FiscalReceipt::where('store_id', $bill->store_id)->where('uuid', $uuid)->first() : null;
    }

    /**
     * What a written receipt is of and the lines it would have today in a tax regime (a refund: always its sale's); null:
     * nothing to build them from (another kind of receipt, or its bill is gone), it goes as it was written.
     *
     * @return array{total: Money, lines: Closure(TaxRegime): list<FiscalLine>}|null
     */
    public function of(FiscalReceipt $receipt): ?array
    {
        if ($receipt->subject_id === null) {
            return null;
        }
        if ($receipt->subject_type === OrderBill::FISCAL_SUBJECT) {
            $bill = OrderBill::where('store_id', $receipt->store_id)->find($receipt->subject_id);

            return $bill !== null ? ['total' => Money::of($bill->total), 'lines' => fn (TaxRegime $regime) => $this->saleLines($bill, $regime)] : null;
        }
        if ($receipt->subject_type === PosRefund::FISCAL_SUBJECT) {
            $refund = PosRefund::where('store_id', $receipt->store_id)->find($receipt->subject_id);
            $bill = $refund !== null ? OrderBill::find($refund->bill_id) : null;
            $sale = $receipt->originalReceipt;
            if ($refund === null || $bill === null || $sale === null) {
                return null;
            }

            return ['total' => Money::of($refund->amount), 'lines' => fn (TaxRegime $regime) => $this->refundLines($bill, Money::of($refund->amount), $sale)];
        }

        return null;
    }

    /**
     * The registered sale's lines as parts. The bill's own parts say which line is a dish and which a fee; they are read
     * from the end, for a combo may have been written as one line then and as its parts now.
     *
     * @param  list<FiscalLine>  $lines
     * @param  list<array{amount: int, quantity: Quantity, kind: string, line: Closure(Money, Quantity): FiscalLine}>  $parts
     * @return list<array{amount: int, quantity: Quantity, kind: string, line: Closure(Money, Quantity): FiscalLine}>
     */
    private function registeredParts(array $lines, array $parts): array
    {
        $kinds = array_fill(0, count($lines), self::ITEM);
        for ($i = count($lines) - 1, $k = count($parts) - 1; $i >= 0 && $k >= 0 && $lines[$i]->amount->toTiyin() === $parts[$k]['amount']; $i--, $k--) {
            $kinds[$i] = $parts[$k]['kind'];
        }

        return array_map(fn (FiscalLine $line, string $kind) => [
            'amount' => $line->amount->toTiyin(),
            'quantity' => $line->quantity,
            'kind' => $kind,
            'line' => function (Money $money, Quantity $quantity) use ($line, $kind): FiscalLine {
                return new FiscalLine(
                    name: $line->name,
                    mxikCode: $line->mxikCode,
                    packageCode: $line->packageCode,
                    unit: $line->unit,
                    quantity: $kind === self::FEE ? Quantity::of(1) : $quantity,
                    unitPrice: match ($kind) {
                        self::FEE => $money,
                        self::SPREAD => Money::of(BigDecimal::of($money->toString())->dividedBy($quantity->toBigDecimal(), Money::SCALE, RoundingMode::HalfUp)),
                        default => $line->unitPrice,
                    },
                    amount: $money,
                    vatRate: $line->vatRate,
                    vatAmount: FiscalVat::included($money, $line->vatRate),
                    commissionerTin: $line->commissionerTin,
                    markingCode: $line->markingCode,
                );
            },
        ], $lines, $kinds);
    }

    /**
     * The bill's receipt parts: each line share (amount after discount, quantity) and each charge, with a maker.
     *
     * @return list<array{amount: int, quantity: Quantity, kind: string, line: Closure(Money, Quantity): FiscalLine}>
     */
    private function parts(OrderBill $bill): array
    {
        $parts = [];
        $shares = OrderBillItem::where('bill_id', $bill->id)->orderBy('order_item_id')->get();
        $items = OrderItem::withTrashed()->whereIn('id', $shares->pluck('order_item_id'))->get()->keyBy('id');
        $store = Store::findOrFail($bill->store_id);
        // P6-31: a combo is one line (its own MXIK) unless the store splits combos by their parts
        $splitCombos = FiscalSettings::of($store)->comboFiscalMode() === ComboFiscalMode::SPLIT;

        foreach ($shares as $share) {
            $item = $items->get($share->order_item_id);
            if (!$item instanceof OrderItem) {
                continue;
            }
            $amount = Money::of($share->amount)->minus($share->discount_amount);
            $quantity = BillableOrder::thousandths($share->quantity);
            if ($quantity === 0 && $amount->isZero()) {
                continue;
            }
            if ($splitCombos && $item->isComboLine()) {
                foreach (ComboFiscalSplit::shares($item, $amount->toTiyin(), BillableOrder::quantityOf(max(1, $quantity))) as $part) {
                    $parts[] = [
                        'amount' => $part['amount'],
                        'quantity' => $part['quantity'],
                        'kind' => self::ITEM,
                        'line' => fn (Money $money, Quantity $qty) => $this->builder->forOrderItem($part['item'], $qty, $money),
                    ];
                }

                continue;
            }
            $parts[] = [
                'amount' => $amount->toTiyin(),
                'quantity' => BillableOrder::quantityOf(max(1, $quantity)),
                'kind' => self::ITEM,
                'line' => fn (Money $money, Quantity $qty) => $this->builder->forOrderItem($item, $qty, $money),
            ];
        }

        foreach (OrderBill::CHARGES as $charge => $column) {
            $amount = Money::of($bill->getAttribute($column));
            // P6-34: the packaging share as one receipt line per packaging line, each with its own MXIK.
            // P6-54: an event's package, hall rent and extras: one receipt line per part, each with its own MXIK
            if ($charge === PackagingFiscal::CHARGE || $charge === BanquetFiscal::CHARGE) {
                $order = Order::find($bill->order_id);
                if ($order !== null) {
                    $spread = $charge === PackagingFiscal::CHARGE
                        ? PackagingFiscal::parts($store, $order, $amount->toTiyin())
                        : BanquetFiscal::parts($store, $order, $amount->toTiyin());
                    array_push($parts, ...array_map(fn (array $part) => $part + ['kind' => self::SPREAD], $spread));
                }
                continue;
            }
            if ($amount->isPositive()) {
                $parts[] = [
                    'amount' => $amount->toTiyin(),
                    'quantity' => Quantity::of(1),
                    'kind' => self::FEE,
                    'line' => fn (Money $money, Quantity $qty) => $this->builder->forCharge($store, $charge, $money),
                ];
            }
        }

        return $parts;
    }
}
