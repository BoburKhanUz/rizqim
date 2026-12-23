<?php

namespace App\Domain\Pos\Stock\Control;

use App\Domain\Pos\Costing\CostBook;
use App\Domain\Pos\Costing\CostBooks;
use App\Domain\Pos\Costing\CostCalculator;
use App\Domain\Pos\Costing\CostHistory;
use App\Domain\Pos\Costing\RecipeData;
use App\Domain\Pos\Menu\WriteOffReason;
use App\Domain\Pos\Stock\StockView;
use App\Enums\MenuUnit;
use App\Enums\RecipeTarget;
use App\Enums\StockMovementKind;
use App\Enums\StockWasteReason;
use App\Models\Ingredient;
use App\Models\StockMovement;
use App\Models\StockWriteoff;
use App\Support\DayBounds;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Wave A3 (nazorat, design 3.3 and 3.5): what the "Chiqit" page reads: the manual write-offs of a branch as a list,
 * and the waste report of a period. Read only.
 *
 * The report has two sections that are NEVER added into one quantity or one sum:
 * 1. `ingredients` ("masalliq chiqiti"): what left the store room as `waste` rows of the ledger, by reason and
 *    ingredient: the manual write-offs that are not voided (the reason is the header's), and the lines that were
 *    cooked and voided before payment (`voided_cooked`, written by the sweep).
 * 2. `dishes` ("tayyor taom chiqiti"): the portions taken off a qozon with a reason (menu_batch_writeoffs), by dish
 *    and reason. These never move the ledger (the qozon took its ingredients when it was started), so they are not
 *    deducted again; `unsold` (the end-of-day leftover) is a line of its own with its own total, apart from losses.
 *
 * THE rule of this class, as StockView's: a so'm figure (`amount`, `total_amount`, `ingredients_amount`,
 * `dishes_amount`, `unsold_amount`) is put into the answer only when `$money` is true (StockView::seesMoney); the
 * keys are ABSENT otherwise (every `*_partial` mark with them). An ingredient row is worth |quantity| x the row's own unit cost (what the branch's
 * average, or the journal, said when it was written); a dish row is worth the portions x the dish's unit cost by
 * the recipe and prices in force when its qozon was started.
 *
 * Money review NIT3: a ledger row written while its ingredient had no price is worth nothing in a sum. A figure that
 * lacks such rows is never shown as if it were whole: an ingredient row whose group mixes priced and unpriced rows
 * carries `amount_partial` true (its `amount` is the priced part), and `ingredients_amount_partial` is true when the
 * section's total lacks any row at all (a partial group, or a group without any price, whose `amount` is null).
 * The same everywhere a sum is shown (wave R): a write-off's `total_amount` has `total_amount_partial` (some of its
 * lines had no price), a dish row has `amount_partial` (some of its qozon write-offs could not be costed: no recipe,
 * or an ingredient without a price), and the two totals of the dish section have `dishes_amount_partial` and
 * `unsold_amount_partial` (some write-off of that kind is not in the total).
 */
final class WasteReport
{
    public function __construct(private readonly CostBooks $books) {}

    /**
     * Hisobdan chiqarilganlar: the write-offs of a branch, newest first, a page at a time, each with its lines.
     *
     * @param  array{from?: ?string, to?: ?string, voided?: ?bool, cursor?: ?int, per_page?: ?int}  $filter
     * @return array{writeoffs: list<array<string, mixed>>, next_cursor: string|null}
     */
    public function writeoffs(int $storeId, int $branchId, bool $money, string $timezone, array $filter = []): array
    {
        $perPage = StockView::perPage($filter['per_page'] ?? null);
        $query = StockWriteoff::query()
            ->where('store_id', $storeId)
            ->where('branch_id', $branchId)
            ->when(($filter['voided'] ?? null) === true, fn ($query) => $query->whereNotNull('voided_at'))
            ->when(($filter['voided'] ?? null) === false, fn ($query) => $query->whereNull('voided_at'))
            ->when(($filter['cursor'] ?? null) !== null, fn ($query) => $query->where('id', '<', (int) $filter['cursor']));
        DayBounds::apply($query, 'written_at', $filter['from'] ?? null, $filter['to'] ?? null, $timezone);

        /** @var Collection<int, StockWriteoff> $rows */
        $rows = $query->orderByDesc('id')->limit($perPage + 1)->get();
        $more = $rows->count() > $perPage;
        $rows = $rows->take($perPage)->values();
        $last = $rows->last();

        return ['writeoffs' => $this->present($storeId, $rows, $money), 'next_cursor' => $more && $last instanceof StockWriteoff ? (string) $last->id : null];
    }

