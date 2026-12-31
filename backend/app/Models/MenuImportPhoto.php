<?php

namespace App\Models;

use App\Domain\Ai\PhotoLine;
use App\Enums\MenuImportPhotoFailure;
use App\Enums\MenuImportPhotoStatus;
use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One photo of a menu import, and one reading of it. A photo taken again or left out keeps its row (`left_at`): the rows
 * count what the import has asked the reader for, and `usage` what it cost.
 *
 * Cast attributes, declared because Larastan does not read casts from the casts() method:
 *
 * @property int $store_id
 * @property int $menu_import_id
 * @property int $n the photo's place in the import, from 1
 * @property MenuImportPhotoStatus $status as stored; state() is what counts
 * @property MenuImportPhotoFailure|null $reason
 * @property string|null $path on the disk `menu.photo.disk`; null: the picture is deleted
 * @property int $width
 * @property int $height
 * @property list<array<string, mixed>>|null $dishes as App\Domain\MenuPhoto\Printed\DishList gives them
 * @property array<string, int>|null $usage tokens
 * @property \Illuminate\Support\Carbon|null $started_at when a worker took it
 * @property \Illuminate\Support\Carbon|null $finished_at
 * @property \Illuminate\Support\Carbon|null $left_at replaced or left out
 * @property \Illuminate\Support\Carbon $created_at
 */
class MenuImportPhoto extends Model
{
    use BelongsToStore;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'n' => 'integer',
            'status' => MenuImportPhotoStatus::class,
            'reason' => MenuImportPhotoFailure::class,
            'width' => 'integer',
            'height' => 'integer',
            'dishes' => 'array',
            'usage' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'left_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<MenuImport, $this>
     */
    public function import(): BelongsTo
    {
        return $this->belongsTo(MenuImport::class, 'menu_import_id');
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
            ? $this->started_at->lt(now()->subMinutes((int) config('menu.photo.stuck_minutes')))
            : $this->givenUp ??= $this->waitsInVain());
    }

    /** Its turn may take long while others are read; it will not come when none of the platform's photos has begun for some time. */
    private function waitsInVain(): bool
    {
        $still = now()->subMinutes((int) config('menu.photo.still_minutes'));
        if ($this->created_at->gte($still)) {
            return false;
        }

        return $this->created_at->lt(now()->subMinutes((int) config('menu.photo.queued_minutes'))) || !(PhotoLine::lastStart()?->gte($still) ?? false);
    }
}
