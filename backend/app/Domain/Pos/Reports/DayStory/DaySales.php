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
 * onlineLines), only grouped finer and not rounded. Reads only; a query or two for the till and for every online scope.
 */
final class DaySales
{
    /** What a dish brought, its additions included; of it `additions` (their revenue) and `additions_cost`; `plain_cost`: the cost of the lines whose additions cost nothing */
    private const SUMS = ['quantity', 'revenue', 'discount', 'additions', 'costed_quantity', 'costed_revenue', 'costed_discount', 'costed_additions', 'cost', 'additions_cost', 'plain_cost'];

    /** The part of a line's money that is its additions': they are counted per piece, and once for a dish sold by weight */
    private const ADDITIONS = "coalesce(oi.modifiers_total * (case when oi.unit = 'piece' then oi.quantity else 1 end) / nullif(oi.total_price, 0), 0)";

    /** @var list<array{branch_id: int, channel: StoryChannel, key: string, variant_id: int|null, name: string, variant_name: string, unit: string, sums: array<value-of<self::SUMS>, BigDecimal>, first_at: int, last_at: int, costed_from: int|null, costed_to: int|null}> `costed_from`, `costed_to`: the first and the last moment a line of it was costed at */
    public array $rows = [];

    /** @var array<int, array<string, int>> how many orders: by branch id (0: online, without a branch), then StoryChannel value */
    public array $orders = [];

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
        $costed = "case when c.status = 'costed' then c.sold_at end";
        $at = fn (string $column) => "extract(epoch from min({$column}))::bigint as first_at, extract(epoch from max({$column}))::bigint as last_at, "
            . "extract(epoch from min({$costed}))::bigint as costed_from, extract(epoch from max({$costed}))::bigint as costed_to";
        $dish = 'oi.product_variant_id, oi.product_name, oi.variant_name, oi.unit';
        if ($this->shifts !== []) {
            $rows = $this->billed()->join('orders as o', 'o.id', '=', 'b.order_id')
                ->groupByRaw("b.shift_id, o.channel, {$dish}")
                ->selectRaw("b.shift_id, o.channel, {$dish}, " . self::sums(SoldOnce::QUANTITY, SoldOnce::AMOUNT, SoldOnce::DISCOUNT) . ', ' . $at('oi.created_at'))
                ->get();
            foreach ($rows as $row) {
                $this->add($row, $this->shifts[(int) $row->shift_id]);
            }
            $counts = $this->billed()->join('orders as o', 'o.id', '=', 'b.order_id')->join('pos_shifts as s', 's.id', '=', 'b.shift_id')->groupBy('s.branch_id', 'o.channel')
                ->selectRaw('s.branch_id, o.channel, count(distinct b.order_id) as orders')->get();
            foreach ($counts as $row) {
                $this->count($row, (int) $row->branch_id);
            }
        }
        foreach ($this->online() as $branchId => $lines) {
            $rows = $lines()->groupByRaw("orders.channel, {$dish}")
                ->selectRaw("orders.channel, {$dish}, " . self::sums('oi.quantity', 'oi.total_price', ProfitReport::ONLINE_DISCOUNT) . ', ' . $at('orders.created_at'))
                ->get();
            foreach ($rows as $row) {
                $this->add($row, $branchId);
            }
            if ($rows->isNotEmpty()) {
                foreach ($lines()->groupBy('orders.channel')->selectRaw('orders.channel, count(distinct orders.id) as orders')->get() as $row) {
                    $this->count($row, $branchId);
                }
            }
        }