    /**
     * One write-off as the list shows it.
     *
     * @return array<string, mixed>
     */
    public function writeoff(StockWriteoff $writeoff, bool $money): array
    {
        return $this->present((int) $writeoff->store_id, collect([$writeoff]), $money)[0];
    }

    /**
     * The waste report of a branch for the days $from..$to of the store's time zone (the write-offs and cooked
     * voids by when they happened, the qozon write-offs by their business day).
     *
     * @return array<string, mixed>
     */
    public function report(int $storeId, int $branchId, string $from, string $to, string $timezone, bool $money): array
    {
        [$ingredients, $ingredientsAmount, $ingredientsPartial] = $this->ingredients($storeId, $branchId, $from, $to, $timezone, $money);
        [$dishes, $dishesAmount, $unsoldAmount, $dishesPartial, $unsoldPartial] = $this->dishes($storeId, $branchId, $from, $to, $money);

        $report = ['ingredients' => $ingredients, 'dishes' => $dishes];
        if ($money) {
            $report['ingredients_amount'] = $ingredientsAmount;
            $report['ingredients_amount_partial'] = $ingredientsPartial;
            $report['dishes_amount'] = $dishesAmount;
            $report['dishes_amount_partial'] = $dishesPartial;
            $report['unsold_amount'] = $unsoldAmount;
            $report['unsold_amount_partial'] = $unsoldPartial;
        }

        return $report;
    }

