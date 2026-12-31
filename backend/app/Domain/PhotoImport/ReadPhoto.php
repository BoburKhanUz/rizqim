<?php

namespace App\Domain\PhotoImport;

use App\Domain\Ai\Picture;
use App\Domain\Ai\PictureAnswer;
use App\Domain\Ai\PictureUnanswered;
use App\Enums\MenuImportPhotoFailure;
use App\Enums\MenuImportPhotoStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads one photo of an import and stores what stands on it, or why there is nothing. On the queue of photos
 * (config/queue.php): a reading takes up to four minutes, and nothing else may wait for it. Tried once: the reader tries
 * again itself, and the person can take the photo again.
 *
 * The photo is claimed with one UPDATE, so it is read once however often the job comes; a photo replaced, left out or whose
 * import is closed meanwhile is neither read nor written. Queued jobs run without a bound store: every query names it.
 */
abstract class ReadPhoto implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    /** Below the worker's 300 s, above the reader's own limit (config *.photo.timeout) */
    public int $timeout = 280;

    public bool $failOnTimeout = true;

    public function __construct(
        public int $photoId,
        public int $storeId,
    ) {
        $this->onConnection((string) config('queue.photos.connection'))->onQueue((string) config('queue.photos.queue'));
    }

    /** Whether the store may still use this: what was switched off while the photo waited is not sent anywhere */
    abstract protected function isOn(): bool;

    /**
     * Asks the reader.
     *
     * @throws PictureUnanswered
     */
    abstract protected function read(Picture $picture): PictureAnswer;

    /**
     * What was read, checked and cut to what is stored; null: nothing can be read on the photo.
     *
     * @return array<array-key, mixed>|null
     */
    abstract protected function checked(PictureAnswer $answer): ?array;

    /** @return class-string<PhotoImports<covariant PhotoImport>> */
    abstract protected static function imports(): string;

    /** @return Builder<covariant ImportedPhoto> */
    abstract protected static function photos(): Builder;

    /** @return Builder<covariant PhotoImport> */
    abstract protected static function openImports(): Builder;

    /** The photo's column that names its import */
    abstract protected static function importKey(): string;

    /** The photo's column that keeps what was read */
    abstract protected static function contents(): string;

    /** "Menu photo": how the log calls it */
    abstract protected static function called(): string;

    /**
     * How many things were read, for the log.
     *
     * @param  array<array-key, mixed>|null  $checked
     * @return array<string, int>
     */
    abstract protected static function count(?array $checked): array;

    public function handle(): void
    {
        if (!$this->isOn()) {
            if ($this->waiting()->exists()) {
                $this->finish(null, MenuImportPhotoFailure::UNAVAILABLE);
            }

            return;
        }
        if ($this->waiting()->update(['started_at' => now()]) !== 1) {
            return;
        }
        $photo = static::photos()->where('store_id', $this->storeId)->findOrFail($this->photoId);
        $began = microtime(true);

        try {
            $jpeg = $photo->path === null ? null : (static::imports())::disk()->get($photo->path);
            if ($jpeg === null) {
                throw new PictureUnanswered('The picture is not on the disk');
            }
            $answer = $this->read(new Picture($jpeg, $photo->width, $photo->height));
            $checked = $this->checked($answer);
            $this->finish($checked, $checked === null ? MenuImportPhotoFailure::UNREADABLE : null, $answer->usage);
            $this->log(static::called() . ' read', $began, $answer->usage, static::count($checked));
        } catch (PictureUnanswered $e) {
            $this->finish(null, MenuImportPhotoFailure::UNAVAILABLE, $e->usage);
            $this->log(static::called() . ' not read', $began, $e->usage, ['error' => $e->getMessage()], 'warning');
        }
    }

    /** Anything unforeseen, and the time being over. */
    public function failed(?Throwable $e): void
    {
        $this->finish(null, MenuImportPhotoFailure::UNAVAILABLE);
    }

    /**
     * The photo while nobody has begun to read it. Past its time in the queue the person has been told that nobody could
     * (ImportedPhoto::state()): then it is left alone.
     *
     * @return Builder<covariant ImportedPhoto>
     */
    private function waiting(): Builder
    {
        return $this->wanted()->whereNull('started_at')->where('created_at', '>=', static::photos()->getModel()::queuedSince());
    }

    /**
     * The photo while it is still to be read.
     *
     * @return Builder<covariant ImportedPhoto>
     */
    private function wanted(): Builder
    {
        return static::photos()->whereKey($this->photoId)->where('store_id', $this->storeId)->where('status', MenuImportPhotoStatus::READING)
            ->whereNull('left_at')->whereIn(static::importKey(), static::openImports()->where('store_id', $this->storeId)->select('id'));
    }

    /**
     * @param  array<array-key, mixed>|null  $checked
     * @param  array<string, int>  $usage
     */
    private function finish(?array $checked, ?MenuImportPhotoFailure $reason, array $usage = []): void
    {
        $written = $this->wanted()->update([
            'status' => $reason === null ? MenuImportPhotoStatus::DONE : MenuImportPhotoStatus::FAILED,
            'reason' => $reason,
            static::contents() => $checked === null ? null : json_encode($checked, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'finished_at' => now(),
        ]);
        if ($usage !== []) {
            // What was spent is kept whatever became of the photo meanwhile
            static::photos()->whereKey($this->photoId)->where('store_id', $this->storeId)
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
