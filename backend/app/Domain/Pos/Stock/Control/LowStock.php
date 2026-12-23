<?php

namespace App\Domain\Pos\Stock\Control;

use App\Domain\Pos\Stock\AverageCost;
use App\Domain\Pos\Stock\StockBalances;
use App\Enums\MenuUnit;
use App\Enums\StockMovementKind;
use App\Models\Ingredient;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Wave A3 (nazorat, design 3.6, decision D7): which ingredients of a branch are running low. Read only, and
 * evaluated WHEN READ (the Qoldiq page, the nightly Telegram message): no alert is stored and nothing fires when
 * stock crosses the line. Stock leaves the ledger at payment plus up to five minutes (an offline till: later), so
 * the answer is "as of now", never real time.
 *
 * - low: a threshold exists and quantity <= min_quantity. No balance row counts as 0. A negative balance with a
 *   threshold is low; without one it is only the "minusda" mark the balances page already shows.
 * - days_left: a hint, never an alert: quantity / (what sales and qozons took in the last USAGE_DAYS days / that
 *   many days), one decimal, rounded down. Null when nothing is held or nothing was used.
 *
 * Quantities only: nothing here is money, so it may be shown to anybody who may read balances (stock.view), and
 * goes into a Telegram message whoever reads it.
 */
final class LowStock
{
    /** The days of use "days left" is computed from */
    public const USAGE_DAYS = 7;

    public function __construct(
        private readonly StockBalances $balances,
        private readonly StockThresholds $thresholds,
    ) {}

    /**
     * Every ingredient of the branch that has a balance row or a threshold, by ingredient id (ascending): what is
     * held, the threshold (null: none), whether it is low, and the days-left hint. An ingredient with neither is
     * absent: it holds 0, has no threshold and is not low.
     *
     * @param  array<int, int>|null  $ingredientIds  null: all of them
     * @return array<int, array{quantity: numeric-string, min_quantity: numeric-string|null, low: bool, days_left: numeric-string|null}>
     */
    public function of(int $storeId, int $branchId, ?array $ingredientIds = null): array
    {
        if ($ingredientIds === []) {
            return [];
        }
        $balances = $this->balances->of($storeId, $branchId, $ingredientIds);
        $thresholds = $this->thresholds->of($storeId, $branchId, $ingredientIds);
        $ids = array_keys($balances + $thresholds);
        sort($ids);
        $used = $this->used($storeId, $branchId, $ids);

        $rows = [];
        foreach ($ids as $id) {
            /** @var numeric-string $quantity */
            $quantity = AverageCost::quantity($balances[$id]['quantity'] ?? '0');
            $minimum = $thresholds[$id] ?? null;
            $rows[$id] = [
                'quantity' => $quantity,
                'min_quantity' => $minimum,
                'low' => self::isLow($quantity, $minimum),
                'days_left' => self::daysLeft($quantity, $used[$id] ?? '0'),
            ];
        }

        return $rows;
    }

    /**
     * The low ingredients of a branch for a list (the nightly message), the most urgent first: by how far below the
     * threshold (held / threshold), then by name. Archived ingredients are left out. Quantities in the base unit.
     *
     * @return list<array{ingredient_id: int, name: string, unit: string|null, quantity: numeric-string, min_quantity: numeric-string, negative: bool, days_left: numeric-string|null}>
     */
    public function low(int $storeId, int $branchId): array
    {
        $thresholds = $this->thresholds->of($storeId, $branchId);
        if ($thresholds === []) {
            return [];
        }
        $rows = array_filter($this->of($storeId, $branchId, array_keys($thresholds)), fn (array $row) => $row['low']);
        $ingredients = Ingredient::where('store_id', $storeId)->whereIn('id', array_keys($rows))->whereNull('archived_at')->get()->keyBy('id');

        $list = [];
        foreach ($rows as $id => $row) {
            $ingredient = $ingredients->get($id);
            $minimum = $row['min_quantity'];
            if (!$ingredient instanceof Ingredient || $minimum === null) {
                continue;
            }
            $list[] = [
                'ingredient_id' => $id,
                'name' => (string) $ingredient->name,
                'unit' => $ingredient->base_unit instanceof MenuUnit ? $ingredient->base_unit->value : null,
                'quantity' => $row['quantity'],
                'min_quantity' => $minimum,
                'negative' => BigDecimal::of($row['quantity'])->isNegative(),
                'days_left' => $row['days_left'],
            ];
        }
        usort($list, fn (array $a, array $b) => BigRational::of($a['quantity'])->dividedBy($a['min_quantity'])->compareTo(BigRational::of($b['quantity'])->dividedBy($b['min_quantity']))
            ?: strcmp(mb_strtolower($a['name']), mb_strtolower($b['name'])));

        return $list;
    }

    /** Low: a threshold exists and what is held is at or below it. */
    public static function isLow(?string $quantity, ?string $minimum): bool
    {
        return $minimum !== null && BigDecimal::of($quantity ?? '0')->isLessThanOrEqualTo($minimum);
    }

    /**
     * "15.0": for how many days $quantity lasts when $used was taken in the last USAGE_DAYS days. One decimal,
     * rounded down. Null when nothing is held or nothing was used.
     *
     * @return numeric-string|null
     */
    public static function daysLeft(string $quantity, string $used): ?string
    {
        $held = BigDecimal::of($quantity);
        $taken = BigDecimal::of($used);
        if (!$held->isPositive() || !$taken->isPositive()) {
            return null;
        }
        /** @var numeric-string $days */
        $days = (string) $held->toBigRational()->multipliedBy(self::USAGE_DAYS)->dividedBy($taken)->toScale(1, RoundingMode::Down);

        return $days;
    }

    /**
     * What sold lines and qozons took of these ingredients in the branch in the last USAGE_DAYS days (by when the
     * row was posted), as a positive quantity per ingredient id. One grouped query on (store_id, branch_id, posted_at).
     *
     * @param  list<int>  $ingredientIds
     * @return array<int, numeric-string>
     */
    private function used(int $storeId, int $branchId, array $ingredientIds): array
    {
        if ($ingredientIds === []) {
            return [];
        }
        $used = [];
        $rows = DB::table('stock_movements')->where('store_id', $storeId)->where('branch_id', $branchId)
            ->where('posted_at', '>', Carbon::instance(now())->utc()->subDays(self::USAGE_DAYS)->format('Y-m-d H:i:s'))
            ->whereIn('kind', [StockMovementKind::SALE->value, StockMovementKind::BATCH_OPEN->value])
            ->whereIn('ingredient_id', $ingredientIds)
            ->groupBy('ingredient_id')
            ->selectRaw('ingredient_id, -sum(quantity) AS used')
            ->get();
        foreach ($rows as $row) {
            /** @var numeric-string $taken */
            $taken = (string) $row->used;
            $used[(int) $row->ingredient_id] = $taken;
        }

        return $used;
    }
}
