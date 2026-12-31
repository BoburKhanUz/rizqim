<?php

namespace App\Domain\StockPhoto;

use App\Domain\Ai\PictureQuestion;
use App\Features\Features;
use App\Models\Store;

/**
 * Whether entering a stock receipt from a photo works (docs/STOCK_PHOTO.md): the server's switch, a configured reader and
 * the store's flag `stock_photo`, all three. Everything is off by default.
 */
final class StockPhoto
{
    public const READER_CLAUDE = 'claude';

    public const READER_FAKE = 'fake';

    /** The server's part: switched on, with a reader that can be asked */
    public static function ready(): bool
    {
        return (bool) config('stock.photo.enabled') && self::problem() === null;
    }

    /** What the reader misses, for the console and app:check-production; null: nothing */
    public static function problem(): ?string
    {
        $reader = config('stock.photo.reader');
        if ($reader === self::READER_FAKE) {
            return app()->isProduction() ? 'STOCK_PHOTO_READER=fake is refused in production' : null;
        }
        if ($reader !== self::READER_CLAUDE) {
            return 'STOCK_PHOTO_READER is neither claude nor fake';
        }

        return PictureQuestion::problem();
    }

    public static function onFor(Store|int|null $store): bool
    {
        return $store !== null && self::ready() && Features::enabledFor(Features::STOCK_PHOTO, $store);
    }
}
