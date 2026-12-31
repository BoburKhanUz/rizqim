<?php

namespace App\Domain\MenuPhoto;

use App\Domain\Ai\Picture;
use App\Domain\MenuPhoto\Printed\ImportItems;
use App\Domain\MenuPhoto\Printed\NameKey;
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
use App\Support\Tenancy\TenantRls;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The life of a menu import (docs/MENU_PHOTO.md): photos in, each read by a job of its own (App\Jobs\ReadMenuPhoto), the
 * checked list into the menu. A store has one open import at most. Everything that changes one holds its row's lock.
 *
 * @phpstan-import-type Item from ImportItems
 * @phpstan-import-type OnMenu from ImportItems
 * @phpstan-type NewDish array{key: string, name: string, category_id: int, variants: list<array{name: string|null, unit: string, price: int}>}
 * @phpstan-type NewPrice array{variant_id: int, price: int, was: int}
 */
final class MenuImports
{
    public const PHOTOS_MAX = 8;

    /** The name a product form gives an only variant: what the till and the panel expect one to be called */
    public const ONLY_VARIANT = 'Standart';

    private const FOLDER = 'menu-imports';

    public function __construct(
        private readonly ProductWriter $products,
        private readonly AuditLogger $audit,
        private readonly IdempotencyService $idempotency,
    ) {}

    public static function disk(): Filesystem
    {
        return Storage::disk((string) config('menu.photo.disk'));
    }

    // --- Reading an import --------------------------------------------------------------------------------------------

    public function find(int $storeId, int $id): ?MenuImport
    {
        return MenuImport::query()->where('store_id', $storeId)->with('photos')->find($id);
    }

    public function open(int $storeId): ?MenuImport
    {
        return MenuImport::query()->where('store_id', $storeId)->open()->with('photos')->first();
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
            'photos' => array_values($import->photos->map(fn (MenuImportPhoto $photo) => [
                'n' => $photo->n,
                'status' => $photo->state(),
                'reason' => $photo->failure(),
                'dishes' => count($photo->dishes ?? []),
                'width' => $photo->width,
                'height' => $photo->height,
            ])->all()),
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
        return $photos === [] ? [] : ImportItems::of($photos, $this->menu($import->store_id));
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
     * Whether the store may start an import today. Asked before its pictures are unpacked, and again by start() under its lock.
     *
     * @throws MenuImportRefused
     */
    public function mayStart(int $storeId): void
    {
        $today = now('Asia/Tashkent')->startOfDay()->utc();
        $limit = (int) config('menu.photo.store_per_day');
        if (MenuImport::query()->where('store_id', $storeId)->where('created_at', '>=', $today)->count() >= $limit) {
            throw MenuImportRefused::storeLimit($limit);
        }
        // Every store's imports of the day: the number alone, never a row
        $all = TenantRls::asApp(fn () => DB::table('menu_imports')->where('created_at', '>=', $today)->count());
        if ($all >= (int) config('menu.photo.platform_per_day')) {
            throw MenuImportRefused::platformLimit();
        }
    }

    /**
     * Whether the photo in this place may be taken again; the photo. Asked before the new picture is unpacked, and again by
     * replacePhoto() under its lock.
     *
     * @throws MenuImportRefused
     */
    public function mayReplace(MenuImport $import, int $n): MenuImportPhoto
    {
        if ($import->closed !== null) {
            throw MenuImportRefused::closed();
        }
        $photo = $this->photo($import, $n);
        $limit = (int) config('menu.photo.readings_per_import');
        if ($import->readings()->count() >= $limit) {
            throw MenuImportRefused::readingLimit($limit);
        }

        return $photo;
    }

    /**
     * A new import; the open one, if any, is discarded.
     *
     * @param  non-empty-list<Picture>  $pictures
     *
     * @throws MenuImportRefused
     */
    public function start(int $storeId, array $pictures, Request $request): MenuImport
    {
        return $this->withFiles($storeId, $pictures, fn (array $paths) => DB::transaction(function () use ($storeId, $pictures, $paths, $request) {
            // One at a time on the whole platform: its day's limit is counted here, and a store has one open import
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['menu_imports']);
            $this->mayStart($storeId);
            $open = MenuImport::query()->where('store_id', $storeId)->open()->lockForUpdate()->first();
            if ($open !== null) {
                $this->close($open, MenuImportStatus::DISCARDED);
            }
            $import = MenuImport::create(['store_id' => $storeId]);
            foreach ($pictures as $i => $picture) {
                $this->addPhoto($import, $i + 1, $picture, $paths[$i]);
            }
            $this->idempotency->markApplied($request);

            return $import->load('photos');
        }));
    }

    /**
     * Another photo in the place of one, read anew.
     *
     * @throws MenuImportRefused
     */
    public function replacePhoto(MenuImport $import, int $n, Picture $picture): MenuImport
    {
        return $this->withFiles($import->store_id, [$picture], fn (array $paths) => DB::transaction(function () use ($import, $n, $picture, $paths) {
            $import = $this->lock($import);
            $this->leaveOut($this->mayReplace($import, $n));
            $this->addPhoto($import, $n, $picture, $paths[0]);

            return $import->load('photos');
        }));
    }

    /**
     * @throws MenuImportRefused
     */
    public function removePhoto(MenuImport $import, int $n): MenuImport
    {
        return DB::transaction(function () use ($import, $n) {
            $import = $this->lockOpen($import);
            $photo = $this->photo($import, $n);
            if ($import->photos()->count() < 2) {
                throw MenuImportRefused::lastPhoto();
            }
            $this->leaveOut($photo);

            return $import->load('photos');
        });
    }

