<?php

namespace App\Domain\Pos\Menu;

use App\Models\MenuBatch;
use App\Support\Quantity;
use Illuminate\Support\Facades\DB;

/**
 * What the last pot of each dish really gave: the number a new pot starts with (the cook does not know it by looking).
 * The last closed pot that sold something and ended EMPTY ("Tugadi", sold to 0 or written off to the end: sold_out_at is
 * set). One that was closed with food on its count (a new day's pot, an installed app's "Yopish") says nothing sure about
 * the yield, so the one before it counts.
 */
final class LastYields
{
    /**
     * `actual`: sold + written off, and what a cancel brought back after the pot had ended.
     *
     * @return list<array{product_id: int, product_variant_id: int|null, unit: string|null, quantity_produced: int|float, actual: int|float, started_at: string|null}> one per dish and variant
     */
    public function ofBranch(int $branchId): array
    {
        // Per dish its newest such pot only (menu_batches_dish_index, order_items_batch_id_index): the screens ask often
        $dishes = MenuBatch::query()->where('branch_id', $branchId)->whereNotNull('closed_at')
            ->distinct()->orderBy('product_id')->orderBy('product_variant_id')->get(['product_id', 'product_variant_id']);

        $pots = [];
        foreach ($dishes as $dish) {
            $pot = MenuBatch::query()->with('variant:id,unit')->where('branch_id', $branchId)->where('product_id', $dish->product_id)
                ->where('product_variant_id', $dish->product_variant_id)
                ->whereNotNull('closed_at')->whereNotNull('sold_out_at')
                ->whereExists(fn ($sold) => BatchYieldReport::soldLines($sold)->whereColumn('order_items.batch_id', 'menu_batches.id'))
                ->orderByDesc('closed_at')->orderByDesc('id')
                ->first();
            if ($pot !== null) {
                $pots[(int) $pot->id] = $pot;
            }
        }
        $sold = BatchYieldReport::soldOf(array_keys($pots));

        return array_values(array_map(fn (MenuBatch $pot) => [
            'product_id' => (int) $pot->product_id,
            'product_variant_id' => $pot->product_variant_id !== null ? (int) $pot->product_variant_id : null,
            'unit' => $pot->variant?->unit->value,
            'quantity_produced' => Quantity::of($pot->quantity_produced)->toNumber(),
            'actual' => Quantity::of($sold[(int) $pot->id] ?? 0)->plus($pot->written_off_quantity ?? 0)->plus($pot->left())->toNumber(),
            'started_at' => $pot->started_at->toJSON(),
        ], $pots));
    }
}
