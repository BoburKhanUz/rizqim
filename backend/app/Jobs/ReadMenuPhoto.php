<?php

namespace App\Jobs;

use App\Domain\Ai\Picture;
use App\Domain\Ai\PictureAnswer;
use App\Domain\MenuPhoto\MenuImports;
use App\Domain\MenuPhoto\MenuPhoto;
use App\Domain\MenuPhoto\Printed\DishList;
use App\Domain\MenuPhoto\Reader\MenuReader;
use App\Domain\PhotoImport\ReadPhoto;
use App\Models\Category;
use App\Models\MenuImport;
use App\Models\MenuImportPhoto;
use Illuminate\Database\Eloquent\Builder;

/** Reads the dishes off one photo of a menu import (docs/MENU_PHOTO.md). */
class ReadMenuPhoto extends ReadPhoto
{
    /** @var array<int, string> the categories the reader was given */
    private array $offered = [];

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

    protected function isOn(): bool
    {
        return MenuPhoto::onFor($this->storeId);
    }

    protected function read(Picture $picture): PictureAnswer
    {
        return app(MenuReader::class)->read($picture, $this->offered = self::categories());
    }

    protected function checked(PictureAnswer $answer): ?array
    {
        return DishList::of($answer, $this->offered);
    }

    protected static function imports(): string
    {
        return MenuImports::class;
    }

    protected static function photos(): Builder
    {
        return MenuImportPhoto::query();
    }

    protected static function openImports(): Builder
    {
        return MenuImport::query()->open();
    }

    protected static function importKey(): string
    {
        return 'menu_import_id';
    }

    protected static function contents(): string
    {
        return 'dishes';
    }

    protected static function called(): string
    {
        return 'Menu photo';
    }

    protected static function count(?array $checked): array
    {
        return ['dishes' => count($checked ?? [])];
    }
}