    /** Throws the import away with its pictures. A second time: nothing more happens. */
    public function discard(MenuImport $import): MenuImport
    {
        return DB::transaction(function () use ($import) {
            $import = $this->lock($import);
            if ($import->closed === MenuImportStatus::APPLIED) {
                throw MenuImportRefused::closed();
            }
            if ($import->closed === null) {
                $this->close($import, MenuImportStatus::DISCARDED);
            }

            return $import->load('photos');
        });
    }

    /** The photo in this place now; its number was in the address, so a missing one is a 404. */
    public function photo(MenuImport $import, int $n): MenuImportPhoto
    {
        return $import->photos()->where('n', $n)->firstOrFail();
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
            $import = $this->lock($import);
            if ($import->closed === MenuImportStatus::APPLIED) {
                return ($import->result ?? ['created' => 0, 'repriced' => 0]) + ['already' => true];
            }
            if ($import->closed !== null) {
                throw MenuImportRefused::closed();
            }
            if ($import->status() === MenuImportStatus::READING) {
                throw MenuImportRefused::reading();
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
                $keys[ImportItems::key($photo->n, $index)] = true;
            }
        }

        return $keys;
    }

    // --- Shared -------------------------------------------------------------------------------------------------------

    private function lock(MenuImport $import): MenuImport
    {
        return MenuImport::query()->where('store_id', $import->store_id)->lockForUpdate()->findOrFail($import->id);
    }

    private function lockOpen(MenuImport $import): MenuImport
    {
        $import = $this->lock($import);

        return $import->closed === null ? $import : throw MenuImportRefused::closed();
    }

    private function addPhoto(MenuImport $import, int $n, Picture $picture, string $path): void
    {
        $photo = $import->readings()->create([
            'store_id' => $import->store_id, 'n' => $n, 'path' => $path, 'width' => $picture->width, 'height' => $picture->height,
            'status' => MenuImportPhotoStatus::READING,
        ]);
        $id = (int) $photo->id;
        $storeId = $import->store_id;
        // Without a queue nobody will read it: said at once, so the person can send it again. Never a failed request: the
        // import is saved by now
        DB::afterCommit(fn () => rescue(
            fn () => ReadMenuPhoto::dispatch($id, $storeId),
            fn () => (new ReadMenuPhoto($id, $storeId))->failed(null),
        ));
    }

    private function leaveOut(MenuImportPhoto $photo): void
    {
        $path = $photo->path;
        $photo->update(['left_at' => now(), 'path' => null]);
        self::deleteAfterCommit([$path]);
    }

    /**
     * @param  array{created: int, repriced: int}|null  $result
     */
    private function close(MenuImport $import, MenuImportStatus $how, ?array $result = null): void
    {
        $import->update(['closed' => $how, 'closed_at' => now(), 'result' => $result]);
        if ($how === MenuImportStatus::DISCARDED) {
            $paths = $import->readings()->whereNotNull('path')->pluck('path')->all();
            $import->readings()->whereNotNull('path')->update(['path' => null]);
            self::deleteAfterCommit($paths);
        }
    }

    /**
     * Writes the files, does the work, and takes the files away again when the work fails.
     *
     * @template T
     *
     * @param  list<Picture>  $pictures
     * @param  \Closure(list<string>): T  $work
     * @return T
     */
    private function withFiles(int $storeId, array $pictures, \Closure $work): mixed
    {
        $paths = [];
        try {
            foreach ($pictures as $picture) {
                $path = self::FOLDER . "/{$storeId}/" . Str::uuid() . '.jpg';
                $paths[] = $path;
                if (self::disk()->put($path, $picture->jpeg) !== true) {
                    throw new RuntimeException('The photo of the menu could not be stored.');
                }
            }

            return $work($paths);
        } catch (Throwable $e) {
            rescue(fn () => self::disk()->delete($paths));

            throw $e;
        }
    }

    /**
     * @param  array<array-key, mixed>  $paths
     */
    private static function deleteAfterCommit(array $paths): void
    {
        $paths = array_values(array_filter($paths, is_string(...)));
        if ($paths !== []) {
            // What cannot be deleted now the daily sweep finds
            DB::afterCommit(fn () => rescue(fn () => self::disk()->delete($paths)));
        }
    }

    /**
     * The daily sweep: pictures past their days, imports nobody finished, and files no photo names any more.
     *
     * @return array{pictures: int, imports: int, files: int}
     */
    public function sweep(): array
    {
        $before = now()->subDays((int) config('menu.photo.keep_days'));

        $imports = 0;
        MenuImport::query()->open()->where('created_at', '<', $before)->eachById(function (MenuImport $import) use (&$imports) {
            $this->discard($import);
            $imports++;
        });

        $pictures = 0;
        MenuImportPhoto::query()->whereNotNull('path')->where('created_at', '<', $before)->chunkById(200, function (Collection $photos) use (&$pictures) {
            self::disk()->delete($photos->pluck('path')->all());
            MenuImportPhoto::query()->whereIn('id', $photos->pluck('id'))->update(['path' => null]);
            $pictures += $photos->count();
        });

        // A crash between a file and its row leaves a file alone
        $files = 0;
        foreach (self::disk()->allFiles(self::FOLDER) as $path) {
            if (self::disk()->lastModified($path) < $before->getTimestamp()) {
                self::disk()->delete($path);
                $files++;
            }
        }

        return ['pictures' => $pictures, 'imports' => $imports, 'files' => $files];
    }
}
