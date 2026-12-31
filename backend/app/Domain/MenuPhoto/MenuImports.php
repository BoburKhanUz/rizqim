<?php

namespace App\Domain\MenuPhoto;

use App\Domain\Ai\Picture;
use App\Domain\MenuPhoto\Printed\ImportItems;
use App\Domain\PhotoImport\ImportedPhoto;
use App\Domain\PhotoImport\NameKey;
use App\Domain\PhotoImport\PhotoImports;
use App\Domain\PhotoImport\ReadPhoto;
use App\Enums\MenuImportPhotoStatus;
use App\Enums\MenuImportStatus;
use App\Jobs\ReadMenuPhoto;
use App\Models\MenuImport;
use App\Models\MenuImportPhoto;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Audit\AuditLogger;
use App\Services\Catalog\ProductWriter;
use App\Services\Idempotency\IdempotencyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * An import of a menu from photos (docs/MENU_PHOTO.md): what is shown of it, and the checked list into the menu. The life of
 * its photos is PhotoImports'. A store has one open import at most.
 *
 * @extends PhotoImports<MenuImport>
 *
 * @phpstan-import-type Item from ImportItems
 * @phpstan-import-type OnMenu from ImportItems
 * @phpstan-type NewDish array{key: string, name: string, category_id: int, variants: list<array{name: string|null, unit: string, price: int}>}
 * @phpstan-type NewPrice array{variant_id: int, price: int, was: int}
 */
final class MenuImports extends PhotoImports
{
    public const PHOTOS_MAX = 8;

    /** The name a product form gives an only variant: what the till and the panel expect one to be called */
    public const ONLY_VARIANT = 'Standart';

    public function __construct(
        private readonly ProductWriter $products,
        private readonly AuditLogger $audit,
        IdempotencyService $idempotency,
    ) {
        parent::__construct($idempotency);
    }

    protected static function settings(): string
    {
        return 'menu.photo';
    }

    protected static function folder(): string
    {
        return 'menu-imports';
    }

    protected static function imports(): string
    {
        return MenuImport::class;
    }

    protected static function photos(): string
    {
        return MenuImportPhoto::class;
    }

    protected static function refused(): string
    {
        return MenuImportRefused::class;
    }

    protected function reading(int $photoId, int $storeId): ReadPhoto
    {
        return new ReadMenuPhoto($photoId, $storeId);
    }

    // --- Reading an import --------------------------------------------------------------------------------------------

    public function open(int $storeId): ?MenuImport
    {
        return $this->ofStore($storeId)->open()->with('photos')->first();
    }

    /**
     * As the API shows it. A closed import shows no dishes: they are on the menu, or thrown away.
     *
     * @return array{id: int, status: MenuImportStatus, created_at: string, photos: list<array<string, mixed>>, items: list<Item>, result: array{created: int, repriced: int}|null}
     */
    public function present(MenuImport $import): array
    {
        return [
            'id' => $import->id,
            'status' => $import->status(),
            'created_at' => $import->created_at->toIso8601String(),
            'photos' => self::presentPhotos($import, fn (ImportedPhoto $photo) => ['dishes' => $photo instanceof MenuImportPhoto ? count($photo->dishes ?? []) : 0]),
            'items' => $import->closed === null ? $this->items($import) : [],
            'result' => $import->result,
        ];
    }

    /**
     * @return list<Item>
     */
    private function items(MenuImport $import): array
    {
        $photos = [];
        foreach ($import->photos as $photo) {
            if ($photo->state() === MenuImportPhotoStatus::DONE && $photo->dishes !== null) {
                $photos[$photo->n] = $photo->dishes;
            }
        }

        /** @var array<int, list<array{name: string, heading: string, category_id: int|null, box: array{x: float, y: float, w: float, h: float}|null, variants: list<array{name: string|null, unit: string, price: int|null, reason: string|null, options: list<int>}>}>> $photos */
        return $photos === [] ? [] : ImportItems::of($photos, $this->menu($import->store_id), $import->photos->pluck('id', 'n')->all());
    }

