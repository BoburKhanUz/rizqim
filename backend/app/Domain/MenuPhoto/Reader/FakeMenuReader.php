<?php

namespace App\Domain\MenuPhoto\Reader;

use App\Domain\Ai\Picture;
use App\Domain\Ai\PictureAnswer;
/**
 * A reader that asks nobody: tests, e2e and a local demo (MENU_PHOTO_READER=fake, refused in production). An upright
 * photo is the first page of a made-up menu, a wide one the second; one narrower than 300 px shows nothing that can be
 * read. The menu holds every case the screens have: a worn price, a corrected one, a zero too many, two sizes, a price by
 * weight. The boxes are places on a page drawn 900 px wide.
 */
final class FakeMenuReader implements MenuReader
{
    /** Below it: a photo nobody can read */
    public const LEAST_WIDTH = 300;

    private const PAGE = 900;

    /** heading => [name, category to look for, [[price name, unit, state, printed, seen]], top of its line] */
    private const FIRST = [
        'BIRINCHI TAOMLAR' => [
            ['Mastava', 'sho', [['', 'piece', 'unreadable', '', []]], 243],
            ["Sho'rva", 'sho', [['', 'piece', 'clear', '32 000', []]], 303],
            ["Moshxo'rda", 'sho', [['', 'piece', 'clear', '26 000', []]], 355],
            ["Lag'mon", 'sho', [['', 'piece', 'clear', '35 000', []]], 407],
        ],
        'IKKINCHI TAOMLAR' => [
            ["To'y oshi", 'osh', [['yarim', 'piece', 'clear', '24 000', []], ["to'liq", 'piece', 'clear', '38 000', []]], 535],
            ['Manti (5 dona)', 'osh', [['', 'piece', 'clear', '35 000', []]], 587],
            ['Qozon kabob', 'kabob', [['', 'kg', 'clear', '190 000', []]], 639],
            ['Dimlama', 'osh', [['', 'piece', 'clear', '40 000', []]], 691],
        ],
        'KABOBLAR, 1 SIX' => [
            ["Mol go'shti", 'kabob', [['1 six', 'piece', 'clear', '22 000', []]], 819],
            ["Qo'y go'shti", 'kabob', [['1 six', 'piece', 'corrected', '', ['28 000', '25 000']]], 871],
            ['Tovuq', 'kabob', [['1 six', 'piece', 'clear', '18 000', []]], 923],
            ['Jigar', 'kabob', [['1 six', 'piece', 'clear', '16 000', []]], 975],
        ],
    ];

    private const SECOND = [
        'SALATLAR' => [
            ['Achchiq-chuchuk', 'salat', [['', 'piece', 'clear', '15 000', []]], 208],
            ['Olivye', 'salat', [['', 'piece', 'clear', '22 000', []]], 268],
            ['Bahor', 'salat', [['', 'piece', 'clear', '18 000', []]], 328],
        ],
        'ICHIMLIKLAR' => [
            ["Ko'k choy", 'ichim', [['', 'piece', 'clear', '5 000', []]], 460],
            // Printed 5 000: the reader took a zero too many, and does not know it
            ['Qora choy', 'ichim', [['', 'piece', 'clear', '50 000', []]], 520],
            ['Limonli choy', 'ichim', [['', 'piece', 'clear', '12 000', []]], 580],
            ['Kompot, 1 l', 'ichim', [['', 'piece', 'clear', '15 000', []]], 640],
            ['Coca-Cola, 1 l', 'ichim', [['', 'piece', 'clear', '14 000', []]], 700],
        ],
        'NON' => [
            ['Tandir non', 'non', [['', 'piece', 'clear', '4 000', []]], 830],
        ],
    ];

    public function read(Picture $picture, array $categories): PictureAnswer
    {
        if ($picture->width < self::LEAST_WIDTH) {
            return new PictureAnswer(['readable' => false, 'dishes' => []], $picture->width, $picture->height, ['input_tokens' => 2000, 'output_tokens' => 20]);
        }

        $dishes = [];
        $scale = $picture->width / self::PAGE;
        foreach ($picture->width > $picture->height ? self::SECOND : self::FIRST as $heading => $lines) {
            foreach ($lines as [$name, $category, $prices, $top]) {
                $dishes[] = [
                    'name' => $name,
                    'heading' => $heading,
                    'category_id' => $this->category($category, $categories),
                    'box' => ['left' => (int) (114 * $scale), 'top' => (int) ($top * $scale), 'right' => (int) (779 * $scale), 'bottom' => (int) (($top + 50) * $scale)],
                    'prices' => array_map(fn (array $price) => array_combine(['name', 'unit', 'state', 'printed', 'seen'], $price), $prices),
                ];
            }
        }

        return new PictureAnswer(['readable' => true, 'dishes' => $dishes], $picture->width, $picture->height, ['input_tokens' => 5600, 'output_tokens' => 1500]);
    }

    /**
     * @param  array<int, string>  $categories
     */
    private function category(string $part, array $categories): int
    {
        foreach ($categories as $id => $name) {
            if (str_contains(mb_strtolower($name), $part)) {
                return $id;
            }
        }

        return 0;
    }
}
