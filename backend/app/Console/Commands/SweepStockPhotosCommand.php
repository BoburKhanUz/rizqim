<?php

namespace App\Console\Commands;

use App\Domain\StockPhoto\StockImports;
use Illuminate\Console\Command;

/**
 * Daily (App\Domain\StockPhoto\StockPhotoServiceProvider): pictures of papers older than 30 days go, and imports nobody
 * finished in that time are discarded (docs/STOCK_PHOTO.md). Runs with the feature switched off too.
 */
class SweepStockPhotosCommand extends Command
{
    protected $signature = 'stock-photo:sweep';

    protected $description = 'Delete the pictures of stock receipts entered from photos more than 30 days ago';

    public function handle(StockImports $imports): int
    {
        $done = $imports->sweep();
        $this->info("Stock photos: {$done['pictures']} pictures deleted, {$done['imports']} unfinished imports discarded, {$done['files']} stray files deleted");

        return self::SUCCESS;
    }
}
