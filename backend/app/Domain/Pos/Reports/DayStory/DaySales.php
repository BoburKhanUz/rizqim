<?php

namespace App\Domain\Pos\Reports\DayStory;

use App\Domain\Pos\Billing\SoldOnce;
use App\Domain\Pos\Costing\Reports\ProfitReport;
use App\Domain\Pos\Reports\DayReport;
use App\Domain\Pos\Setup\PosSettings;
use App\Domain\Pos\Shifts\ShiftStatus;
use App\Enums\OrderChannel;
use App\Models\Branch;
use App\Models\Store;
use App\Support\StoreTimezone;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What one business day sold, per branch, channel and dish variant: the very lines ProfitReport adds up (billedLines,
 * onlineLines), only grouped finer and not rounded. Reads only; one query per till part and one per online scope.
 */
final class DaySales
{
    /** @var list<array{branch_id: int, channel: StoryChannel, key: string, variant_id: int|null, name: string, variant_name: string, unit: string, quantity: BigDecimal, revenue: BigDecimal, discount: BigDecimal, costed_quantity: BigDecimal, costed_revenue: BigDecimal, costed_discount: BigDecimal, cost: BigDecimal, first_at: int, last_at: int}> */
    public array $rows = [];

    /** @var array<string, int> by StoryChannel value: how many orders */
    public array $orders = [];

    /** How many bills and online orders had a discount */
    public int $discounted = 0;

    public bool $openShift = false;

    public bool $closedShift = false;

    /** @var array<int, int> branch id by shift id */
    private array $shifts = [];

    /**
     * @param  list<Branch>  $branches
     */
    private function __construct(
        private readonly DayReport $days,
        private readonly Store $store,
        private readonly array $branches,
        private readonly bool $wholeStore,
        public readonly string $date,
    ) {}

    /**
     * The shifts of the day, and nothing of its sales yet (sales()): a day with an open shift is not looked at further.
     *
     * @param  list<Branch>  $branches  the store's own
     */
    public static function of(DayReport $days, Store $store, array $branches, bool $wholeStore, string $date): self
    {
        $day = new self($days, $store, $branches, $wholeStore, $date);
        $shifts = DB::table('pos_shifts')->where('store_id', $store->id)
            ->whereIn('branch_id', array_map(fn (Branch $branch) => (int) $branch->id, $branches))
            ->where('business_date', $date)->get(['id', 'branch_id', 'status']);
        foreach ($shifts as $shift) {
            $day->shifts[(int) $shift->id] = (int) $shift->branch_id;
            $open = (string) $shift->status === ShiftStatus::OPEN->value;
            $day->openShift = $day->openShift || $open;
            $day->closedShift = $day->closedShift || !$open;
        }

        return $day;
    }

    public function sales(): self
    {
        $at = fn (string $column) => "extract(epoch from min({$column}))::bigint as first_at, extract(epoch from max({$column}))::bigint as last_at";
        $dish = 'oi.product_variant_id, oi.product_name, oi.variant_name, oi.unit';
        if ($this->shifts !== []) {
            $rows = $this->billed()->join('orders as o', 'o.id', '=', 'b.order_id')
                ->groupByRaw("b.shift_id, o.channel, {$dish}")
                ->selectRaw("b.shift_id, o.channel, {$dish}, " . self::sums(SoldOnce::QUANTITY, SoldOnce::AMOUNT, SoldOnce::DISCOUNT) . ', ' . $at('oi.created_at'))
                ->get();
            foreach ($rows as $row) {
                $this->add($row, $this->shifts[(int) $row->shift_id]);
            }
            $counts = $this->billed()->join('orders as o', 'o.id', '=', 'b.order_id')->groupBy('o.channel')
                ->selectRaw('o.channel, count(distinct b.order_id) as orders, count(distinct b.id) filter (where ' . SoldOnce::DISCOUNT . ' > 0) as discounted')->get();
            $this->count($counts->all());
        }
        foreach ($this->online() as $branchId => $lines) {
            $rows = $lines()->groupByRaw("orders.channel, {$dish}")
                ->selectRaw("orders.channel, {$dish}, " . self::sums('oi.quantity', 'oi.total_price', ProfitReport::ONLINE_DISCOUNT) . ', ' . $at('orders.created_at'))
                ->get();
            foreach ($rows as $row) {
                $this->add($row, $branchId);
            }
            if ($rows->isNotEmpty()) {
                $this->count($lines()->groupBy('orders.channel')
                    ->selectRaw('orders.channel, count(distinct orders.id) as orders, count(distinct orders.id) filter (where orders.discount > 0) as discounted')->get()->all());
            }
        }

        return $this;
    }

    public function sold(): bool
    {
        foreach ($this->rows as $row) {
            if ($row['quantity']->isPositive()) {
                return true;
            }
        }

        return false;
    }

