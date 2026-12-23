<?php

namespace App\Domain\Pos\Stock\Control;

use App\Domain\Pos\Stock\StockView;
use App\Enums\IngredientKind;
use App\Enums\StockCountStatus;
use App\Enums\StockMovementKind;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\StockWriteoff;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Wave A3 (nazorat, design 4 "Who sees what in a count"): what the count pages read. Quantities only: nothing here is
 * money (the so'm of a count is in the variance report, CountVariance, and in the audit line).
 *
 * THE rule of this class is the BLIND count: somebody who only counts (stock.count without the approver's
 * stock.adjust) is given the count's header, its state and the quantities that were typed, and nothing the ledger
 * knows: no expected quantity, no difference, no number of differing lines, no balance. list(), header() and
 * detail() take `$adjust` and put the one figure that tells of a difference (`differing_lines`) only into an
 * approver's answer; the key is ABSENT otherwise. detail() never reads the frozen columns of a line, for anybody.
 * review() is the approver's page: the caller checks stock.adjust before it asks.
 */
final class CountView
{
    /** The most receipts and write-offs "entered after the count" one review lists, each */
    public const MAX_AFTER = 100;

    public function __construct(private readonly StockCounts $counts) {}

    /**
     * Sanoqlar: the counts of a branch, newest first, a page at a time. Headers only. `opened_by`: only the counts
     * that user opened (what somebody who does not approve is shown).
     *
     * @param  array{opened_by?: ?int, status?: ?string, cursor?: ?int, per_page?: ?int}  $filter
     * @return array{counts: list<array<string, mixed>>, next_cursor: string|null}
     */
    public function list(int $storeId, int $branchId, bool $adjust, array $filter = []): array
    {
        $perPage = StockView::perPage($filter['per_page'] ?? null);
        /** @var Collection<int, StockCount> $rows */
        $rows = StockCount::query()
            ->where('store_id', $storeId)
            ->where('branch_id', $branchId)
            ->when(($filter['opened_by'] ?? null) !== null, fn ($query) => $query->where('created_by', (int) $filter['opened_by']))
            ->when(($filter['status'] ?? null) !== null, fn ($query) => $query->where('status', (string) $filter['status']))
            ->when(($filter['cursor'] ?? null) !== null, fn ($query) => $query->where('id', '<', (int) $filter['cursor']))
            ->orderByDesc('id')->limit($perPage + 1)->get();
        $more = $rows->count() > $perPage;
        $rows = $rows->take($perPage)->values();
        $last = $rows->last();

        return ['counts' => $this->headers($storeId, $rows, $adjust), 'next_cursor' => $more && $last instanceof StockCount ? (string) $last->id : null];
    }

    /**
     * One count's header.
     *
     * @return array<string, mixed>
     */
    public function header(StockCount $count, bool $adjust): array
    {
        return $this->headers((int) $count->store_id, collect([$count]), $adjust)[0];
    }

    /**
     * The count as the entry page shows it: the header, what was typed (in the ingredient's base unit, by name) and
     * the pick list: every active raw ingredient with a base unit. No balance, for anybody.
     *
     * @return array{count: array<string, mixed>, lines: list<array<string, mixed>>, ingredients: list<array<string, mixed>>}
     */
    public function detail(StockCount $count, bool $adjust): array
    {
        $storeId = (int) $count->store_id;
        $pick = Ingredient::where('store_id', $storeId)
            ->where('kind', IngredientKind::RAW->value)->whereNull('archived_at')->whereNotNull('base_unit')
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'base_unit']);

        return [
            'count' => $this->header($count, $adjust),
            'lines' => $this->lines($count),
            'ingredients' => $pick->map(fn (Ingredient $ingredient) => [
                'id' => (int) $ingredient->id,
                'name' => (string) $ingredient->name,
                'base_unit' => StockView::unit($ingredient->base_unit),
            ])->values()->all(),
        ];
    }

    /**
     * What was typed into the count, by the ingredient's name. Only the typed quantity is read: the figures a
     * posting freezes on a line (expected, difference, unit cost) are not selected here at all.
     *
     * @return list<array{ingredient_id: int, name: string|null, base_unit: string|null, quantity: string}>
     */
    public function lines(StockCount $count): array
    {
        $rows = DB::table('stock_count_lines')
            ->where('store_id', $count->store_id)->where('count_id', $count->id)
            ->orderBy('id')
            ->get(['ingredient_id', 'counted_quantity']);
        $ingredients = $this->ingredients((int) $count->store_id, $rows->pluck('ingredient_id')->all());

        $lines = [];
        foreach ($rows as $row) {
            $ingredient = $ingredients->get((int) $row->ingredient_id);
            $lines[] = [
                'ingredient_id' => (int) $row->ingredient_id,
                'name' => $ingredient instanceof Ingredient ? (string) $ingredient->name : null,
                'base_unit' => $ingredient instanceof Ingredient ? StockView::unit($ingredient->base_unit) : null,
                'quantity' => StockView::quantity($row->counted_quantity),
            ];
        }

        return self::byName($lines);
    }

    /**
     * The approver's page of a submitted count (stock.adjust: the caller checks): per line what was counted, what the
     * ledger held at the count's instant and the difference, computed now as the posting would; of a posted count,
     * the frozen figures. `after_count`: the receipts and write-offs of the branch entered with a time after the
     * count's instant: goods that were on the shelf when it was counted and typed later are counted twice, so the
     * approver sends the count back or voids them. Each line names who set its figure (`entered_by`): the approver
     * sees whose count they sign.
     *
     * 409 `count_changed` for a draft or a cancelled count.
     *
     * @return array{count: array<string, mixed>, lines: list<array<string, mixed>>, after_count: array{receipts: list<array<string, mixed>>, writeoffs: list<array<string, mixed>>}}
     */
    public function review(StockCount $count): array
    {
        $figures = $this->counts->review($count);
        $ingredients = $this->ingredients((int) $count->store_id, array_column($figures, 'ingredient_id'));
        $names = StockView::names((int) $count->store_id, collect(array_column($figures, 'entered_by')));

        $lines = [];
        foreach ($figures as $figure) {
            $ingredient = $ingredients->get($figure['ingredient_id']);
            $lines[] = [
                'ingredient_id' => $figure['ingredient_id'],
                'name' => $ingredient instanceof Ingredient ? (string) $ingredient->name : null,
                'base_unit' => $ingredient instanceof Ingredient ? StockView::unit($ingredient->base_unit) : null,
                'counted' => StockView::quantity($figure['counted']),
                'expected' => StockView::quantity($figure['expected']),
                'difference' => StockView::quantity($figure['difference']),
                'entered_by' => $figure['entered_by'] === null ? null : ['id' => $figure['entered_by'], 'name' => $names[$figure['entered_by']] ?? null],
            ];
        }

        return ['count' => $this->header($count, true), 'lines' => self::byName($lines), 'after_count' => $this->afterCount($count)];
    }

    /**
     * @param  Collection<int, StockCount>  $counts
     * @return list<array<string, mixed>>
     */
    private function headers(int $storeId, Collection $counts, bool $adjust): array
    {
        if ($counts->isEmpty()) {
            return [];
        }
        $people = ['created_by', 'submitted_by', 'posted_by', 'cancelled_by'];
        $names = StockView::names($storeId, $counts->flatMap(fn (StockCount $count) => array_map(fn (string $key) => $count->getAttribute($key), $people)));
        $branches = Branch::where('store_id', $storeId)->whereIn('id', $counts->pluck('branch_id')->unique()->all())->pluck('name', 'id');
        $person = fn (mixed $id) => $id === null ? null : ['id' => (int) $id, 'name' => $names[(int) $id] ?? null];

        $differing = [];
        if ($adjust) {
            // A posted line whose count differed from the ledger has its `adjust` row
            $posted = $counts->filter(fn (StockCount $count) => $count->status === StockCountStatus::POSTED)->pluck('id')->all();
            $differing = $posted === [] ? [] : StockCountLine::where('store_id', $storeId)->whereIn('count_id', $posted)->whereNotNull('movement_id')
                ->groupBy('count_id')->selectRaw('count_id, count(*) as differing')->toBase()->pluck('differing', 'count_id')->all();
        }

        $out = [];
        foreach ($counts as $count) {
            $row = [
                'uuid' => (string) $count->uuid,
                'branch_id' => (int) $count->branch_id,
                'branch_name' => isset($branches[$count->branch_id]) ? (string) $branches[$count->branch_id] : null,
                'status' => $count->status->value,
                'status_label' => $count->status->label(),
                'note' => $count->note,
                'lines_count' => (int) $count->lines_count,
                'created_at' => StockView::time($count->created_at),
                'created_by' => $person($count->created_by),
                'submitted_at' => StockView::time($count->submitted_at),
                'submitted_by' => $person($count->submitted_by),
                'counted_at' => StockView::time($count->counted_at),
                'posted_at' => StockView::time($count->posted_at),
                'posted_by' => $person($count->posted_by),
                'cancelled_at' => StockView::time($count->cancelled_at),
                'cancelled_by' => $person($count->cancelled_by),
                'cancel_reason' => $count->cancel_reason,
                'reopen_reason' => $count->reopen_reason,
            ];
            if ($adjust) {
                $row['differing_lines'] = $count->status === StockCountStatus::POSTED ? (int) ($differing[$count->id] ?? 0) : null;
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @return array{receipts: list<array<string, mixed>>, writeoffs: list<array<string, mixed>>}
     */
    private function afterCount(StockCount $count): array
    {
        $countedAt = $count->counted_at;
        if ($countedAt === null) {
            return ['receipts' => [], 'writeoffs' => []];
        }
        $storeId = (int) $count->store_id;
        // Of a posted count: what was "after the count" when it was approved
        $until = $count->status === StockCountStatus::POSTED ? $count->posted_at : null;

        $receipts = StockReceipt::where('store_id', $storeId)->where('branch_id', $count->branch_id)->whereNull('voided_at')
            ->where('received_at', '>', $countedAt)->when($until !== null, fn ($query) => $query->where('received_at', '<=', $until))
            ->orderBy('received_at')->orderBy('id')->limit(self::MAX_AFTER)->get(['id', 'uuid', 'received_at']);
        $writeoffs = StockWriteoff::where('store_id', $storeId)->where('branch_id', $count->branch_id)->whereNull('voided_at')
            ->where('written_at', '>', $countedAt)->when($until !== null, fn ($query) => $query->where('written_at', '<=', $until))
            ->orderBy('written_at')->orderBy('id')->limit(self::MAX_AFTER)->get(['id', 'uuid', 'written_at']);

        $rows = fn (string $source, StockMovementKind $kind, array $ids, string $sign) => $ids === [] ? collect() : StockMovement::query()
            ->where('store_id', $storeId)->where('source_type', $source)->whereIn('source_id', $ids)
            ->where('kind', $kind->value)->where('quantity', $sign, 0)
            ->orderBy('source_id')->orderBy('seq')->orderBy('id')
            ->get(['source_id', 'ingredient_id', 'quantity']);
        // A receipt's lines are its `in` rows as entered; a write-off's its `waste` rows (the reversals have the other sign)
        $received = $rows(StockMovement::SOURCE_RECEIPT, StockMovementKind::IN, $receipts->pluck('id')->all(), '>');
        $written = $rows(StockMovement::SOURCE_WRITEOFF, StockMovementKind::WASTE, $writeoffs->pluck('id')->all(), '<');
        $ingredients = $this->ingredients($storeId, $received->pluck('ingredient_id')->merge($written->pluck('ingredient_id'))->all());

        $entry = function (string $uuid, mixed $at, Collection $movements) use ($ingredients): array {
            $lines = [];
            foreach ($movements as $movement) {
                $ingredient = $ingredients->get((int) $movement->ingredient_id);
                $lines[] = [
                    'ingredient_id' => (int) $movement->ingredient_id,
                    'name' => $ingredient instanceof Ingredient ? (string) $ingredient->name : null,
                    'base_unit' => $ingredient instanceof Ingredient ? StockView::unit($ingredient->base_unit) : null,
                    'quantity' => StockView::quantity(BigDecimal::of((string) $movement->quantity)->abs()),
                ];
            }

            return ['uuid' => $uuid, 'occurred_at' => StockView::time($at), 'lines' => $lines];
        };
        $received = $received->groupBy('source_id');
        $written = $written->groupBy('source_id');

        return [
            'receipts' => $receipts->map(fn (StockReceipt $receipt) => $entry((string) $receipt->uuid, $receipt->received_at, $received->get($receipt->id, collect())))->values()->all(),
            'writeoffs' => $writeoffs->map(fn (StockWriteoff $writeoff) => $entry((string) $writeoff->uuid, $writeoff->written_at, $written->get($writeoff->id, collect())))->values()->all(),
        ];
    }

    /**
     * The store's ingredients by id (archived ones too: a count keeps its lines).
     *
     * @param  array<array-key, mixed>  $ids
     * @return Collection<int, Ingredient>
     */
    private function ingredients(int $storeId, array $ids): Collection
    {
        $ids = array_values(array_unique(array_map(fn ($id) => (int) $id, $ids)));

        return $ids === [] ? collect() : Ingredient::where('store_id', $storeId)->whereIn('id', $ids)->get(['id', 'name', 'base_unit'])->keyBy('id');
    }

    /**
     * @template T of array<string, mixed>
     *
     * @param  list<T>  $rows
     * @return list<T>
     */
    public static function byName(array $rows): array
    {
        usort($rows, fn (array $a, array $b) => strcmp(mb_strtolower((string) ($a['name'] ?? '')), mb_strtolower((string) ($b['name'] ?? ''))) ?: ($a['ingredient_id'] <=> $b['ingredient_id']));

        return $rows;
    }
}
