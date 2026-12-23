<?php

namespace App\Domain\Pos\Stock\Control;

use App\Domain\Pos\Billing\PosActionException;
use App\Domain\Pos\Stock\StockView;
use App\Enums\StockCountStatus;
use App\Enums\StockMovementKind;
use App\Models\Ingredient;
use App\Models\StockCount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Wave A3 (nazorat, design 3.2, decision D5): the variance report ("farq hisoboti") of a POSTED count: per
 * ingredient, what should have been used between the previous posted count of that ingredient and this one, against
 * what actually left the shelf. Computed ON READ from the ledger; nothing is stored but the frozen figures of the
 * count's lines, so a sale that arrives late (an offline till) moves to the theoretical side by itself.
 *
 * With C0 the previous line's instant and C1 this line's, over the branch's movements of the ingredient with
 * C0 < occurred_at <= C1, whatever their posted_at:
 *   opening      O = the previous line's counted quantity
 *   receipts     R = the sum of kind `in` (a voided receipt nets out)
 *   theoretical  T = -(the sum of `sale`, `batch_open`, `return`): what recipes say was used (a return reduces it)
 *   waste        W = -(the sum of `waste`): write-offs and cooked voids (a voided write-off nets out)
 *   closing        = this line's counted quantity
 *   actual_usage   = O + R - closing
 *   variance     V = actual_usage - T - W   (V > 0: more left the shelf than recipes and write-offs explain,
 *                                           "kamomad"; V < 0: "ortiqcha")
 *   variance_percent = V / T x 100 (one decimal; null unless T > 0)
 *   variance_amount  = V x the line's frozen unit cost (so'm, 2 decimals; null without a price)
 *   late_postings    = the movements of the period that were posted after the count was
 * `adjust` rows are never summed: they are the counts themselves. A line without a previous line is `first_count`
 * and has only expected, counted and difference. When nothing arrived late, V equals -difference.
 *
 * Who may read it is the caller's to check (stock.adjust). Money: `variance_amount` and `totals` are put into the
 * answer only when `$money` is true (StockView::seesMoney); the keys are ABSENT otherwise. The two totals are the
 * shortages and the surpluses, each on its own, both positive figures, never netted. A row's `variance_amount` is one
 * line's: whole or null, never a part. A total that lacks a row (a variance other than zero whose line had no price
 * when the count was approved) says so: `shortage_amount_partial`, `surplus_amount_partial`.
 */
