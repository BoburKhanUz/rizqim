<?php

namespace App\Domain\MenuPhoto;

use App\Features\Features;
use App\Models\Store;

/**
 * Whether entering a menu from photos works (docs/MENU_PHOTO.md): the server's switch, a configured reader and the store's
 * flag `menu_photo`, all three. Everything is off by default.
 */
final class MenuPhoto
{
    public const READER_CLAUDE = 'claude';

    public const READER_FAKE = 'fake';

    /** The server's part: switched on, with a reader that can be asked */
    public static function ready(): bool
    {
        return (bool) config('menu.photo.enabled') && self::problem() === null;
    }

    /** What the reader misses, for the console and app:check-production; null: nothing */
    public static function problem(): ?string
    {
        $reader = config('menu.photo.reader');
        if ($reader === self::READER_FAKE) {
            return app()->isProduction() ? "MENU_PHOTO_READER=fake is refused in production" : null;
        }
        if ($reader !== self::READER_CLAUDE) {
            return 'MENU_PHOTO_READER is neither claude nor fake';
        }
        $missing = array_keys(array_filter(['MENU_PHOTO_API_KEY' => blank(config('menu.photo.api_key')), 'MENU_PHOTO_MODEL' => blank(config('menu.photo.model'))]));

        return $missing === [] ? null : implode(' and ', $missing) . ' not set';
    }

    public static function onFor(Store|int|null $store): bool
    {
        return $store !== null && self::ready() && Features::enabledFor(Features::MENU_PHOTO, $store);
    }
}