    /**
     * The store's dishes by name; of two with one name the one on sale, then the older.
     *
     * @return array<string, OnMenu>
     */
    private function menu(int $storeId): array
    {
        $menu = [];
        $products = Product::query()->where('store_id', $storeId)->with('variants:id,product_id,name,unit,price')
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")->orderBy('id')->get(['id', 'name']);
        foreach ($products as $product) {
            $menu[NameKey::of((string) $product->name)] ??= [
                'product_id' => $product->id,
                'variants' => array_values($product->variants->map(fn (ProductVariant $variant) => [
                    'id' => $variant->id, 'name' => $variant->name, 'unit' => $variant->unit->value, 'price' => self::som($variant),
                ])->all()),
            ];
        }

        return $menu;
    }

    /** A price in whole so'm: one kept with tiyin from old times is shown, and compared, without them. */
    private static function som(ProductVariant $variant): int
    {
        return (int) $variant->price;
    }

    // --- Photos -------------------------------------------------------------------------------------------------------

    /**
     * A new import; the open one, if any, is discarded.
     *
     * @param  non-empty-list<Picture>  $pictures
     *
     * @throws MenuImportRefused
     */
    public function start(int $storeId, array $pictures, Request $request): MenuImport
    {
        return $this->begin($storeId, [], $this->ofStore($storeId), $pictures, $request);
    }

    // --- Into the menu ------------------------------------------------------------------------------------------------

    /**
     * The dishes the person kept become products and the prices they chose take effect: all of it or nothing. A second time
     * the first one's result, whatever is sent, and `already`.
     *
     * @param  list<NewDish>  $dishes
     * @param  list<NewPrice>  $prices
     * @return array{created: int, repriced: int, already: bool}
     *
     * @throws MenuImportRefused
     */
    public function apply(MenuImport $import, array $dishes, array $prices): array
    {
        return DB::transaction(function () use ($import, $dishes, $prices) {
            $import = $this->lockForApply($import);
            if ($import->closed === MenuImportStatus::APPLIED) {
                return ($import->result ?? ['created' => 0, 'repriced' => 0]) + ['already' => true];
            }

            $changes = $this->changePrices($import->store_id, $prices);
            foreach ($dishes as $dish) {
                $this->products->create($import->store_id, ['name' => $dish['name'], 'category_id' => $dish['category_id'], 'is_active' => true],
                    array_map(fn (array $variant) => ['name' => $variant['name'] ?? self::ONLY_VARIANT] + $variant, $dish['variants']));
            }

            $result = ['created' => count($dishes), 'repriced' => count($changes)];
            $this->close($import, MenuImportStatus::APPLIED, $result);
            $this->audit->record('menu_import.applied', $import, after: $result, meta: $changes === [] ? [] : ['prices' => $changes]);

            return $result + ['already' => false];
        });
    }

    /**
     * As the product form changes a price (OwnerCatalogController::updateProduct): the same lock, the same write.
     *
     * @param  list<NewPrice>  $prices
     * @return list<array{variant_id: int, was: int, price: int}>
     */
    private function changePrices(int $storeId, array $prices): array
    {
        if ($prices === []) {
            return [];
        }
        $ids = array_column($prices, 'variant_id');
        $this->products->lockVariants($ids);
        $variants = ProductVariant::query()->whereIn('id', $ids)->whereRelation('product', 'store_id', $storeId)->get()->keyBy('id');

        $moved = [];
        foreach ($prices as $row) {
            $variant = $variants->get($row['variant_id']);
            if ($variant instanceof ProductVariant && self::som($variant) !== $row['was']) {
                $moved[] = ['variant_id' => $variant->id, 'price' => self::som($variant)];
            }
        }
        if ($moved !== []) {
            throw MenuImportRefused::priceChanged($moved);
        }

        $changes = [];
        foreach ($prices as $row) {
            $variant = $variants->get($row['variant_id']);
            if (!$variant instanceof ProductVariant) {
                throw new RuntimeException("Variant {$row['variant_id']} went away while the import was being applied."); // validated a moment ago
            }
            if ($row['price'] !== $row['was']) {
                $variant->update(['price' => $row['price']]);
                $changes[] = $row;
            }
        }

        return $changes;
    }

    /**
     * Every key an item of this import can have, dropped twins too.
     *
     * @return array<string, true>
     */
    public function keys(MenuImport $import): array
    {
        $keys = [];
        foreach ($import->photos as $photo) {
            foreach (array_keys($photo->dishes ?? []) as $index) {
                $keys[ImportedPhoto::key($photo->id, $index)] = true;
            }
        }

        return $keys;
    }
}
