<?php

namespace App\Domain\StockPhoto\Reader;

use App\Domain\Ai\Picture;
use App\Domain\Ai\PictureAnswer;
use App\Domain\PhotoImport\NameKey;

/**
 * Two fixed papers for tests, end-to-end runs and a local demo (STOCK_PHOTO_READER=fake, never in production): an upright
 * photo is the invoice № 418, a wide one the list from the market. A photo narrower than LEAST_WIDTH cannot be read. Between
 * them they hold every case the screens have: a number changed by hand, sacks with a printed and an unknown weight, bottles,
 * a new ingredient, "760 ming", greens without a quantity. The boxes are places on a page drawn 900 px wide.
 */
final class FakeStockReader implements StockReader
{
    /** Below it: a photo nobody can read */
    public const LEAST_WIDTH = 300;

    private const PAGE = 900;

    /** name, unit, count (two: changed by hand, the newest first), price, sum, our name of it, how it is kept, top of its line */
    private const INVOICE = [
        ['Говядина б/к', 'кг', ['15'], '102 000', '1 530 000', "Go'sht (mol, suyaksiz)", 'kg', 337],
        ['Рис лазер, 25 кг', 'мешок', ['2'], '450 000', '900 000', 'Guruch (lazer)', 'kg', 393],
        ['Масло подсолн., 5 л', 'шт', ['4'], '85 000', '340 000', "O'simlik yog'i", 'l', 449],
        ['Лук репчатый', 'кг', ['28', '30'], '4 000', '120 000', 'Piyoz', 'kg', 505],
        ['Морковь', 'кг', ['20'], '5 000', '100 000', 'Sabzi', 'kg', 561],
        ['Томатная паста, 0,8 кг', 'шт', ['6'], '24 000', '144 000', 'Tomat pastasi', 'kg', 617],
        ['Мука в/с', 'мешок', ['1'], '300 000', '300 000', 'Un (oliy nav)', 'kg', 673],
    ];

    private const MARKET = [
        ["Go'sht", 'kg', ['8'], '', '760 ming', "Go'sht (mol, suyaksiz)", 'kg', 160],
        ['Sabzi', 'kg', ['10'], '', '50 ming', 'Sabzi', 'kg', 250],
        ['Pomidor', 'kg', ['5'], '', '80 ming', 'Pomidor', 'kg', 340],
        ["Ko'kat", '', [], '', '15 ming', "Ko'kat", 'bunch', 430],
        ['Tuz', 'kg', ['2'], '', '6 ming', 'Tuz', 'kg', 520],
    ];

    public function read(Picture $picture, array $ingredients): PictureAnswer
    {
        $wide = $picture->width > $picture->height;
        $readable = $picture->width >= self::LEAST_WIDTH;
        $head = match (true) {
            !$readable => ['number' => '', 'date' => '', 'supplier' => '', 'total' => ''],
            $wide => ['number' => '', 'date' => '30-dekabr', 'supplier' => '', 'total' => '911 ming'],
            default => ['number' => '418', 'date' => '30 декабря 2026 г.', 'supplier' => 'ООО «Namuna Savdo»', 'total' => '3 434 000'],
        };
        $byName = [];
        foreach ($ingredients as $id => $name) {
            $byName[NameKey::of($name)] ??= $id;
        }

        $lines = [];
        $scale = $picture->width / self::PAGE;
        $number = fn (array $seen) => count($seen) > 1 ? ['state' => 'corrected', 'printed' => '', 'seen' => $seen] : ['state' => 'clear', 'printed' => $seen[0] ?? '', 'seen' => []];
        foreach ($readable ? ($wide ? self::MARKET : self::INVOICE) : [] as [$name, $unit, $count, $price, $sum, $ours, $kept, $top]) {
            $lines[] = [
                'name' => $name,
                'box' => ['left' => (int) (50 * $scale), 'top' => (int) ($top * $scale), 'right' => (int) (850 * $scale), 'bottom' => (int) (($top + 50) * $scale)],
                'count' => $number($count),
                'unit' => $unit,
                'pack' => '',
                'price' => $number([$price]),
                'sum' => $number([$sum]),
                'ingredient_id' => $byName[NameKey::of($ours)] ?? 0,
                'new_name' => $ours,
                'kept' => $kept,
                'sure' => true,
            ];
        }

        return new PictureAnswer(['readable' => $readable] + $head + ['lines' => $lines], $picture->width, $picture->height, ['input_tokens' => 4200, 'output_tokens' => 900]);
    }
}
