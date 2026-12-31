<?php

namespace App\Services\Catalog;

use App\Enums\MenuUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Quantity;
use Illuminate\Support\Str;

/**
 * How a product and its variants are written, whoever asks: the product form (OwnerCatalogController) and a menu entered
 * from photos (App\Domain\MenuPhoto\MenuImports). The rows are validated by the caller; every write belongs to the caller's
 * transaction.
 */
class ProductWriter
{
    public function __construct(private readonly StockLocks $locks) {}

    /**
     * A new product with its variants.
     *
     * @param  array<string, mixed>  $fields  validated: name, category_id and optionally description, is_active, batch_tracked, quick_add, sort_order
     * @param  list<array<string, mixed>>  $variants  as the form sends them
     * @param  array<string, mixed>  $fiscal  columns of its receipt line
     * @param  array{path: string, disk: string}|null  $image
     */
    public function create(int $storeId, array $fields, array $variants, array $fiscal = [], ?array $image = null): Product
    {
        $product = Product::create([
            'store_id' => $storeId,
            'category_id' => $fields['category_id'],
            'name' => $fields['name'],
            // Letters like щ grow in Latin: cut, so that the random end fits into the column's 255
            'slug' => substr(Str::slug($fields['name']), 0, 248) . '-' . Str::random(6),
            'description' => $fields['description'] ?? null,
            'status' => (isset($fields['is_active']) && $fields['is_active']) ? 'active' : 'inactive',
            'image' => $image['path'] ?? null,
            'image_disk' => $image['disk'] ?? null,
            'uuid' => Str::uuid(),
            'type' => 'physical',
            'has_variants' => true,
            'batch_tracked' => (bool) ($fields['batch_tracked'] ?? false),
            'quick_add' => (bool) ($fields['quick_add'] ?? false), // P3-26
        ] + (isset($fields['sort_order']) ? ['sort_order' => (int) $fields['sort_order']] : [])
            + $fiscal); // P3-11
        app(MenuImageService::class)->queueThumbnails($product);

        foreach ($variants as $row) {
            $this->createVariant($product, $row);
        }

        return $product;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function createVariant(Product $product, array $row): ProductVariant
    {
        return ProductVariant::create([
            'product_id' => $product->id,
            'name' => $row['name'],
            'price' => $row['price'],
            'stock' => $this->initialStock($row),
            'is_active' => true,
        ] + $this->variantUnitFields($row));
    }

    /**
     * Review M2: variants about to be changed, locked first in id order (StockLocks), as a sale locks them, so changing
     * several cannot deadlock with a till sale of two of them.
     *
     * @param  list<int>  $variantIds
     */
    public function lockVariants(array $variantIds): void
    {
        $this->locks->lock(null, [], $variantIds);
    }

    /**
     * P2-30: the stock a variants row asks for: its `stock` when given (0–1 000 000, up to 3 decimals for kg/l), else
     * null: the variant is not under stock control and is never refused for lack of stock (the stop-list and the kazan
     * close a dish). It used to be a hidden 999 that every sale counted down and nothing could refill.
     *
     * @param  array<string, mixed>  $row
     */
    public function initialStock(array $row): ?string
    {
        return isset($row['stock']) && $row['stock'] !== '' ? Quantity::of($row['stock'])->toString() : null;
    }

    /**
     * The sale-unit columns of a variants row; $onlyGiven: a field left out is not touched.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function variantUnitFields(array $row, bool $onlyGiven = false): array
    {
        $fields = [];
        foreach (['unit', 'quantity_step', 'min_quantity', 'batch_consumption', 'unit_label'] as $field) {
            if (!$onlyGiven || array_key_exists($field, $row)) {
                $fields[$field] = $row[$field] ?? null;
            }
        }
        // P3-11: an empty receipt unit label goes back to the unit's own ("dona", "kg")
        if (array_key_exists('unit_label', $fields)) {
            $fields['unit_label'] = is_string($fields['unit_label']) && trim($fields['unit_label']) !== '' ? trim($fields['unit_label']) : null;
        }

        $fields = array_filter($fields, fn ($value, $field) => $value !== null || in_array($field, ['quantity_step', 'min_quantity', 'unit_label'], true), ARRAY_FILTER_USE_BOTH);
        if (($fields['unit'] ?? null) === MenuUnit::PIECE->value) {
            $fields['quantity_step'] = null;
            $fields['min_quantity'] = null;
        }

        return $fields;
    }
}
