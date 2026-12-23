<?php

namespace App\Domain\Pos\Stock\Control;

use App\Domain\Pos\Stock\AverageCost;
use App\Domain\Pos\Stock\StockBalances;
use App\Enums\MenuUnit;
use App\Enums\StockMovementKind;
use App\Models\Ingredient;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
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
 *   many days), one decimal, rounded down. Null when nothing is held or nothing was used. Money review NIT1: use is
 *   counted by when it HAPPENED (occurred_at: an offline till's old sales posted today are not this week's use),
 *   what a voided line gave back (`return`) is taken off, and a branch whose ledger has been live for less than
 *   USAGE_DAYS days divides by the days it has been live (at least one), not by the whole week.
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
        $days = $used === [] ? BigRational::of(self::USAGE_DAYS) : $this->usageDays($storeId, $branchId);

        $rows = [];
        foreach ($ids as $id) {
            /** @var numeric-string $quantity */
            $quantity = AverageCost::quantity($balances[$id]['quantity'] ?? '0');
            $minimum = $thresholds[$id] ?? null;
            $rows[$id] = [
                'quantity' => $quantity,
                'min_quantity' => $minimum,
                'low' => self::isLow($quantity, $minimum),
                'days_left' => self::daysLeft($quantity, $used[$id] ?? '0', $days),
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
     * "15.0": for how many days $quantity lasts when $used was taken in the last $days days (default: USAGE_DAYS;
     * a fraction is fine, usageDays()). One decimal, rounded down. Null when nothing is held or nothing was used
     * (also when returns outweigh what was taken).
     *
     * @return numeric-string|null
     */
    public static function daysLeft(string $quantity, string $used, BigNumber|string|int $days = self::USAGE_DAYS): ?string
    {
        $held = BigDecimal::of($quantity);
        $taken = BigDecimal::of($used);
        $over = BigRational::of($days);
        if (!$held->isPositive() || !$taken->isPositive() || !$over->isPositive()) {
            return null;
        }
        /** @var numeric-string $left */
        $left = (string) $held->toBigRational()->multipliedBy($over)->dividedBy($taken)->toScale(1, RoundingMode::Down);

        return $left;
    }

    /**
     * Over how many days the use of the last USAGE_DAYS days was taken: USAGE_DAYS, or the days since the branch's
     * ledger went live when that is less (to the second), never less than one day. Go-live as the
     * sweep knows it (StockSweep::liveSince), for the branch: its first posting, or the earliest event that posting
     * carried (a first sweep posts the sales of the days before it). On (store_id, branch_id, posted_at).
     */
    private function usageDays(int $storeId, int $branchId): BigRational
    {
        $rows = fn () => DB::table('stock_movements')->where('store_id', $storeId)->where('branch_id', $branchId);
        $posted = $rows()->min('posted_at');
        if ($posted === null) {
            return BigRational::of(self::USAGE_DAYS);
        }
        $occurred = $rows()->where('posted_at', $posted)->min('occurred_at');
        $live = min((string) $posted, (string) ($occurred ?? $posted));
        $seconds = (int) Carbon::parse($live, 'UTC')->diffInSeconds(Carbon::instance(now())->utc(), false);
        $seconds = max(86400, min(self::USAGE_DAYS * 86400, $seconds));

        return BigRational::of($seconds)->dividedBy(86400);
    }

    /**
     * What sold lines and qozons took of these ingredients in the branch in the last USAGE_DAYS days, by when it
     * HAPPENED (occurred_at), less what voided lines gave back (`return`): the signed net per ingredient id (zero or
     * below: nothing was used). One grouped query on stock_movements_occurred_index.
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
            ->whereIn('ingredient_id', $ingredientIds)
            ->where('occurred_at', '>', Carbon::instance(now())->utc()->subDays(self::USAGE_DAYS)->format('Y-m-d H:i:s'))
            ->whereIn('kind', [StockMovementKind::SALE->value, StockMovementKind::BATCH_OPEN->value, StockMovementKind::RETURN->value])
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