    /**
     * What the day's costed lines took from the store room, and what that cost then: the stock ledger's `sale` rows, by the
     * part of the line that was sold.
     *
     * @return array<string, array<int, array{used: BigDecimal, spent: BigDecimal}>> by cell key (key()), then ingredient id
     */
    public function ingredients(): array
    {
        $ledger = fn (Builder $lines, string $channel, string $quantity) => $lines
            ->join('stock_movements as m', fn ($join) => $join->on('m.source_id', '=', 'oi.id')->where('m.source_type', '=', 'order_item')->where('m.kind', '=', 'sale')->where('m.store_id', '=', $this->store->id))
            ->where('c.status', 'costed')
            ->groupByRaw("{$channel}, oi.product_variant_id, oi.product_name, oi.variant_name, oi.unit, m.ingredient_id")
            // A `sale` row takes away (below zero); one above zero is its reversal
            ->selectRaw("{$channel} as channel, oi.product_variant_id, oi.product_name, oi.variant_name, oi.unit, m.ingredient_id, "
                . "sum(-m.quantity * {$quantity} / nullif(c.quantity, 0)) as used, sum(-m.quantity * m.unit_cost * {$quantity} / nullif(c.quantity, 0)) as spent")
            ->get()->all();

        $rows = $this->shifts === [] ? [] : $ledger($this->billed()->join('orders as o', 'o.id', '=', 'b.order_id'), 'o.channel', SoldOnce::QUANTITY);
        foreach ($this->online() as $lines) {
            array_push($rows, ...$ledger($lines(), 'orders.channel', 'oi.quantity'));
        }

        $used = [];
        foreach ($rows as $row) {
            $key = self::key(StoryChannel::of(OrderChannel::from((string) $row->channel)), self::variantKey($row));
            $sums = $used[$key][(int) $row->ingredient_id] ?? ['used' => BigDecimal::zero(), 'spent' => BigDecimal::zero()];
            $used[$key][(int) $row->ingredient_id] = ['used' => $sums['used']->plus((string) ($row->used ?? 0)), 'spent' => $sums['spent']->plus((string) ($row->spent ?? 0))];
        }

        return $used;
    }

    public static function key(StoryChannel $channel, string $variant): string
    {
        return $channel->value . '|' . $variant;
    }

    /** The variant as sold; a line whose variant is gone goes by its name. Sold by weight and by piece are two. */
    public static function variantKey(object $row): string
    {
        return ($row->product_variant_id !== null ? 'v' . (int) $row->product_variant_id : 'n' . $row->product_name . '|' . $row->variant_name) . '|' . $row->unit;
    }

    /**
     * When the branch's day began and ended (the next one's start), as unix times.
     *
     * @return array{0: int, 1: int}
     */
    public function bounds(int $branchId): array
    {
        $start = null;
        foreach ($this->branches as $branch) {
            if ((int) $branch->id === $branchId) {
                $start = $branch->getAttribute('business_day_starts_at');
            }
        }

        return array_map(fn (CarbonImmutable $at) => $at->getTimestamp(), DayReport::dayBounds($this->date, StoreTimezone::of($this->store), PosSettings::timeOf($start)));
    }

    private function billed(): Builder
    {
        return ProfitReport::billedLines((int) $this->store->id, array_keys($this->shifts));
    }

    /**
     * @return array<int, \Closure(): Builder> by branch id (0: without a branch)
     */
    private function online(): array
    {
        $lines = [];
        foreach ($this->days->onlineScopes($this->store, $this->branches, $this->date, $this->date, $this->wholeStore) as $branchId => $scope) {
            $lines[$branchId] = fn (): Builder => ProfitReport::onlineLines((int) $this->store->id, $scope(DB::table('orders')));
        }

        return $lines;
    }

    private function add(object $row, int $branchId): void
    {
        $number = fn (string $key) => BigDecimal::of((string) ($row->{$key} ?? 0));
        $this->rows[] = [
            'branch_id' => $branchId,
            'channel' => StoryChannel::of(OrderChannel::from((string) $row->channel)),
            'key' => self::variantKey($row),
            'variant_id' => $row->product_variant_id !== null ? (int) $row->product_variant_id : null,
            'name' => (string) $row->product_name,
            'variant_name' => (string) $row->variant_name,
            'unit' => (string) $row->unit,
            'quantity' => $number('quantity'),
            'revenue' => $number('revenue'),
            'discount' => $number('discount'),
            'costed_quantity' => $number('costed_quantity'),
            'costed_revenue' => $number('costed_revenue'),
            'costed_discount' => $number('costed_discount'),
            'cost' => $number('cost'),
            'first_at' => (int) $row->first_at,
            'last_at' => (int) $row->last_at,
        ];
    }

    /**
     * @param  array<int, object>  $counts
     */
    private function count(array $counts): void
    {
        foreach ($counts as $row) {
            $channel = StoryChannel::of(OrderChannel::from((string) $row->channel))->value;
            $this->orders[$channel] = ($this->orders[$channel] ?? 0) + (int) $row->orders;
            $this->discounted += (int) $row->discounted;
        }
    }

    /** As ProfitReport's sums, not rounded. */
    private static function sums(string $quantity, string $amount, string $discount): string
    {
        $costed = fn (string $what) => "coalesce(sum(case when c.status = 'costed' then {$what} end), 0)";

        return "coalesce(sum({$quantity}), 0) as quantity, coalesce(sum({$amount}), 0) as revenue, coalesce(sum({$discount}), 0) as discount, "
            . "{$costed($quantity)} as costed_quantity, {$costed($amount)} as costed_revenue, {$costed($discount)} as costed_discount, "
            . "{$costed("c.cost_total * {$quantity} / nullif(c.quantity, 0)")} as cost";
    }
}
