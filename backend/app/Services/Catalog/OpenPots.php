<?php

namespace App\Services\Catalog;

use App\Models\MenuBatch;
use App\Models\ProductVariant;
use App\Support\Quantity;
use Illuminate\Support\Collection;

/**
 * The open pots ("qozon", menu_batches) one sale takes from. A line takes its whole quantity from ONE pot: the oldest open
 * one that still holds enough after the sale's earlier lines (the variant's own pots first, then those of the whole dish);
 * no line is split between pots. The one rule of a Mini App checkout, a till round and a sale a till made offline.
 *
 * The number of a pot is a guess. Customers never get more than it holds (take); the staff's channels sell on from an open
 * pot past it (takeForStaff): the cook's word ends the dish there ("Tugadi"), not the count.
 *
 * Built from rows the caller has locked in id order (StockLocks); it only counts. BatchService::consume writes.
 */
final class OpenPots
{
    /** @var array<int, Quantity> batch id => what is left after the lines given a pot so far */
    private array $left = [];

    /** @var array<int, array{batch: MenuBatch, quantity: Quantity, variants: Collection<int, ProductVariant>}> */
    private array $needs = [];

    /** @param  Collection<int, MenuBatch>  $open  the branch's open batches of the sale's products */
    public function __construct(private readonly Collection $open)
    {
        foreach ($open as $batch) {
            $this->left[(int) $batch->id] = $batch->left();
        }
    }

    /**
     * The open pots a variant is sold from, in the order they are tried: its own, then the whole dish's, oldest first.
     *
     * @param  Collection<int, MenuBatch>  $open
     * @return Collection<int, MenuBatch>
     */
    public static function of(ProductVariant $variant, Collection $open): Collection
    {
        return $open
            ->filter(fn (MenuBatch $batch) => $batch->product_variant_id !== null
                ? (int) $batch->product_variant_id === (int) $variant->id
                : (int) $batch->product_id === (int) $variant->product_id)
            ->sortBy(fn (MenuBatch $batch) => [$batch->product_variant_id === null ? 1 : 0, (int) $batch->id])
            ->values();
    }

    /**
     * Whether one of the pots can give one more unit of the variant.
     *
     * @param  Collection<int, MenuBatch>  $open
     */
    public static function canGive(ProductVariant $variant, Collection $open): bool
    {
        $unit = MenuAvailability::consumptionOf($variant);

        return self::of($variant, $open)->contains(fn (MenuBatch $batch) => !$batch->left()->isLessThan($unit));
    }

    /**
     * Whether the pot has no portion left to sell: less than the smallest one it serves takes (0.2 where a portion is 0.7;
     * for a measured unit the least a line may take). At 0 it is empty whatever it serves.
     *
     * @param  Collection<int, ProductVariant>  $variants  of the pot's dish at least (batch_consumption, unit, min_quantity, quantity_step)
     */
    public static function isEmpty(MenuBatch $batch, Collection $variants): bool
    {
        $left = $batch->left();
        $served = $variants->filter(fn (ProductVariant $variant) => self::of($variant, collect([$batch]))->isNotEmpty());

        return !$left->isPositive() || ($served->isNotEmpty() && $served->every(
            fn (ProductVariant $variant) => $left->isLessThan($variant->minimumQuantity()->times(MenuAvailability::consumptionOf($variant))),
        ));
    }

    public function serve(ProductVariant $variant): bool
    {
        return self::of($variant, $this->open)->isNotEmpty();
    }

    /**
     * The pot of a line that needs $need; null when none holds that much.
     */
    public function take(ProductVariant $variant, Quantity $need): ?MenuBatch
    {
        $batch = self::of($variant, $this->open)->first(fn (MenuBatch $batch) => !$this->left[(int) $batch->id]->isLessThan($need));
        if ($batch !== null) {
            $this->count($batch, $need, $variant);
        }

        return $batch;
    }

    /**
     * A line of a staff channel, online or offline: the pot of take(), else the newest open one (of the variant's own pots
     * when it has any), which gives what it still holds; the rest of the line is sold past the count.
     *
     * @return array{0: MenuBatch, 1: Quantity}|null the pot and what it gives; null: the variant has no open pot
     */
    public function takeForStaff(ProductVariant $variant, Quantity $need): ?array
    {
        $batch = $this->take($variant, $need);
        if ($batch !== null) {
            return [$batch, $need];
        }

        $pots = self::of($variant, $this->open);
        $own = $pots->whereNotNull('product_variant_id');
        $batch = ($own->isNotEmpty() ? $own : $pots)->last();
        if ($batch === null) {
            return null;
        }
        $rest = $this->left[(int) $batch->id];
        if ($rest->isPositive()) {
            $this->count($batch, $rest, $variant);
        }

        return [$batch, $rest];
    }

    /**
     * The fullest pot of the variant as it was before this sale: the most one line could take ("faqat 6 ta qoldi").
     */
    public function fullest(ProductVariant $variant): ?MenuBatch
    {
        return self::of($variant, $this->open)->sort(fn (MenuBatch $a, MenuBatch $b) => $b->left()->compareTo($a->left()))->first();
    }

    /**
     * What the lines take from each pot, in id order, with every variant the pot serves (BatchService::consume tells the
     * menus which of them are sold out now).
     *
     * @return list<array{batch: MenuBatch, quantity: Quantity, variants: Collection<int, ProductVariant>}>
     */
    public function needs(): array
    {
        ksort($this->needs);

        return array_values(array_map(fn (array $need) => ['variants' => $need['batch']->product_variant_id !== null
            ? $need['variants']->unique('id')->values()
            : ProductVariant::where('product_id', $need['batch']->product_id)->get(['id', 'product_id', 'name', 'unit', 'batch_consumption'])] + $need, $this->needs));
    }

    private function count(MenuBatch $batch, Quantity $quantity, ProductVariant $variant): void
    {
        $id = (int) $batch->id;
        $this->left[$id] = $this->left[$id]->minus($quantity);
        $this->needs[$id] ??= ['batch' => $batch, 'quantity' => Quantity::zero(), 'variants' => collect()];
        $this->needs[$id]['quantity'] = $this->needs[$id]['quantity']->plus($quantity);
        $this->needs[$id]['variants']->push($variant);
    }
}