        return $this;
    }

    public function sold(): bool
    {
        return $this->branchesSold() !== [];
    }

    /**
     * @return array<int, true> by branch id (0: online, without a branch): sold something
     */
    public function branchesSold(): array
    {
        $sold = [];
        foreach ($this->rows as $row) {
            if ($row['sums']['quantity']->isPositive()) {
                $sold[$row['branch_id']] = true;
            }
        }

        return $sold;
    }

    /** What the dishes brought, before the discounts. */
    public function takings(): BigDecimal
    {
        return array_reduce($this->rows, fn (BigDecimal $sum, array $row) => $sum->plus($row['sums']['revenue']), BigDecimal::zero());
    }

    /**
     * When these variants were sold, second by second.
     *
     * @param  list<int>  $variantIds
     * @return array<string, array<int, BigDecimal>> the quantity by cell key (key()), then unix time
     */
    public function times(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }
        $select = fn (string $place, string $channel, string $quantity, string $at) => "{$place}, {$channel} as channel, oi.product_variant_id, oi.product_name, oi.variant_name, oi.unit, extract(epoch from {$at})::bigint as at, sum({$quantity}) as quantity";
        $by = 'oi.product_variant_id, oi.product_name, oi.variant_name, oi.unit';
        $times = [];
        $add = function (object $row, int $branchId) use (&$times) {
            $key = self::key($branchId, StoryChannel::of(OrderChannel::from((string) $row->channel)), self::variantKey($row));
            $times[$key][(int) $row->at] = ($times[$key][(int) $row->at] ?? BigDecimal::zero())->plus((string) $row->quantity);
        };
        if ($this->shifts !== []) {
            $rows = $this->billed()->join('orders as o', 'o.id', '=', 'b.order_id')->whereIn('oi.product_variant_id', $variantIds)
                ->groupByRaw("b.shift_id, o.channel, {$by}, oi.created_at")->selectRaw($select('b.shift_id', 'o.channel', SoldOnce::QUANTITY, 'oi.created_at'))->get();
            foreach ($rows as $row) {
                $add($row, $this->shifts[(int) $row->shift_id]);
            }
        }
        foreach ($this->online() as $branchId => $lines) {
            $rows = $lines()->whereIn('oi.product_variant_id', $variantIds)
                ->groupByRaw("orders.channel, {$by}, orders.created_at")->selectRaw($select('0 as shift_id', 'orders.channel', 'oi.quantity', 'orders.created_at'))->get();
            foreach ($rows as $row) {
                $add($row, $branchId);
            }
        }

        return $times;
    }

    /**
     * What the day's costed lines took from the store room, and what that cost then: the stock ledger's `sale` rows, by the
     * part of the line that was sold. Only the lines whose additions cost nothing: the ledger does not tell an addition's
     * ingredients from the dish's.
     *
     * @return array<string, array<int, array{used: BigDecimal, spent: BigDecimal}>> by cell key (key()), then ingredient id
     */
    public function ingredients(): array
    {
        $ledger = fn (Builder $lines, string $place, string $by, string $channel, string $quantity) => $lines
            ->join('stock_movements as m', fn ($join) => $join->on('m.source_id', '=', 'oi.id')->where('m.source_type', '=', 'order_item')->where('m.kind', '=', 'sale')->where('m.store_id', '=', $this->store->id))
            ->where('c.status', 'costed')->whereRaw('coalesce(c.modifiers_cost, 0) = 0')
            ->groupByRaw("{$by}{$channel}, oi.product_variant_id, oi.product_name, oi.variant_name, oi.unit, m.ingredient_id")
            // A `sale` row takes away (below zero); one above zero is its reversal
            ->selectRaw("{$place}, {$channel} as channel, oi.product_variant_id, oi.product_name, oi.variant_name, oi.unit, m.ingredient_id, "
                . "sum(-m.quantity * {$quantity} / nullif(c.quantity, 0)) as used, sum(-m.quantity * m.unit_cost * {$quantity} / nullif(c.quantity, 0)) as spent")
            ->get()->all();

        $used = [];
        $add = function (object $row, int $branchId) use (&$used) {
            $key = self::key($branchId, StoryChannel::of(OrderChannel::from((string) $row->channel)), self::variantKey($row));
            $sums = $used[$key][(int) $row->ingredient_id] ?? ['used' => BigDecimal::zero(), 'spent' => BigDecimal::zero()];
            $used[$key][(int) $row->ingredient_id] = ['used' => $sums['used']->plus((string) ($row->used ?? 0)), 'spent' => $sums['spent']->plus((string) ($row->spent ?? 0))];
        };
        foreach ($this->shifts === [] ? [] : $ledger($this->billed()->join('orders as o', 'o.id', '=', 'b.order_id'), 'b.shift_id', 'b.shift_id, ', 'o.channel', SoldOnce::QUANTITY) as $row) {
            $add($row, $this->shifts[(int) $row->shift_id]);
        }
        foreach ($this->online() as $branchId => $lines) {
            foreach ($ledger($lines(), '0 as shift_id', '', 'orders.channel', 'oi.quantity') as $row) {
                $add($row, $branchId);
            }
        }

        return $used;
    }

    /**
     * What the costed lines were made of, by the cards they were costed with: the variants inside a combo or a daily set (none:
     * the line is its own variant) and the additions.
     *
     * @return array<string, array{parts: array<int, BigDecimal>, additions: list<int>}> by branch id | variantKey(); `parts`: how many, by variant id
     */
    public function made(): array
    {
        $dish = 'oi.product_variant_id, oi.product_name, oi.variant_name, oi.unit';
        $list = fn (string $column) => "jsonb_array_elements(case when jsonb_typeof(i.{$column}) = 'array' then i.{$column} else '[]'::jsonb end)";
        // i: the line itself and, of a combo, its kitchen lines
        $columns = 'id, product_variant_id, quantity, modifiers, set_parts, combo_parent_id';
        $items = "(select {$columns} from order_items where id = oi.id union all select {$columns} from order_items where combo_parent_id = oi.id and deleted_at is null and voided_at is null) as i";
        $made = "(select 'part' as what, (part->>'variant_id')::bigint as made_id, coalesce((part->>'quantity')::numeric, 1) * i.quantity as taken from {$list('set_parts')} as part where part->>'variant_id' is not null "
            . "union all select 'part', i.product_variant_id, i.quantity where i.combo_parent_id is not null and i.product_variant_id is not null and coalesce(jsonb_typeof(i.set_parts), 'null') <> 'array' "
            . "union all select 'addition', (addition->>'id')::bigint, 0 from {$list('modifiers')} as addition where addition->>'id' is not null) as made";
        $read = fn (Builder $lines, string $place, string $by, string $quantity) => $lines->where('c.status', 'costed')->crossJoin(DB::raw("lateral {$items}"))->crossJoin(DB::raw("lateral {$made}"))
           
            ->groupByRaw("{$by}{$dish}, made.what, made.made_id")
            ->selectRaw("{$place}, {$dish}, made.what, made.made_id, sum(made.taken * {$quantity} / nullif(oi.quantity, 0)) as taken")->get();

        $found = [];
        $add = function (object $row, int $branchId) use (&$found) {
            $key = $branchId . '|' . self::variantKey($row);
            $found[$key] ??= ['parts' => [], 'additions' => []];
            if ($row->what === 'part') {
                $found[$key]['parts'][(int) $row->made_id] = ($found[$key]['parts'][(int) $row->made_id] ?? BigDecimal::zero())->plus((string) ($row->taken ?? 0));
            } elseif (!in_array((int) $row->made_id, $found[$key]['additions'], true)) {
                $found[$key]['additions'][] = (int) $row->made_id;
            }
        };
        foreach ($this->shifts === [] ? [] : $read($this->billed(), 'b.shift_id', 'b.shift_id, ', SoldOnce::QUANTITY) as $row) {
            $add($row, $this->shifts[(int) $row->shift_id]);
        }
        foreach ($this->online() as $branchId => $lines) {
            foreach ($read($lines(), '0 as shift_id', '', 'oi.quantity') as $row) {
                $add($row, $branchId);
            }
        }

        return $found;
    }

    public static function key(int $branchId, StoryChannel $channel, string $variant): string
    {
        return $branchId . '|' . $channel->value . '|' . $variant;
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
        $sums = [];
        foreach (self::SUMS as $name) {
            $sums[$name] = BigDecimal::of((string) ($row->{$name} ?? 0));
        }
        $this->rows[] = [
            'branch_id' => $branchId,
            'channel' => StoryChannel::of(OrderChannel::from((string) $row->channel)),
            'key' => self::variantKey($row),
            'variant_id' => $row->product_variant_id !== null ? (int) $row->product_variant_id : null,
            'name' => (string) $row->product_name,
            'variant_name' => (string) $row->variant_name,
            'unit' => (string) $row->unit,
            'sums' => $sums,
            'first_at' => (int) $row->first_at,
            'last_at' => (int) $row->last_at,
            'costed_from' => $row->costed_from !== null ? (int) $row->costed_from : null,
            'costed_to' => $row->costed_to !== null ? (int) $row->costed_to : null,
        ];
    }

    private function count(object $row, int $branchId): void
    {
        $channel = StoryChannel::of(OrderChannel::from((string) $row->channel))->value;
        $this->orders[$branchId][$channel] = ($this->orders[$branchId][$channel] ?? 0) + (int) $row->orders;
    }

    /** As ProfitReport's sums, not rounded (`cost`: with the additions'). */
    private static function sums(string $quantity, string $amount, string $discount): string
    {
        $sum = fn (string $what, string $when = 'true') => "coalesce(sum(case when {$when} then {$what} end), 0)";
        $costed = "c.status = 'costed'";
        $part = "{$quantity} / nullif(c.quantity, 0)";
        $additions = "{$amount} * " . self::ADDITIONS;

        return implode(', ', [
            "{$sum($quantity)} as quantity", "{$sum($amount)} as revenue", "{$sum($discount)} as discount", "{$sum($additions)} as additions",
            "{$sum($quantity, $costed)} as costed_quantity", "{$sum($amount, $costed)} as costed_revenue", "{$sum($discount, $costed)} as costed_discount",
            "{$sum($additions, $costed)} as costed_additions", "{$sum("c.cost_total * {$part}", $costed)} as cost", "{$sum("c.modifiers_cost * {$part}", $costed)} as additions_cost",
            "{$sum("c.cost_total * {$part}", "{$costed} and coalesce(c.modifiers_cost, 0) = 0")} as plain_cost",
        ]);
    }
}