final class CountVariance
{
    /**
     * 409 `count_changed` unless the count is posted.
     *
     * @return array{rows: list<array<string, mixed>>, totals?: array{shortage_amount: string, surplus_amount: string, shortage_amount_partial: bool, surplus_amount_partial: bool}}
     */
    public function of(StockCount $count, bool $money): array
    {
        if ($count->status !== StockCountStatus::POSTED) {
            throw PosActionException::conflict('count_changed', 'Farq hisoboti faqat tasdiqlangan sanoq uchun chiqadi.', ['status' => $count->status->value]);
        }
        $storeId = (int) $count->store_id;

        $lines = DB::table('stock_count_lines as l')
            ->leftJoin('stock_count_lines as p', fn ($join) => $join->on('p.id', '=', 'l.previous_line_id')->on('p.store_id', '=', 'l.store_id'))
            ->where('l.store_id', $storeId)->where('l.count_id', $count->id)
            ->orderBy('l.id')
            ->get(['l.ingredient_id', 'l.counted_quantity', 'l.expected_quantity', 'l.difference', 'l.unit_cost', 'p.id as previous_id', 'p.counted_quantity as opening']);

        // One grouped read on stock_movements_occurred_index: each line's period, by kind
        $sums = [];
        $late = [];
        $moved = DB::table('stock_count_lines as l')
            ->join('stock_count_lines as p', fn ($join) => $join->on('p.id', '=', 'l.previous_line_id')->on('p.store_id', '=', 'l.store_id'))
            ->join('stock_movements as m', fn ($join) => $join->on('m.store_id', '=', 'l.store_id')->on('m.branch_id', '=', 'l.branch_id')->on('m.ingredient_id', '=', 'l.ingredient_id')
                ->on('m.occurred_at', '>', 'p.counted_at')->on('m.occurred_at', '<=', 'l.counted_at'))
            ->where('l.store_id', $storeId)->where('l.count_id', $count->id)
            ->where('m.kind', '<>', StockMovementKind::ADJUST->value)
            ->groupBy('l.ingredient_id', 'm.kind')
            ->selectRaw('l.ingredient_id, m.kind, sum(m.quantity) as quantity, count(*) filter (where m.posted_at > ?) as late', [$count->posted_at])
            ->get();
        foreach ($moved as $row) {
            $id = (int) $row->ingredient_id;
            $sums[$id][(string) $row->kind] = BigDecimal::of((string) $row->quantity);
            $late[$id] = ($late[$id] ?? 0) + (int) $row->late;
        }

        $ingredients = Ingredient::where('store_id', $storeId)->whereIn('id', $lines->pluck('ingredient_id')->all())->get(['id', 'name', 'base_unit'])->keyBy('id');
        $zero = BigDecimal::zero();
        $shortage = $zero;
        $surplus = $zero;
        $shortagePartial = false;
        $surplusPartial = false;

        $rows = [];
        foreach ($lines as $line) {
            $id = (int) $line->ingredient_id;
            $ingredient = $ingredients->get($id);
            $expected = BigDecimal::of((string) ($line->expected_quantity ?? '0'));
            $counted = BigDecimal::of((string) $line->counted_quantity);
            $first = $line->previous_id === null;

            $row = [
                'ingredient_id' => $id,
                'name' => $ingredient instanceof Ingredient ? (string) $ingredient->name : null,
                'base_unit' => $ingredient instanceof Ingredient ? StockView::unit($ingredient->base_unit) : null,
                'first_count' => $first,
                // The ledger was below zero when the shelf was counted: a stock-in was probably never typed
                'negative_before' => $expected->isNegative(),
                'no_receipts' => false,
                'late_postings' => $late[$id] ?? 0,
                'expected' => StockView::quantity($expected),
                'counted' => StockView::quantity($counted),
                'difference' => StockView::quantity($line->difference ?? '0'),
                'opening' => null, 'receipts' => null, 'theoretical' => null, 'waste' => null, 'closing' => null,
                'actual_usage' => null, 'variance' => null, 'variance_percent' => null,
            ];
            $amount = null;
            if (!$first) {
                $of = fn (StockMovementKind $kind) => $sums[$id][$kind->value] ?? $zero;
                $opening = BigDecimal::of((string) $line->opening);
                $receipts = $of(StockMovementKind::IN);
                $theoretical = $of(StockMovementKind::SALE)->plus($of(StockMovementKind::BATCH_OPEN))->plus($of(StockMovementKind::RETURN))->negated();
                $waste = $of(StockMovementKind::WASTE)->negated();
                $usage = $opening->plus($receipts)->minus($counted);
                $variance = $usage->minus($theoretical)->minus($waste);

                $row['no_receipts'] = $receipts->isZero() && $variance->isNegative();
                $row['opening'] = StockView::quantity($opening);
                $row['receipts'] = StockView::quantity($receipts);
                $row['theoretical'] = StockView::quantity($theoretical);
                $row['waste'] = StockView::quantity($waste);
                $row['closing'] = StockView::quantity($counted);
                $row['actual_usage'] = StockView::quantity($usage);
                $row['variance'] = StockView::quantity($variance);
                $row['variance_percent'] = $theoretical->isPositive()
                    ? (string) $variance->multipliedBy(100)->dividedBy($theoretical, 1, RoundingMode::HalfUp)
                    : null;
                if ($line->unit_cost !== null) {
                    $amount = $variance->multipliedBy((string) $line->unit_cost)->toScale(2, RoundingMode::HalfUp);
                    $amount->isNegative() ? $surplus = $surplus->plus($amount->abs()) : $shortage = $shortage->plus($amount);
                } elseif (!$variance->isZero()) {
                    // No price was frozen with the line: its variance is in neither total
                    $variance->isNegative() ? $surplusPartial = true : $shortagePartial = true;
                }
            }
            if ($money) {
                $row['variance_amount'] = $amount === null ? null : (string) $amount;
            }
            $rows[] = $row;
        }

        $report = ['rows' => CountView::byName($rows)];
        if ($money) {
            $report['totals'] = [
                'shortage_amount' => StockView::money($shortage), 'surplus_amount' => StockView::money($surplus),
                'shortage_amount_partial' => $shortagePartial, 'surplus_amount_partial' => $surplusPartial,
            ];
        }

        return $report;
    }
}
