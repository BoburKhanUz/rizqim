<?php

namespace App\Domain\Pos\Stock\Sweep;

use App\Domain\Pos\Costing\CostBook;
use App\Domain\Pos\Stock\Consumption;
use App\Domain\Pos\Stock\StockPosting;
use App\Enums\MenuUnit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

/**
 * Wave A2 (ombor daftari, design 2): what one SOLD line takes from the store room, as the `sale` postings the cost
 * sweeper writes beside the line's cost row, and which ingredients its cost was priced by (for cost_source). Pure: it
 * reads the CostBook of the line's sale instant and branch, the very book the line was costed with.
 *
 * The line's form is the cost sweeper's own (CostSweeper::line): a daily set by its parts as sold, otherwise the
 * variant with the line's modifiers; a combo is the sum of its parts' kitchen lines. A line that took from a qozon
 * (order_items.batch_id) or whose dish is batch-tracked gives nothing for the dish (the qozon's ingredients left when
 * it was filled: StockSweep::batches) and only its modifiers. A missing price never stops a deduction.
 */
final class LineStock
{
    /** stock_movements.quantity is numeric(16,6) */
    private const MAX_QUANTITY = '9999999999.999999';

    /** stock_movements.unit_cost is numeric(14,4) */
    private const MAX_UNIT_COST = '9999999999.9999';

    /**
     * What the line takes, exact, per raw ingredient, and the raw ingredients its COST was computed from (a qozon
     * portion is costed by the dish's recipe although it deducts nothing).
     *
     * @param  object  $line  order_items columns: product_variant_id, quantity, unit, modifiers, set_parts, batch_id
     * @param  bool  $asSet  the line was costed by its set_parts
     * @return array{0: array<int, \Brick\Math\BigRational>, 1: list<int>}
     */
    public static function line(Consumption $consumption, object $line, bool $asSet): array
    {
        if ($asSet) {
            $parts = self::setParts($line->set_parts);
            $priced = [];
            foreach ($parts as $part) {
                $priced = [...$priced, ...array_keys($consumption->variant($part['variant_id']) ?? [])];
            }

            return [$consumption->soldParts($parts, (string) $line->quantity), array_values(array_unique($priced))];
        }
        if ($line->product_variant_id === null) {
            return [[], []];
        }

        $modifiers = self::modifiers($line->modifiers);
        $priced = array_keys($consumption->variant((int) $line->product_variant_id) ?? []);
        foreach ($modifiers as $modifier) {
            $priced = [...$priced, ...array_keys($consumption->modifier($modifier['id']) ?? [])];
        }

        return [
            $consumption->soldLine((int) $line->product_variant_id, (string) $line->quantity, $modifiers, MenuUnit::tryFrom((string) $line->unit), ($line->batch_id ?? null) !== null),
            array_values(array_unique($priced)),
        ];
    }

    /**
     * The `sale` postings of a line: one per raw ingredient with a quantity above zero, at the price the cost row
     * used (null without one). A quantity the column cannot hold (a recipe typed in kg instead of g times a banquet)
     * is not a quantity anybody should read: it is left out and logged, the line's other ingredients are posted.
     *
     * @param  array<int, string>  $quantities  Consumption::quantities(): base units, 6 decimals, by ingredient id
     * @return list<StockPosting>
     */
    public static function postings(CostBook $book, int $branchId, int $orderItemId, CarbonInterface $soldAt, array $quantities): array
    {
        $postings = [];
        ksort($quantities);
        foreach ($quantities as $ingredientId => $quantity) {
            if (!self::fits($quantity)) {
                Log::warning('A sold line\'s consumption does not fit stock_movements: not deducted', ['order_item_id' => $orderItemId, 'ingredient_id' => $ingredientId, 'quantity' => $quantity]);

                continue;
            }
            $postings[] = StockPosting::sale($branchId, (int) $ingredientId, $quantity, $orderItemId, $soldAt, self::unitCost($book, (int) $ingredientId));
        }

        return $postings;
    }

    /** Whether stock_movements.quantity can hold the quantity. */
    public static function fits(string $quantity): bool
    {
        return !BigDecimal::of($quantity)->abs()->isGreaterThan(self::MAX_QUANTITY);
    }

    /** The book's price of a raw ingredient as stock_movements.unit_cost holds it (4 decimals); null: none. */
    public static function unitCost(CostBook $book, int $ingredientId): ?string
    {
        $price = $book->price($ingredientId)?->toScale(4, RoundingMode::HalfUp);

        return $price === null || $price->abs()->isGreaterThan(self::MAX_UNIT_COST) ? null : $price->__toString();
    }

    /**
     * order_items.modifiers as the calculator takes them.
     *
     * @return list<array{id: int, quantity: int|string|float|null}>
     */
    public static function modifiers(mixed $json): array
    {
        $modifiers = [];
        foreach (self::json($json) as $modifier) {
            if (is_array($modifier) && isset($modifier['id'])) {
                $modifiers[] = ['id' => (int) $modifier['id'], 'quantity' => $modifier['quantity'] ?? 1];
            }
        }

        return $modifiers;
    }

    /**
     * order_items.set_parts as the calculator takes them.
     *
     * @return list<array{variant_id: int, quantity: int|string|float|null}>
     */
    public static function setParts(mixed $json): array
    {
        $parts = [];
        foreach (self::json($json) as $part) {
            if (is_array($part) && isset($part['variant_id'])) {
                $parts[] = ['variant_id' => (int) $part['variant_id'], 'quantity' => $part['quantity'] ?? 1];
            }
        }

        return $parts;
    }

    /**
     * @return array<int|string, mixed>
     */
    private static function json(mixed $value): array
    {
        if (is_string($value) && $value !== '') {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }
}
