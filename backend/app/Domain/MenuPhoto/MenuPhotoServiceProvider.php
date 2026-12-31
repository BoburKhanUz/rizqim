<?php

namespace App\Domain\MenuPhoto;

use App\Console\Commands\CheckMenuPhotoCommand;
use App\Console\Commands\SweepMenuPhotosCommand;
use App\Domain\MenuPhoto\Reader\ClaudeMenuReader;
use App\Domain\MenuPhoto\Reader\FakeMenuReader;
use App\Domain\MenuPhoto\Reader\MenuReader;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

/**
 * Entering a menu from photos (docs/MENU_PHOTO.md): the configured reader, the daily removal of old pictures and the
 * console check.
 */
class MenuPhotoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(MenuReader::class, function (): MenuReader {
            if (($problem = MenuPhoto::problem()) !== null) {
                throw new RuntimeException("The menu reader is not configured: {$problem}.");
            }

            return config('menu.photo.reader') === MenuPhoto::READER_FAKE ? new FakeMenuReader : ClaudeMenuReader::configured();
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SweepMenuPhotosCommand::class, CheckMenuPhotoCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('menu-photo:sweep')->dailyAt('03:50')->timezone('Asia/Tashkent')->withoutOverlapping(60)->name('menu-photo-sweep');
        });
    }
}
