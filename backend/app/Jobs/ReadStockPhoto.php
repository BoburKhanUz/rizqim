<?php

namespace App\Jobs;

use App\Domain\Ai\Picture;
use App\Domain\Ai\PictureAnswer;
use App\Domain\PhotoImport\ReadPhoto;
use App\Domain\StockPhoto\Printed\Paper;
use App\Domain\StockPhoto\Reader\StockReader;
use App\Domain\StockPhoto\StockImports;
use App\Domain\StockPhoto\StockPhoto;
use App\Domain\StockPhoto\StoreGoods;
use App\Models\StockImport;
use App\Models\StockImportPhoto;
use Illuminate\Database\Eloquent\Builder;

/** Reads the lines off one photo of a supplier's paper (docs/STOCK_PHOTO.md). */
class ReadStockPhoto extends ReadPhoto
{
    /** @var array<int, string> the ingredients the reader was given */
    private array $offered = [];

    protected function isOn(): bool
    {
        return StockPhoto::onFor($this->storeId);
    }

    protected function read(Picture $picture): PictureAnswer
    {
        return app(StockReader::class)->read($picture, $this->offered = StoreGoods::offered($this->storeId));
    }

    protected function checked(PictureAnswer $answer): ?array
    {
        return Paper::of($answer, $this->offered);
    }

    protected static function imports(): string
    {
        return StockImports::class;
    }

    protected static function photos(): Builder
    {
        return StockImportPhoto::query();
    }

    protected static function openImports(): Builder
    {
        return StockImport::query()->open();
    }

    protected static function importKey(): string
    {
        return 'stock_import_id';
    }

    protected static function contents(): string
    {
        return 'paper';
    }

    protected static function called(): string
    {
        return 'Stock photo';
    }

    protected static function count(?array $checked): array
    {
        return ['lines' => count($checked['lines'] ?? [])];
    }
}
