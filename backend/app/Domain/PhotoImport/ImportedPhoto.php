<?php

namespace App\Domain\PhotoImport;

use App\Domain\Ai\PhotoLine;
use App\Enums\MenuImportPhotoFailure;
use App\Enums\MenuImportPhotoStatus;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * One photo of an import, and one reading of it. A photo taken again or left out keeps its row (`left_at`): the rows count
 * what the import has asked the reader for, and `usage` what it cost.
 *
 * Cast attributes, declared because Larastan does not read casts from the casts() method:
 *
 * @property int $id
 * @property int $store_id
 * @property int $n the photo's place in the import, from 1
 * @property MenuImportPhotoStatus $status as stored; state() is what counts
 * @property MenuImportPhotoFailure|null $reason
 * @property string|null $path on the import's disk; null: the picture is deleted
 * @property int $width
 * @property int $height
 * @property array<string, int>|null $usage tokens
 * @property \Illuminate\Support\Carbon|null $started_at when a worker took it
 * @property \Illuminate\Support\Carbon|null $finished_at
 * @property \Illuminate\Support\Carbon|null $left_at replaced or left out
 * @property \Illuminate\Support\Carbon $created_at
 */
abstract class ImportedPhoto extends Model
{
    use BelongsToStore;

    protected $guarded = ['id'];

    /** Where the settings of this kind of import stand: "menu.photo" */
    abstract protected static function settings(): string;

    protected function casts(): array
    {
        return [
            'n' => 'integer',
            'status' => MenuImportPhotoStatus::class,
            'reason' => MenuImportPhotoFailure::class,
            'width' => 'integer',
            'height' => 'integer',
            'usage' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'left_at' => 'datetime',
        ];
    }

    /**
     * What a thing read off this photo is called in the API: the fourth of photo 118 is "118-4". The photo's own number, not
     * its place: another one taken in its place has other things on it, and an old page must not name them.
     */
    public static function key(int $photoId, int $index): string
    {
        return $photoId . '-' . ($index + 1);
    }

    /** Whether the photo, not begun, is given up; asked once in a photo's life in memory, so that one answer tells one thing */
    private ?bool $givenUp = null;

    /** A reading that began and never ended (its worker died), or that no worker will take, is a failed one. */
    public function state(): MenuImportPhotoStatus
    {
        return $this->isLost() ? MenuImportPhotoStatus::FAILED : $this->status;
    }

    public function failure(): ?MenuImportPhotoFailure
    {
        return $this->isLost() ? MenuImportPhotoFailure::UNAVAILABLE : $this->reason;
    }

    private function isLost(): bool
    {
        return $this->status === MenuImportPhotoStatus::READING && ($this->started_at !== null
            ? $this->started_at->lt(now()->subMinutes((int) config(static::settings() . '.stuck_minutes')))
            : $this->givenUp ??= $this->waitsInVain());
    }

    /** Its turn may take long while others are read; it will not come when none of the platform's photos has begun for some time. */
    private function waitsInVain(): bool
    {
        $still = now()->subMinutes((int) config(static::settings() . '.still_minutes'));
        if ($this->created_at->gte($still)) {
            return false;
        }

        return $this->created_at->lt(now()->subMinutes((int) config(static::settings() . '.queued_minutes'))) || !(PhotoLine::lastStart()?->gte($still) ?? false);
    }
}
