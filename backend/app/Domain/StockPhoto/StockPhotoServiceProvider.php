<?php

namespace App\Domain\StockPhoto;

use App\Console\Commands\CheckStockPhotoCommand;
use App\Console\Commands\SweepStockPhotosCommand;
use App\Domain\StockPhoto\Reader\ClaudeStockReader;
use App\Domain\StockPhoto\Reader\FakeStockReader;
use App\Domain\StockPhoto\Reader\StockReader;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

/**
 * Entering a stock receipt from photos (docs/STOCK_PHOTO.md): the configured reader, the daily removal of old pictures and the
 * console check.
 */
class StockPhotoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(StockReader::class, function (): StockReader {
            if (($problem = StockPhoto::problem()) !== null) {
                throw new RuntimeException("The stock paper reader is not configured: {$problem}.");
            }

            return config('stock.photo.reader') === StockPhoto::READER_FAKE ? new FakeStockReader : ClaudeStockReader::configured();
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SweepStockPhotosCommand::class, CheckStockPhotoCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('stock-photo:sweep')->dailyAt('03:55')->timezone('Asia/Tashkent')->withoutOverlapping(60)->name('stock-photo-sweep');
        });
    }
}