    /**
     * @param  Collection<int, StockWriteoff>  $writeoffs
     * @return list<array<string, mixed>>
     */
    private function present(int $storeId, Collection $writeoffs, bool $money): array
    {
        if ($writeoffs->isEmpty()) {
            return [];
        }
        // The lines of a write-off are its `waste` rows as entered (a void's reversal rows are positive)
        $lines = StockMovement::query()
            ->where('store_id', $storeId)
            ->where('source_type', StockMovement::SOURCE_WRITEOFF)
            ->whereIn('source_id', $writeoffs->pluck('id')->map(fn ($id) => (int) $id)->all())
            ->where('kind', StockMovementKind::WASTE->value)
            ->where('quantity', '<', 0)
            ->orderBy('source_id')->orderBy('seq')->orderBy('id')
            ->get()
            ->groupBy('source_id');
        $ingredients = Ingredient::where('store_id', $storeId)->whereIn('id', $lines->flatten(1)->pluck('ingredient_id')->unique()->all())->get(['id', 'name', 'base_unit'])->keyBy('id');
        $names = StockView::names($storeId, $writeoffs->pluck('created_by')->merge($writeoffs->pluck('voided_by')));

        $out = [];
        foreach ($writeoffs as $writeoff) {
            $row = [
                'uuid' => (string) $writeoff->uuid,
                'branch_id' => (int) $writeoff->branch_id,
                'reason' => $writeoff->reason->value,
                'reason_label' => $writeoff->reason->label(),
                'note' => $writeoff->note,
                'written_at' => StockView::time($writeoff->written_at),
                'created_by_name' => $writeoff->created_by === null ? null : ($names[(int) $writeoff->created_by] ?? null),
                'voided_at' => StockView::time($writeoff->voided_at),
                'voided_by_name' => $writeoff->voided_by === null ? null : ($names[(int) $writeoff->voided_by] ?? null),
                'void_reason' => $writeoff->void_reason,
                'lines' => [],
            ];
            $total = null;
            $unpriced = false;
            foreach ($lines->get($writeoff->id, collect()) as $movement) {
                $ingredient = $ingredients->get($movement->ingredient_id);
                $quantity = BigDecimal::of((string) $movement->quantity)->abs();
                $line = [
                    'ingredient_id' => (int) $movement->ingredient_id,
                    'name' => $ingredient instanceof Ingredient ? (string) $ingredient->name : null,
                    'base_unit' => $ingredient instanceof Ingredient ? StockView::unit($ingredient->base_unit) : null,
                    'quantity' => StockView::quantity($quantity),
                ];
                if ($money) {
                    $amount = $movement->unit_cost === null ? null : $quantity->multipliedBy((string) $movement->unit_cost)->toScale(2, RoundingMode::HalfUp);
                    $line['amount'] = $amount === null ? null : (string) $amount;
                    $total = $amount === null ? $total : ($total ?? BigDecimal::zero())->plus($amount);
                    $unpriced = $unpriced || $amount === null;
                }
                $row['lines'][] = $line;
            }
            if ($money) {
                // What the priced lines were worth; null when no line had a price
                $row['total_amount'] = $total === null ? null : StockView::money($total);
                // The priced part only: some line was written off without a price
                $row['total_amount_partial'] = $total !== null && $unpriced;
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Section 1: the `waste` rows of the ledger by reason and ingredient.
     *
     * @return array{0: list<array<string, mixed>>, 1: string, 2: bool} the rows, their total, and whether the total lacks unpriced rows
     */
    private function ingredients(int $storeId, int $branchId, string $from, string $to, string $timezone, bool $money): array
    {
        // The days of the store's time zone, compared in UTC
        $first = CarbonImmutable::parse($from, $timezone)->startOfDay()->utc()->format('Y-m-d H:i:s');
        $end = CarbonImmutable::parse($to, $timezone)->startOfDay()->addDay()->utc()->format('Y-m-d H:i:s');
        // Each row is worth |quantity| x its own unit cost, rounded per row as a write-off's line is
        $select = 'm.ingredient_id, -sum(m.quantity) as quantity, sum(round(-m.quantity * m.unit_cost, 2)) as amount, count(*) filter (where m.unit_cost is null) as unpriced';

        // Manual write-offs that still stand (a voided one is left out with its reversal rows)
        $written = DB::table('stock_movements as m')
            ->join('stock_writeoffs as w', fn ($join) => $join->on('w.id', '=', 'm.source_id')->on('w.store_id', '=', 'm.store_id'))
            ->where('m.store_id', $storeId)->where('m.branch_id', $branchId)
            ->where('m.kind', StockMovementKind::WASTE->value)->where('m.source_type', StockMovement::SOURCE_WRITEOFF)
            ->whereNull('w.voided_at')
            ->where('m.occurred_at', '>=', $first)->where('m.occurred_at', '<', $end);
        $written = $written->groupBy('w.reason', 'm.ingredient_id')->selectRaw("w.reason, {$select}")->get();

        // Cooked and voided before payment: the sweep's `waste` rows of an order line
        $cooked = DB::table('stock_movements as m')
            ->where('m.store_id', $storeId)->where('m.branch_id', $branchId)
            ->where('m.kind', StockMovementKind::WASTE->value)->where('m.source_type', StockMovement::SOURCE_ORDER_ITEM)
            ->where('m.occurred_at', '>=', $first)->where('m.occurred_at', '<', $end);
        $cooked = $cooked->groupBy('m.ingredient_id')->selectRaw($select)->get()
            ->each(fn (object $row) => $row->reason = StockWasteReason::VOIDED_COOKED->value);

        $all = $written->concat($cooked);
        $ingredients = Ingredient::where('store_id', $storeId)->whereIn('id', $all->pluck('ingredient_id')->unique()->all())->get(['id', 'name', 'base_unit'])->keyBy('id');
        $order = array_flip(StockWasteReason::values());

        $rows = [];
        $total = BigDecimal::zero();
        $partial = false;
        foreach ($all as $sum) {
            $ingredient = $ingredients->get((int) $sum->ingredient_id);
            $reason = StockWasteReason::tryFrom((string) $sum->reason);
            $row = [
                'reason' => (string) $sum->reason,
                'reason_label' => $reason?->label() ?? (string) $sum->reason,
                'ingredient_id' => (int) $sum->ingredient_id,
                'name' => $ingredient instanceof Ingredient ? (string) $ingredient->name : null,
                'base_unit' => $ingredient instanceof Ingredient ? StockView::unit($ingredient->base_unit) : null,
                'quantity' => StockView::quantity($sum->quantity),
            ];
            if ($money) {
                $row['amount'] = $sum->amount === null ? null : StockView::money($sum->amount);
                // The priced part only: some rows of the group were written without a price
                $row['amount_partial'] = $sum->amount !== null && (int) $sum->unpriced > 0;
                $total = $total->plus($row['amount'] ?? '0');
                $partial = $partial || (int) $sum->unpriced > 0;
            }
            $rows[] = $row;
        }
        usort($rows, fn (array $a, array $b) => (($order[$a['reason']] ?? 99) <=> ($order[$b['reason']] ?? 99))
            ?: strcmp(mb_strtolower((string) $a['name']), mb_strtolower((string) $b['name'])) ?: ($a['ingredient_id'] <=> $b['ingredient_id']));

        return [$rows, StockView::money($total), $partial];
    }

    /**
     * Section 2: the qozon write-offs by dish and reason, in the unit they were stored in.
     *
     * @return array{0: list<array<string, mixed>>, 1: string, 2: string, 3: bool, 4: bool} the rows, the losses' total, the
     *                                                                                    leftovers' total, and whether each total lacks a write-off that could not be costed
     */
    private function dishes(int $storeId, int $branchId, string $from, string $to, bool $money): array
    {
        $writeoffs = DB::table('menu_batch_writeoffs as w')
            ->join('menu_batches as b', fn ($join) => $join->on('b.id', '=', 'w.menu_batch_id')->on('b.store_id', '=', 'w.store_id'))
            ->leftJoin('products as p', fn ($join) => $join->on('p.id', '=', 'w.product_id')->on('p.store_id', '=', 'w.store_id'))
            ->leftJoin('product_variants as v', 'v.id', '=', 'w.product_variant_id')
            ->where('w.store_id', $storeId)->where('w.branch_id', $branchId)
            ->whereBetween('w.business_date', [$from, $to])
            ->orderBy('w.id')
            ->get(['w.product_id', 'w.product_variant_id', 'w.quantity', 'w.unit', 'w.reason', 'b.started_at', 'p.name as product_name', 'v.name as variant_name']);
        if ($writeoffs->isEmpty()) {
            return [[], StockView::money('0'), StockView::money('0'), false, false];
        }

        $history = null;
        if ($money) {
            $starts = $writeoffs->map(fn (object $row) => CarbonImmutable::parse((string) $row->started_at, 'UTC'));
            // Up to now: a qozon started before its dish had a recipe is deducted by the first version written after
            $history = $this->books->history($storeId, $starts->min(), max(CarbonImmutable::now('UTC'), $starts->max()));
        }

        $groups = [];
        foreach ($writeoffs as $writeoff) {
            $variantId = $writeoff->product_variant_id === null ? null : (int) $writeoff->product_variant_id;
            $unit = (string) $writeoff->unit === MenuUnit::PIECE->value ? 'portion' : (string) $writeoff->unit;
            $key = implode(':', [(int) $writeoff->product_id, $variantId ?? 0, (string) $writeoff->reason, $unit]);
            $groups[$key] ??= [
                'product_id' => (int) $writeoff->product_id,
                'product_variant_id' => $variantId,
                'product_name' => $writeoff->product_name === null ? null : (string) $writeoff->product_name,
                'variant_name' => $writeoff->variant_name === null ? null : (string) $writeoff->variant_name,
                'reason' => (string) $writeoff->reason,
                'reason_label' => WriteOffReason::tryFrom((string) $writeoff->reason)?->label() ?? (string) $writeoff->reason,
                'quantity' => BigDecimal::zero(),
                'unit' => $unit,
                'amount' => null,
                'uncosted' => false,
            ];
            $groups[$key]['quantity'] = $groups[$key]['quantity']->plus((string) $writeoff->quantity);
            if ($history instanceof CostHistory) {
                $worth = $this->worth($history, CarbonImmutable::parse((string) $writeoff->started_at, 'UTC'), $branchId, (int) $writeoff->product_id, $variantId, (string) $writeoff->quantity);
                if ($worth !== null) {
                    $groups[$key]['amount'] = ($groups[$key]['amount'] ?? BigDecimal::zero())->plus($worth);
                } else {
                    $groups[$key]['uncosted'] = true;
                }
            }
        }

        $order = array_flip(WriteOffReason::values());
        $rows = [];
        $losses = BigDecimal::zero();
        $unsold = BigDecimal::zero();
        $lossesPartial = false;
        $unsoldPartial = false;
        foreach ($groups as $group) {
            $amount = $group['amount'];
            $uncosted = $group['uncosted'];
            unset($group['amount'], $group['uncosted']);
            $group['quantity'] = (string) $group['quantity']->toScale(3, RoundingMode::HalfUp);
            if ($money) {
                $group['amount'] = $amount === null ? null : StockView::money($amount);
                // The costed part only: some qozon write-off of the group has no recipe or an unpriced ingredient
                $group['amount_partial'] = $amount !== null && $uncosted;
                $leftover = $group['reason'] === WriteOffReason::UNSOLD->value;
                if ($amount !== null) {
                    $leftover ? $unsold = $unsold->plus($amount) : $losses = $losses->plus($amount);
                }
                if ($uncosted) {
                    $leftover ? $unsoldPartial = true : $lossesPartial = true;
                }
            }
            $rows[] = $group;
        }
        usort($rows, fn (array $a, array $b) => strcmp(mb_strtolower((string) $a['product_name'] . ' ' . (string) $a['variant_name']), mb_strtolower((string) $b['product_name'] . ' ' . (string) $b['variant_name']))
            ?: (($order[$a['reason']] ?? 99) <=> ($order[$b['reason']] ?? 99)) ?: strcmp($a['unit'], $b['unit']));

        return [$rows, StockView::money($losses), StockView::money($unsold), $lossesPartial, $unsoldPartial];
    }

    /**
     * What $quantity units of a qozon's dish cost by the book its qozon is deducted by (StockSweep::batches): the
     * recipes and prices in force when it was started; when the dish had no recipe yet then, those of the first
     * moment it got one. Null without a recipe or with an ingredient that has no price: never a partial figure.
     */
    private function worth(CostHistory $history, CarbonImmutable $startedAt, int $branchId, int $productId, ?int $variantId, string $quantity): ?BigDecimal
    {
        if (!$history->covers($startedAt)) {
            return null;
        }
        $book = $history->at($startedAt, $branchId);
        if ($book->recipe(RecipeTarget::PRODUCT, $productId) === null && ($variantId === null || $book->recipe(RecipeTarget::VARIANT, $variantId) === null)) {
            $keys = [RecipeData::key(RecipeTarget::PRODUCT, $productId), ...($variantId !== null ? [RecipeData::key(RecipeTarget::VARIANT, $variantId)] : [])];
            $first = $history->firstRecipeAfter($startedAt, $keys);
            if ($first === null) {
                return null;
            }
            $book = $history->at(CarbonImmutable::createFromTimestampUTC($first), $branchId);
        }

        $cost = self::unitCost($book, $productId, $variantId);
        $total = $cost->isComplete() ? $cost->total($quantity) : null;

        return $total === null ? null : BigDecimal::of($total);
    }

    /** One unit of the qozon's variant; of a batch without a variant (or one deleted for good), of the dish itself. */
    private static function unitCost(CostBook $book, int $productId, ?int $variantId): \App\Domain\Pos\Costing\CostResult
    {
        $calculator = new CostCalculator($book);
        if ($variantId !== null && $book->variant($variantId) !== null) {
            return $calculator->variant($variantId);
        }

        return $calculator->target(RecipeTarget::PRODUCT, $productId);
    }
}
