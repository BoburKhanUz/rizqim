<?php

namespace App\Jobs;

use App\Domain\Ai\Picture;
use App\Domain\Ai\PictureUnanswered;
use App\Domain\MenuPhoto\MenuImports;
use App\Domain\MenuPhoto\MenuPhoto;
use App\Domain\MenuPhoto\Printed\DishList;
use App\Domain\MenuPhoto\Reader\MenuReader;
use App\Enums\MenuImportPhotoFailure;
use App\Enums\MenuImportPhotoStatus;
use App\Models\Category;
use App\Models\MenuImport;
use App\Models\MenuImportPhoto;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads one photo of a menu import (docs/MENU_PHOTO.md) and stores its dishes, or why there are none. On the queue
 * of photos (config/queue.php): a reading takes up to four minutes, and nothing else may wait for it. Tried once: the reader
 * tries again itself, and the person can take the photo again. Switched off meanwhile, for the restaurant or for everybody:
 * the photo goes nowhere.
 *
 * The photo is claimed with one UPDATE, so it is read once however often the job comes; a photo replaced, left out or whose
 * import is closed meanwhile is neither read nor written. Queued jobs run without a bound store: every query names it.
 */
class ReadMenuPhoto implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    /** Below the worker's 300 s, above the reader's own limit (config menu.photo.timeout) */
    public int $timeout = 280;

    public bool $failOnTimeout = true;

    public function __construct(
        public int $photoId,
        public int $storeId,
    ) {
        $this->onConnection((string) config('queue.photos.connection'))->onQueue((string) config('queue.photos.queue'));
    }

    public function handle(): void
    {
        if (!MenuPhoto::onFor($this->storeId)) {
            if ($this->waiting()->exists()) {
                $this->finish(null, MenuImportPhotoFailure::UNAVAILABLE);
            }

            return;
        }
        if ($this->waiting()->update(['started_at' => now()]) !== 1) {
            return;
        }
        $photo = MenuImportPhoto::query()->where('store_id', $this->storeId)->findOrFail($this->photoId);
        $began = microtime(true);

        try {
            $jpeg = $photo->path === null ? null : MenuImports::disk()->get($photo->path);
            if ($jpeg === null) {
                throw new PictureUnanswered('The picture is not on the disk');
            }
            $categories = self::categories();
            $reading = app(MenuReader::class)->read(new Picture($jpeg, $photo->width, $photo->height), $categories);
            $dishes = DishList::of($reading, $categories);
            $this->finish($dishes, $dishes === null ? MenuImportPhotoFailure::UNREADABLE : null, $reading->usage);
            $this->log('Menu photo read', $began, $reading->usage, ['dishes' => count($dishes ?? [])]);
        } catch (PictureUnanswered $e) {
            $this->finish(null, MenuImportPhotoFailure::UNAVAILABLE, $e->usage);
            $this->log('Menu photo not read', $began, $e->usage, ['error' => $e->getMessage()], 'warning');
        }
    }

    /** Anything unforeseen, and the time being over. */
    public function failed(?Throwable $e): void
    {
        $this->finish(null, MenuImportPhotoFailure::UNAVAILABLE);
    }

    /**
     * The categories a dish can be put into, as the panel offers them (OwnerCatalogController::getCategories).
     *
     * @return array<int, string>
     */
    public static function categories(): array
    {
        return Category::query()->where('is_active', true)->whereDoesntHave('children')->orderBy('sort_order')->pluck('name', 'id')
            ->mapWithKeys(fn (mixed $name, int|string $id) => [(int) $id => (string) $name])->all();
    }

    /**
     * The photo while nobody has begun to read it. Past its time in the queue the person has been told that nobody could
     * (MenuImportPhoto::state()): then it is left alone.
     *
     * @return Builder<MenuImportPhoto>
     */
    private function waiting(): Builder
    {
        return $this->wanted()->whereNull('started_at')->where('created_at', '>=', now()->subMinutes((int) config('menu.photo.queued_minutes')));
    }

    /**
     * The photo while it is still to be read.
     *
     * @return Builder<MenuImportPhoto>
     */
    private function wanted(): Builder
    {
        return MenuImportPhoto::query()->whereKey($this->photoId)->where('store_id', $this->storeId)->where('status', MenuImportPhotoStatus::READING)
            ->whereNull('left_at')->whereIn('menu_import_id', MenuImport::query()->where('store_id', $this->storeId)->open()->select('id'));
    }

    /**
     * @param  list<array<string, mixed>>|null  $dishes
     * @param  array<string, int>  $usage
     */
    private function finish(?array $dishes, ?MenuImportPhotoFailure $reason, array $usage = []): void
    {
        $written = $this->wanted()->update([
            'status' => $reason === null ? MenuImportPhotoStatus::DONE : MenuImportPhotoStatus::FAILED,
            'reason' => $reason,
            'dishes' => $dishes === null ? null : json_encode($dishes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'finished_at' => now(),
        ]);
        if ($usage !== []) {
            // What was spent is kept whatever became of the photo meanwhile
            MenuImportPhoto::query()->whereKey($this->photoId)->where('store_id', $this->storeId)
                ->update(['usage' => json_encode($usage, JSON_THROW_ON_ERROR)] + ($written === 0 ? ['finished_at' => now()] : []));
        }
    }

    /**
     * Numbers alone: never a word of what stands on the photo.
     *
     * @param  array<string, int>  $usage
     * @param  array<string, mixed>  $more
     */
    private function log(string $message, float $began, array $usage, array $more, string $level = 'info'): void
    {
        Log::log($level, $message, ['store_id' => $this->storeId, 'photo_id' => $this->photoId, 'seconds' => round(microtime(true) - $began, 1)] + $usage + $more);
    }
}
