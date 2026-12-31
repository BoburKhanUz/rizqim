<?php

namespace App\Console\Commands;

use App\Domain\MenuPhoto\MenuImports;
use Illuminate\Console\Command;

/**
 * Daily (App\Domain\MenuPhoto\MenuPhotoServiceProvider): pictures of menus older than 30 days go, and imports nobody
 * finished in that time are discarded (docs/MENU_PHOTO.md). Runs with the feature switched off too.
 */
class SweepMenuPhotosCommand extends Command
{
    protected $signature = 'menu-photo:sweep';

    protected $description = 'Delete the pictures of menus entered from photos more than 30 days ago';

    public function handle(MenuImports $imports): int
    {
        $done = $imports->sweep();
        $this->info("Menu photos: {$done['pictures']} pictures deleted, {$done['imports']} unfinished imports discarded, {$done['files']} stray files deleted");

        return self::SUCCESS;
    }
}
