<?php

namespace Tests\Feature\DayStory;

use App\Domain\Pos\Costing\IngredientPrices;
use App\Domain\Pos\Costing\Reports\ProfitGroupBy;
use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderBill;
use App\Models\OrderBillItem;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PosRefund;
use App\Models\PosShift;
use App\Models\StopListPeriod;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\Feature\Stock\Sweep\StockSweepFixtures;
use Tests\Support\PartnerContract;

/**
 * Two Wednesdays of a restaurant whose Cheeseburger costs 17 000 so'm: 23 December and, a week later, 30 December
 * (yesterday: the clock stands at noon of the 31st). Local time is UTC+5.
 */
trait DayStoryFixtures
{
    use StockSweepFixtures;

    protected const BASE = '2026-12-23';

    protected const DAY = '2026-12-30';

    protected function setUpStory(): void
    {
        $this->setUpCostedMenu();
        $this->at('2026-12-31 07:00:00');
    }

    /** @return array<string, mixed> */
    protected function story(string $query = '', $user = null): array
    {
        Cache::flush();

        $story = $this->ask($user ?? $this->owner, '/owner/reports/day-story' . $query)->assertOk()->json('data');
        PartnerContract::assertReasons($story['reasons']);

        return $story;
    }

    /** One burger bill per entry, "HH:MM" local time: how many */
    protected function burgers(string $date, array $times, ?int $branchId = null): void
    {
        $shift = $this->shiftOn($date, $branchId);
        foreach ($times as $time => $quantity) {
            $this->bill($shift, [['Cheeseburger', (string) $quantity, (string) ($quantity * 50000), $this->variant->id]], $this->utc($date, (string) $time));
        }
    }

    /**
     * As sold(), any number of them a day.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3?: int|null, 4?: array<string, mixed>}>  $lines
     */
    protected function bill(PosShift $shift, array $lines, string $soldAt): OrderBill
    {
        return $this->sold($shift, $lines, $soldAt, ['queue_number' => (int) Order::query()->max('id') + 1000])[0];
    }

    /** The costs of both days, each recorded the morning after (the sweeper looks a few days back only) */
    protected function sweepBoth(): void
    {
        foreach (['2026-12-24 07:00:00', '2026-12-31 07:00:00'] as $morning) {
            $this->at($morning);
            $this->sweep();
        }
    }

    protected function utc(string $date, string $time): string
    {
        return Carbon::parse("{$date} {$time}", 'Asia/Tashkent')->utc()->toDateTimeString();
    }

    /** A delivered online order of one dish */
    protected function onlineOrder(string $date, string $time, string $name, int $quantity, string $price, ?int $variantId = null, string $discount = '0'): Order
    {
        $amount = Money::of($price)->times($quantity);
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['channel' => 'telegram', 'subtotal' => $amount->toString(), 'discount' => $discount, 'total_price' => $amount->minus($discount)->toString()]);
        Order::whereKey($order->id)->update(['created_at' => $this->utc($date, $time)]);
        $line = OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $variantId, 'product_name' => $name, 'quantity' => $quantity, 'unit' => 'piece', 'unit_price' => $price, 'total_price' => $amount->toString()]);
        OrderItem::whereKey($line->id)->update(['created_at' => $this->utc($date, $time)]);

        return $order;
    }

    protected function discount(OrderBill $bill, string $amount): void
    {
        OrderBill::whereKey($bill->id)->update(['discount' => $amount]);
        OrderBillItem::where('bill_id', $bill->id)->orderBy('id')->firstOrFail()->update(['discount_amount' => $amount]);
    }

    /** Money given back on the day for the first of its bills */
    protected function refund(string $date, string $amount): void
    {
        $shift = PosShift::where('business_date', $date)->firstOrFail();
        $payment = Payment::where('shift_id', $shift->id)->firstOrFail();
        PosRefund::create(['uuid' => (string) Str::uuid(), 'store_id' => $this->store->id, 'branch_id' => $shift->branch_id, 'shift_id' => $shift->id, 'order_id' => $payment->order_id, 'payment_id' => $payment->id,
            'amount' => $amount, 'method' => 'cash', 'reason' => 'Mijoz qaytardi', 'user_id' => $this->owner->id]);
    }

    protected function offSale(string $type, int $id, string $from, ?string $to = null, ?array $products = null, ?int $branchId = null): void
    {
        StopListPeriod::create([
            'store_id' => $this->store->id, 'branch_id' => $branchId ?? $this->branch->id, 'entry_id' => (int) StopListPeriod::query()->max('id') + 1000,
            'subject_type' => $type, 'subject_id' => $id, 'product_ids' => $products,
            'started_at' => $this->utc(self::DAY, $from), 'ended_at' => $to !== null ? $this->utc(self::DAY, $to) : null,
        ]);
    }

    protected function price(\App\Models\Ingredient $ingredient, string $price): void
    {
        app(IngredientPrices::class)->set($ingredient, $price);
    }

    /** The reasons and the rest are the whole difference; the figures are the profit report's own (or the compared dishes'). */
    protected function assertExact(array $story): void
    {
        $this->assertSame($story['difference'], Money::sum($story['other'], ...array_column($story['reasons'], 'amount'))->toString());
        $this->assertSame($story['difference'], Money::of($story['compared_value'] ?? $story['value'])->minus($story['base_value'])->toString());
        foreach (['date' => 'value'] + ($story['compared_value'] === null ? ['base_date' => 'base_value'] : []) as $date => $value) {
            $totals = app(ProfitReport::class)->build($this->store, null, $story[$date], $story[$date], ProfitGroupBy::DISH)['totals'];
            $this->assertSame($story['mode'] === 'profit' ? $totals['profit_after_discount'] : Money::of($totals['revenue'])->minus($totals['discount'])->toString(), $story[$value]);
        }
    }

    /** @return array<string, mixed> the facts a reason has */
    protected function facts(array $reason): array
    {
        return array_filter($reason, fn ($value) => $value !== null);
    }
}
