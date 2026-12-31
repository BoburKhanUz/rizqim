<?php

namespace App\Console\Commands;

use App\Domain\Ai\PhotoFile;
use App\Domain\Ai\PhotoRefused;
use App\Domain\Ai\PictureUnanswered;
use App\Domain\StockPhoto\Printed\Goods;
use App\Domain\StockPhoto\Printed\Paper;
use App\Domain\StockPhoto\Printed\Sheet;
use App\Domain\StockPhoto\Reader\StockReader;
use App\Domain\StockPhoto\StockPhoto;
use App\Enums\StockLineMark;
use Illuminate\Console\Command;

/**
 * Reads one local picture of a paper with the configured reader and prints what a kitchen without ingredients would get
 * (docs/STOCK_PHOTO.md): for staging, before the feature is switched on, and when a photo gives trouble. Stores nothing.
 * Costs one reading.
 */
class CheckStockPhotoCommand extends Command
{
    protected $signature = 'stock-photo:check {file : A JPG, PNG or WebP on this machine}';

    protected $description = 'Read one picture of a supplier\'s paper with the configured reader and print the lines and tokens';

    public function handle(): int
    {
        if (($problem = StockPhoto::problem()) !== null) {
            $this->error("The reader is not configured: {$problem}.");

            return self::FAILURE;
        }
        if (!(bool) config('stock.photo.enabled')) {
            $this->warn('STOCK_PHOTO_ENABLED is off: restaurants do not see this yet.');
        }
        $file = (string) $this->argument('file');
        $bytes = is_file($file) ? file_get_contents($file) : false;
        if ($bytes === false) {
            $this->error("No such file: {$file}");

            return self::FAILURE;
        }

        $began = microtime(true);
        try {
            $reading = app(StockReader::class)->read(PhotoFile::clean($bytes), []);
        } catch (PhotoRefused|PictureUnanswered $e) {
            $this->error($e->getMessage());
            if ($e instanceof PictureUnanswered && $e->usage !== []) {
                $this->line('Tokens: ' . json_encode($e->usage));
            }

            return self::FAILURE;
        }

        $page = Paper::of($reading, []);
        if ($page === null) {
            $this->warn('The reader says that no paper can be read on this picture.');
        }
        $sheet = new Sheet($page === null ? [] : [1 => $page], new Goods([], []));
        $lines = $sheet->lines([], [], true);
        $this->table(['Key', 'Printed', 'New name', 'Quantity', 'Unit', 'Amount', 'Doubts'], array_map(fn (array $line) => [
            $line['key'], $line['printed'], $line['new']['name'] ?? '', $line['quantity'] ?? '?', $line['unit_label'], $line['amount'] ?? '-',
            implode(' ', [...array_map(fn (StockLineMark $mark) => $mark->value, $line['marks']), ...($line['ask'] === null ? [] : ["ask:{$line['ask']->value}"])]),
        ], $lines));
        $this->line('Paper: ' . json_encode($sheet->head(now('Asia/Tashkent')->toImmutable()), JSON_UNESCAPED_UNICODE));
        $this->line(sprintf('%d lines, sum %s, %.1f s, seen at %d×%d px, tokens: %s', count($lines), Sheet::total($lines), microtime(true) - $began, $reading->width, $reading->height, json_encode($reading->usage)));

        return self::SUCCESS;
    }
}
