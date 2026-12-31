<?php

namespace App\Console\Commands;

use App\Domain\MenuPhoto\MenuPhoto;
use App\Domain\MenuPhoto\PhotoFile;
use App\Domain\MenuPhoto\PhotoRefused;
use App\Domain\MenuPhoto\Printed\DishList;
use App\Domain\MenuPhoto\Printed\ImportItems;
use App\Domain\MenuPhoto\Reader\MenuReader;
use App\Domain\MenuPhoto\Reader\MenuReadingFailed;
use App\Jobs\ReadMenuPhoto;
use Illuminate\Console\Command;

/**
 * Reads one local picture with the configured reader and prints what a restaurant would get (docs/MENU_PHOTO.md): for
 * staging, before the feature is switched on, and when a photo gives trouble. Stores nothing. Costs one reading.
 */
class CheckMenuPhotoCommand extends Command
{
    protected $signature = 'menu-photo:check {file : A JPG, PNG or WebP on this machine}';

    protected $description = 'Read one picture of a menu with the configured reader and print the dishes and tokens';

    public function handle(): int
    {
        if (($problem = MenuPhoto::problem()) !== null) {
            $this->error("The reader is not configured: {$problem}.");

            return self::FAILURE;
        }
        if (!(bool) config('menu.photo.enabled')) {
            $this->warn('MENU_PHOTO_ENABLED is off: restaurants do not see this yet.');
        }
        $file = (string) $this->argument('file');
        $bytes = is_file($file) ? file_get_contents($file) : false;
        if ($bytes === false) {
            $this->error("No such file: {$file}");

            return self::FAILURE;
        }

        $began = microtime(true);
        try {
            $categories = ReadMenuPhoto::categories();
            $reading = app(MenuReader::class)->read(PhotoFile::clean($bytes), $categories);
        } catch (PhotoRefused|MenuReadingFailed $e) {
            $this->error($e->getMessage());
            if ($e instanceof MenuReadingFailed && $e->usage !== []) {
                $this->line('Tokens: ' . json_encode($e->usage));
            }

            return self::FAILURE;
        }

        $dishes = DishList::of($reading, $categories);
        if ($dishes === null) {
            $this->warn('The reader says that no menu can be read on this picture.');
        }
        $som = fn (int $price): string => number_format($price, 0, '', ' ');
        $rows = [];
        foreach (ImportItems::of($dishes === null ? [] : [1 => $dishes], []) as $item) {
            foreach ($item['variants'] as $variant) {
                $rows[] = [
                    $item['key'], $item['heading'], $item['name'], $variant['name'] ?? '', $variant['unit'],
                    $variant['price'] !== null ? $som($variant['price']) : "{$variant['reason']} " . implode(' / ', array_map($som, $variant['options'])),
                    $item['category_id'] === null ? '-' : $categories[$item['category_id']],
                ];
            }
        }
        $this->table(['Key', 'Heading', 'Name', 'Size', 'Unit', 'Price', 'Category'], $rows);
        $this->line(sprintf('%d dishes, %.1f s, seen at %d×%d px, tokens: %s', count($dishes ?? []), microtime(true) - $began, $reading->width, $reading->height, json_encode($reading->usage)));

        return self::SUCCESS;
    }
}
