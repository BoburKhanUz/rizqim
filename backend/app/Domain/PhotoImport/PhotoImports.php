<?php

namespace App\Domain\PhotoImport;

use App\Domain\Ai\Picture;
use App\Enums\MenuImportPhotoStatus;
use App\Enums\MenuImportStatus;
use App\Services\Idempotency\IdempotencyService;
use App\Support\Tenancy\TenantRls;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The life every import of photos has, whatever is read from them (docs/MENU_PHOTO.md, docs/STOCK_PHOTO.md): photos in,
 * each read by a job of its own (ReadPhoto), one taken again or left out, the import thrown away, the limits, the pictures
 * deleted when their days are over. What is read, and what applying it does, is each kind's own.
 *
 * Everything that changes an import holds its row's lock.
 *
 * @template TImport of PhotoImport
 */
abstract class PhotoImports
{
    public function __construct(protected readonly IdempotencyService $idempotency) {}

    // --- What each kind says ------------------------------------------------------------------------------------------

    /** Where its settings stand: "menu.photo" (enabled, disk, keep_days and the limits) */
    abstract protected static function settings(): string;

    /** Its folder on that disk */
    abstract protected static function folder(): string;

    /** @return class-string<TImport> */
    abstract protected static function imports(): string;

    /** @return class-string<ImportedPhoto> */
    abstract protected static function photos(): string;

    /** @return class-string<ImportRefused> */
    abstract protected static function refused(): string;

    abstract protected function reading(int $photoId, int $storeId): ReadPhoto;

    // --- Reading an import --------------------------------------------------------------------------------------------

    public static function disk(): Filesystem
    {
        return Storage::disk((string) config(static::settings() . '.disk'));
    }

    /**
     * @return TImport|null
     */
    public function find(int $storeId, int $id): ?PhotoImport
    {
        return $this->ofStore($storeId)->with('photos')->find($id);
    }

    /** The photo in this place now; its number was in the address, so a missing one is a 404. */
    public function photo(PhotoImport $import, int $n): ImportedPhoto
    {
        return $import->photos()->where('n', $n)->firstOrFail();
    }

    /**
     * The photos as the API shows them; $count: how many things stand on one.
     *
     * @param  \Closure(ImportedPhoto): array<string, int>  $count
     * @return list<array<string, mixed>>
     */
    protected static function presentPhotos(PhotoImport $import, \Closure $count): array
    {
        return array_values($import->photos->map(fn (ImportedPhoto $photo) => [
            'n' => $photo->n,
            'status' => $photo->state(),
            'reason' => $photo->failure(),
        ] + $count($photo) + [
            'width' => $photo->width,
            'height' => $photo->height,
        ])->all());
    }

    // --- Photos -------------------------------------------------------------------------------------------------------

    /**
     * Whether the store may start an import today. Asked before its pictures are unpacked, and again by begin() under its lock.
     *
     * @throws ImportRefused
     */
    public function mayStart(int $storeId): void
    {
        $today = now('Asia/Tashkent')->startOfDay()->utc();
        $limit = (int) config(static::settings() . '.store_per_day');
        if ($this->ofStore($storeId)->where('created_at', '>=', $today)->count() >= $limit) {
            throw (static::refused())::storeLimit($limit);
        }
        // Every store's imports of the day: the number alone, never a row
        $all = TenantRls::asApp(fn () => DB::table(self::table())->where('created_at', '>=', $today)->count());
        if ($all >= (int) config(static::settings() . '.platform_per_day')) {
            throw (static::refused())::platformLimit();
        }
    }

    /**
     * Whether the photo in this place may be taken again; the photo. Asked before the new picture is unpacked, and again by
     * replacePhoto() under its lock.
     *
     * @param  TImport  $import
     *
     * @throws ImportRefused
     */
    public function mayReplace(PhotoImport $import, int $n): ImportedPhoto
    {
        if ($import->closed !== null) {
            throw (static::refused())::closed();
        }
        $photo = $this->photo($import, $n);
        $limit = (int) config(static::settings() . '.readings_per_import');
        if ($import->readings()->count() >= $limit) {
            throw (static::refused())::readingLimit($limit);
        }

        return $photo;
    }

