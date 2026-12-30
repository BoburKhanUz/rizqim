<?php

namespace App\Domain\Pos\Brands;

use App\Domain\Courier\Enums\CourierKind;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Fleet\FleetDelivery;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Brand;
use App\Models\ChannelCommission;
use App\Models\Store;
use App\Services\Finance\Billing\CommissionPolicy;
use App\Support\Money;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * P6-55: the channel net revenue report ("Kanal bo'yicha sof tushum"): per period × channel × brand — orders, gross,
 * discounts, refunds, commission and net. Rules (docs/API.md "Ko'p brend"):
 *
 *  - Orders: the store's (or one branch's) orders placed in the period (store time zone days, compared in UTC as the
 *    sales report does) that were sold: `delivered` (closed) or later `refunded`.
 *  - gross = what the order cost before its discount (total_price + discount, so delivery, service, packaging lines
 *    included); discounts = its discount; refunds = the POS refunds (pos_refunds), or the whole total of an order
 *    refunded without one; commission = the owner's percent for the channel × total_price when the owner set one
 *    (an aggregator's, ChannelCommissions), else the order's own RIZQIM commission snapshot (orders.commission_amount,
 *    docs/BILLING.md "Komissiya kanal bo'yicha"). RIZQIM's own channels (Telegram, the mobile app) show what was really
 *    charged, whatever percent is set: the percent is only for an order without a snapshot (no rate — placed before
 *    Billing v2 — and no amount), of the food without the delivery fee (CommissionPolicy::baseOf).
 *    net = gross − discounts − refunds − commission.
 *  - A refund belongs to the day the money went back (L review F2, as in the day and profit reports): the business day
 *    of its shift. One made by the end of the sale's own business day is taken off with its order; a later one off the
 *    day it was made, in its channel and brands, whatever the period of the sale (a row of refunds alone has `orders`
 *    and `gross` 0). An order's refunds together are at most its total.
 *    Money given back and taken again (the wrong tender; a pickup whose bill was reopened, OrderBill::$reopened_at) is
 *    no refund: the order stands once as a sale, so what was paid over its total comes off its refunds, the first ones.
 *  - An order a RIZQIM courier brought (docs/BILLING.md "RIZQIM kuryeri"): the fee is RIZQIM's and never was the store's, so it
 *    is not in gross; refunded, what RIZQIM bore of the money given back is not in refunds.
 *  - Brand split: an order with lines of several brands is split by each brand's share of its non-void line totals
 *    (the last brand takes the rounding remainder, so the brand rows add up to the order exactly); lines without a
 *    brand (the house brand) are `brand_id` null. `orders` counts an order once in every brand it has lines of; the
 *    channel and total rows count each order once.
 */
final class ChannelRevenueReport
{
    public const MAX_RANGE_DAYS = 366;

    /**
     * @return array<string, mixed>
     */
    public function build(Store $store, ?int $branchId, string $from, string $to): array
    {
        $timezone = StoreTimezone::of($store);
        $first = CarbonImmutable::createFromFormat('!Y-m-d', $from, $timezone);
        $last = CarbonImmutable::createFromFormat('!Y-m-d', $to, $timezone);
        $start = $first->startOfDay()->utc()->format('Y-m-d H:i:s');
        $end = $last->addDay()->startOfDay()->utc()->format('Y-m-d H:i:s');

        $sold = fn () => DB::table('orders')
            ->where('orders.store_id', $store->id)
            ->when($branchId !== null, fn ($query) => $query->where('orders.branch_id', $branchId))
            ->whereNull('orders.deleted_at')
            ->whereIn('orders.status', [OrderStatus::DELIVERED->value, OrderStatus::REFUNDED->value]);
        $columns = ['orders.id', 'orders.channel', 'orders.status', 'orders.total_price', 'orders.discount', 'orders.delivery_price', 'orders.commission_amount', 'orders.commission_rate', 'orders.business_date', 'orders.created_at', 'orders.delivery_by'];
        $orders = $sold()
            ->where('orders.created_at', '>=', $start)
            ->where('orders.created_at', '<', $end)
            ->orderBy('orders.id')
            ->get($columns);
        $placed = $orders->pluck('id')->flip();
        // The orders of other days whose money went back in the period
        $orders = $orders->concat($sold()
            ->where(fn ($query) => $query->where('orders.created_at', '<', $start)->orWhere('orders.created_at', '>=', $end))
            ->whereIn('orders.id', fn ($query) => $query->select('pos_refunds.order_id')->from('pos_refunds')
                ->leftJoin('pos_shifts', 'pos_shifts.id', '=', 'pos_refunds.shift_id')
                ->where('pos_refunds.store_id', $store->id)
                ->where(fn ($query) => $query->whereBetween('pos_shifts.business_date', [$first->toDateString(), $last->toDateString()])
                    ->orWhere(fn ($query) => $query->whereNull('pos_refunds.shift_id')->where('pos_refunds.created_at', '>=', $start)->where('pos_refunds.created_at', '<', $end))))
            ->orderBy('orders.id')
            ->get($columns));

        $ids = $orders->pluck('id')->map(fn ($id) => (int) $id)->all();
        $lines = [];
        $refunds = [];
        $paid = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table('order_items')->whereIn('order_id', $chunk)->whereNull('deleted_at')->whereNull('voided_at')
                ->selectRaw('order_id, brand_id, SUM(total_price) AS total')->groupBy('order_id', 'brand_id')->orderBy('order_id')->orderByRaw('COALESCE(brand_id, 0)')->get() as $row) {
                $lines[(int) $row->order_id][] = ['brand_id' => $row->brand_id !== null ? (int) $row->brand_id : null, 'total' => Money::of((string) $row->total)];
            }
            foreach (DB::table('pos_refunds as r')
                ->leftJoin('pos_shifts as s', 's.id', '=', 'r.shift_id')
                ->leftJoin('payments as p', 'p.id', '=', 'r.payment_id')
                ->leftJoin('pos_shifts as sold', 'sold.id', '=', 'p.shift_id')
                ->whereIn('r.order_id', $chunk)->orderBy('r.id')
                ->get(['r.order_id', 'r.amount', 'r.created_at', 's.business_date', 'sold.business_date as sold_on']) as $row) {
                $refunds[(int) $row->order_id][] = $row;
            }
            foreach (DB::table('payments')->whereIn('order_id', $chunk)->whereNotNull('bill_id')->whereIn('status', [PaymentStatus::PAID->value, PaymentStatus::REFUNDED->value])
                ->whereIn('order_id', fn ($query) => $query->select('pos_refunds.order_id')->from('pos_refunds')->where('pos_refunds.store_id', $store->id))
                ->selectRaw('order_id, sum(amount) as amount')->groupBy('order_id')->get() as $row) {
                $paid[(int) $row->order_id] = Money::of((string) $row->amount);
            }
        }

        $rizqims = self::broughtByRizqim($orders);

        $percents = ChannelCommission::where('store_id', $store->id)->get()->mapWithKeys(fn (ChannelCommission $row) => [$row->channel->value => (string) $row->percent])->all();

        $cells = [];   // "channel|brand" => sums
        $channels = []; // channel => sums (orders once)
        $totals = self::zero();
        foreach ($orders as $order) {
            $channel = (string) $order->channel;
            $total = Money::of((string) $order->total_price);
            $discount = Money::of((string) $order->discount);
            $rizqim = $rizqims[(int) $order->id] ?? null;
            $here = $placed->has($order->id);
            $back = $refunds[(int) $order->id] ?? [];
            $refund = $here && $back === [] && (string) $order->status === OrderStatus::REFUNDED->value ? Money::max(Money::zero(), $total->minus($rizqim['borne'] ?? '0')) : Money::zero();
            $left = $total;
            $again = Money::max(Money::zero(), ($paid[(int) $order->id] ?? Money::zero())->minus($total));
            foreach ($back as $row) {
                $amount = Money::of((string) $row->amount);
                $kept = Money::min($again, $amount);
                $again = $again->minus($kept);
                $amount = Money::min($left, $amount->minus($kept));
                $left = $left->minus($amount);
                $day = self::day($row->business_date, (string) $row->created_at, $timezone);
                $late = $day > self::day($row->sold_on ?? $order->business_date, (string) $order->created_at, $timezone);
                if ($late ? $day >= $first->toDateString() && $day <= $last->toDateString() : $here) {
                    $refund = $refund->plus($amount);
                }
            }
            if (!$here && $refund->isZero()) {
                continue;
            }
            $percent = $percents[$channel] ?? null;
            $ours = in_array($channel, OrderChannel::customerValues(), true);
            $charged = Money::of((string) ($order->commission_amount ?? '0'));
            $commission = match (true) {
                $percent === null, $ours && ($order->commission_rate !== null || !$charged->isZero()) => $charged,
                $ours => CommissionPolicy::amountOf($total, $order->delivery_price, $percent),
                default => $total->percent($percent),
            };
            $figures = ['gross' => $total->minus($rizqim['fee'] ?? '0')->plus($discount), 'discounts' => $discount, 'refunds' => $refund, 'commission' => $commission];
            if (!$here) {
                $figures = ['gross' => Money::zero(), 'discounts' => Money::zero(), 'refunds' => $refund, 'commission' => Money::zero()];
            }
            $counted = ['orders' => $here ? 1 : 0];

            foreach (self::split($figures, $lines[(int) $order->id] ?? []) as $brandId => $part) {
                $key = $channel . '|' . ($brandId === 0 ? '' : $brandId);
                $cells[$key] ??= ['channel' => $channel, 'brand_id' => $brandId === 0 ? null : $brandId] + self::zero();
                self::add($cells[$key], $part + $counted);
            }
            $channels[$channel] ??= ['channel' => $channel] + self::zero();
            self::add($channels[$channel], $figures + $counted);
            self::add($totals, $figures + $counted);
        }

        $brands = Brand::where('store_id', $store->id)->get()->keyBy('id');
        $brandOf = fn (?int $id) => $id !== null && $brands->has($id)
            ? ['brand_id' => $id, 'brand_name' => (string) $brands[$id]->name, 'brand_code' => (string) $brands[$id]->short_code, 'brand_color' => (string) $brands[$id]->color]
            : ['brand_id' => $id, 'brand_name' => $id === null ? null : "#{$id}", 'brand_code' => null, 'brand_color' => null];
        $channelOf = fn (string $channel) => [
            'channel' => $channel,
            'channel_label' => OrderChannel::tryFrom($channel)?->label() ?? $channel,
            'commission_percent' => $percents[$channel] ?? null,
            'commission_source' => isset($percents[$channel]) ? 'owner' : 'billing',
        ];

        $rows = array_values($cells);
        usort($rows, fn (array $a, array $b) => [$a['channel'], $a['brand_id'] ?? 0] <=> [$b['channel'], $b['brand_id'] ?? 0]);
        $byBrand = [];
        foreach ($rows as $row) {
            $key = $row['brand_id'] ?? 0;
            $byBrand[$key] ??= ['brand_id' => $row['brand_id']] + self::zero();
            self::add($byBrand[$key], $row);
        }
        ksort($byBrand);
        ksort($channels);

        return [
            'period' => ['from' => $first->toDateString(), 'to' => $last->toDateString(), 'timezone' => $timezone],
            'branch_id' => $branchId,
            'currency' => 'UZS',
            'rows' => array_map(fn (array $row) => $channelOf($row['channel']) + $brandOf($row['brand_id']) + self::money($row), $rows),
            'by_channel' => array_map(fn (array $row) => $channelOf($row['channel']) + self::money($row), array_values($channels)),
            'by_brand' => array_map(fn (array $row) => $brandOf($row['brand_id']) + self::money($row), array_values($byBrand)),
            'totals' => self::money($totals),
        ];
    }

    /**
     * Of these orders, those a RIZQIM courier brought: the fee, which is RIZQIM's, and what RIZQIM bore of their refunds. Asks the
     * database only of orders placed as RIZQIM's.
     *
     * @param  \Illuminate\Support\Collection<int, \stdClass>  $orders
     * @return array<int, array{fee: Money, borne: Money}> by order id
     */
    private static function broughtByRizqim(\Illuminate\Support\Collection $orders): array
    {
        $fees = $orders->where('delivery_by', FleetDelivery::RIZQIM)->mapWithKeys(fn ($order) => [
            (int) $order->id => Money::max(Money::zero(), Money::min((string) $order->delivery_price, (string) $order->total_price)),
        ])->all();
        $brought = [];
        foreach (array_chunk(array_keys($fees), 1000) as $chunk) {
            foreach (DB::table('deliveries')->whereIn('order_id', $chunk)->where('courier_kind', CourierKind::FLEET->value)->where('state', DeliveryState::DELIVERED->value)->pluck('order_id') as $id) {
                $brought[(int) $id] = ['fee' => $fees[(int) $id], 'borne' => Money::zero()];
            }
            foreach (DB::table('order_ledger_reversals')->whereIn('order_id', $chunk)->whereNotNull('components->platform')->groupBy('order_id')
                ->selectRaw("order_id, SUM((components->>'platform')::numeric) AS borne")->get() as $row) {
                if (isset($brought[(int) $row->order_id])) {
                    $brought[(int) $row->order_id]['borne'] = Money::of((string) $row->borne);
                }
            }
        }

        return $brought;
    }

    /**
     * A business day, else the calendar day (store time zone) of a UTC time.
     */
    private static function day(?string $businessDate, string $at, string $timezone): string
    {
        return $businessDate !== null ? substr($businessDate, 0, 10) : CarbonImmutable::parse($at, 'UTC')->setTimezone($timezone)->toDateString();
    }

    /**
     * The order's figures split over its brands by their line totals; brand 0 is the house brand.
     *
     * @param  array{gross: Money, discounts: Money, refunds: Money, commission: Money}  $figures
     * @param  list<array{brand_id: int|null, total: Money}>  $lines
     * @return array<int, array{gross: Money, discounts: Money, refunds: Money, commission: Money}>
     */
    private static function split(array $figures, array $lines): array
    {
        $lines = array_values(array_filter($lines, fn (array $line) => !$line['total']->isZero()));
        $sum = Money::sum(...array_map(fn (array $line) => $line['total'], $lines));
        if (count($lines) <= 1 || !$sum->isPositive()) {
            return [($lines[0]['brand_id'] ?? null) ?? 0 => $figures];
        }

        $parts = [];
        $left = $figures;
        foreach ($lines as $i => $line) {
            $brand = $line['brand_id'] ?? 0;
            if ($i === count($lines) - 1) {
                $parts[$brand] = $left;
                break;
            }
            $share = [];
            foreach ($figures as $name => $amount) {
                $share[$name] = Money::of(\Brick\Math\BigDecimal::of($amount->toString())->multipliedBy($line['total']->toString())->dividedBy($sum->toString(), 2, \Brick\Math\RoundingMode::HalfUp));
                $left[$name] = $left[$name]->minus($share[$name]);
            }
            $parts[$brand] = $share;
        }

        return $parts;
    }

    /**
     * @return array{orders: int, gross: Money, discounts: Money, refunds: Money, commission: Money}
     */
    private static function zero(): array
    {
        return ['orders' => 0, 'gross' => Money::zero(), 'discounts' => Money::zero(), 'refunds' => Money::zero(), 'commission' => Money::zero()];
    }

    /**
     * @param  array<string, mixed>  $into
     * @param  array<string, mixed>  $figures  Money parts and `orders`
     */
    private static function add(array &$into, array $figures): void
    {
        $into['orders'] += (int) $figures['orders'];
        foreach (['gross', 'discounts', 'refunds', 'commission'] as $name) {
            $into[$name] = $into[$name]->plus($figures[$name]);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{orders: int, gross: string, discounts: string, refunds: string, commission: string, net: string}
     */
    private static function money(array $row): array
    {
        return [
            'orders' => (int) $row['orders'],
            'gross' => $row['gross']->toString(),
            'discounts' => $row['discounts']->toString(),
            'refunds' => $row['refunds']->toString(),
            'commission' => $row['commission']->toString(),
            'net' => $row['gross']->minus($row['discounts'])->minus($row['refunds'])->minus($row['commission'])->toString(),
        ];
    }
}