    /**
     * A new import; the open one in its place, if any, is discarded.
     *
     * @param  array<string, mixed>  $row  its own columns
     * @param  Builder<TImport>  $place  where one open import may be: the store's, the branch's
     * @param  non-empty-list<Picture>  $pictures
     * @param  (\Closure(TImport): void)|null  $mayDiscard  throws when the open one is not to be thrown away
     * @return TImport
     *
     * @throws ImportRefused
     */
    protected function begin(int $storeId, array $row, Builder $place, array $pictures, Request $request, ?\Closure $mayDiscard = null): PhotoImport
    {
        return $this->withFiles($storeId, $pictures, fn (array $paths) => DB::transaction(function () use ($storeId, $row, $place, $pictures, $paths, $request, $mayDiscard) {
            // One at a time on the whole platform: its day's limit is counted here, and a place has one open import
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [self::table()]);
            $this->mayStart($storeId);
            $open = $place->open()->lockForUpdate()->first();
            if ($open !== null) {
                $mayDiscard?->__invoke($open);
                $this->close($open, MenuImportStatus::DISCARDED);
            }
            $import = (static::imports())::query()->create(['store_id' => $storeId] + $row);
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
     * @param  TImport  $import
     * @return TImport
     *
     * @throws ImportRefused
     */
    public function replacePhoto(PhotoImport $import, int $n, Picture $picture): PhotoImport
    {
        return $this->withFiles($import->store_id, [$picture], fn (array $paths) => DB::transaction(function () use ($import, $n, $picture, $paths) {
            $import = $this->lock($import);
            $this->leaveOut($this->mayReplace($import, $n));
            $this->addPhoto($import, $n, $picture, $paths[0]);

            return $import->load('photos');
        }));
    }

    /**
     * @param  TImport  $import
     * @return TImport
     *
     * @throws ImportRefused
     */
    public function removePhoto(PhotoImport $import, int $n): PhotoImport
    {
        return DB::transaction(function () use ($import, $n) {
            $import = $this->lockOpen($import);
            $photo = $this->photo($import, $n);
            if ($import->photos()->count() < 2) {
                throw (static::refused())::lastPhoto();
            }
            $this->leaveOut($photo);

            return $import->load('photos');
        });
    }

    /**
     * Throws the import away with its pictures. A second time: nothing more happens.
     *
     * @param  TImport  $import
     * @return TImport
     */
    public function discard(PhotoImport $import): PhotoImport
    {
        return DB::transaction(function () use ($import) {
            $import = $this->lock($import);
            if ($import->closed === MenuImportStatus::APPLIED) {
                throw (static::refused())::closed();
            }
            if ($import->closed === null) {
                $this->close($import, MenuImportStatus::DISCARDED);
            }

            return $import->load('photos');
        });
    }

    // --- For applying it ----------------------------------------------------------------------------------------------

    /**
     * The import locked and ready to be applied; one that is applied already comes back as it is.
     *
     * @param  TImport  $import
     * @return TImport
     *
     * @throws ImportRefused
     */
    protected function lockForApply(PhotoImport $import): PhotoImport
    {
        $import = $this->lock($import);
        if ($import->closed === MenuImportStatus::DISCARDED) {
            throw (static::refused())::closed();
        }
        if ($import->status() === MenuImportStatus::READING) {
            throw (static::refused())::reading();
        }

        return $import;
    }

    /**
     * @param  array<string, mixed>|null  $result
     * @param  array<string, mixed>  $more  columns of its own
     */
    protected function close(PhotoImport $import, MenuImportStatus $how, ?array $result = null, array $more = []): void
    {
        $import->update(['closed' => $how, 'closed_at' => now(), 'result' => $result] + $more);
        if ($how === MenuImportStatus::DISCARDED) {
            $paths = $import->readings()->whereNotNull('path')->pluck('path')->all();
            $import->readings()->whereNotNull('path')->update(['path' => null]);
            self::deleteAfterCommit($paths);
        }
    }

    // --- Shared -------------------------------------------------------------------------------------------------------

    /**
     * @return Builder<TImport>
     */
    protected function ofStore(int $storeId): Builder
    {
        return (static::imports())::query()->where('store_id', $storeId);
    }

    private static function table(): string
    {
        $model = static::imports();

        return (new $model)->getTable();
    }

    /**
     * @param  TImport  $import
     * @return TImport
     */
    private function lock(PhotoImport $import): PhotoImport
    {
        return $this->ofStore($import->store_id)->lockForUpdate()->findOrFail($import->id);
    }

    /**
     * @param  TImport  $import
     * @return TImport
     */
    private function lockOpen(PhotoImport $import): PhotoImport
    {
        $import = $this->lock($import);

        return $import->closed === null ? $import : throw (static::refused())::closed();
    }

    private function addPhoto(PhotoImport $import, int $n, Picture $picture, string $path): void
    {
        $photo = $import->readings()->create([
            'store_id' => $import->store_id, 'n' => $n, 'path' => $path, 'width' => $picture->width, 'height' => $picture->height,
            'status' => MenuImportPhotoStatus::READING,
        ] + $this->photoRow($import, $picture, $n));
        $job = $this->reading((int) $photo->id, $import->store_id);
        // Without a queue nobody will read it: said at once, so the person can send it again. Never a failed request: the
        // import is saved by now
        DB::afterCommit(fn () => rescue(fn () => dispatch($job), fn () => $job->failed(null)));
    }

    /**
     * Columns of a photo that only this kind has; called under the import's lock, before the photo is in it.
     *
     * @param  TImport  $import
     * @return array<string, mixed>
     */
    protected function photoRow(PhotoImport $import, Picture $picture, int $n): array
    {
        return [];
    }

    private function leaveOut(ImportedPhoto $photo): void
    {
        $path = $photo->path;
        $photo->update(['left_at' => now(), 'path' => null]);
        self::deleteAfterCommit([$path]);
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
                $path = static::folder() . "/{$storeId}/" . Str::uuid() . '.jpg';
                $paths[] = $path;
                if (static::disk()->put($path, $picture->jpeg) !== true) {
                    throw new RuntimeException('The photo could not be stored.');
                }
            }

            return $work($paths);
        } catch (Throwable $e) {
            rescue(fn () => static::disk()->delete($paths));

            throw $e;
        }
    }

    /**
     * @param  array<array-key, mixed>  $paths
     */
    protected static function deleteAfterCommit(array $paths): void
    {
        $paths = array_values(array_filter($paths, is_string(...)));
        if ($paths !== []) {
            // What cannot be deleted now the daily sweep finds
            DB::afterCommit(fn () => rescue(fn () => static::disk()->delete($paths)));
        }
    }

    /**
     * The daily sweep: pictures past their days, imports nobody finished, and files no photo names any more.
     *
     * @return array{pictures: int, imports: int, files: int}
     */
    public function sweep(): array
    {
        $before = now()->subDays((int) config(static::settings() . '.keep_days'));

        $imports = 0;
        (static::imports())::query()->open()->where('created_at', '<', $before)->eachById(function (PhotoImport $import) use (&$imports) {
            $this->discard($import);
            $imports++;
        });

        $pictures = 0;
        (static::photos())::query()->whereNotNull('path')->where('created_at', '<', $before)->chunkById(200, function (Collection $photos) use (&$pictures) {
            static::disk()->delete($photos->pluck('path')->all());
            (static::photos())::query()->whereIn('id', $photos->pluck('id'))->update(['path' => null]);
            $pictures += $photos->count();
        });

        // A crash between a file and its row leaves a file alone
        $files = 0;
        foreach (static::disk()->allFiles(static::folder()) as $path) {
            if (static::disk()->lastModified($path) < $before->getTimestamp()) {
                static::disk()->delete($path);
                $files++;
            }
        }

        return ['pictures' => $pictures, 'imports' => $imports, 'files' => $files];
    }
}
