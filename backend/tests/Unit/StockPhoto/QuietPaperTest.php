<?php

namespace Tests\Unit\StockPhoto;

use App\Domain\Ai\PictureAnswer;
use App\Domain\StockPhoto\Printed\LineNumbers;
use App\Domain\StockPhoto\Printed\Paper;
use App\Enums\MenuUnit;
use App\Enums\StockPackUnit;
use App\Enums\StockRowUnit;
use PHPUnit\Framework\TestCase;

/** An ordinary paper stays white: a person who sees yellow everywhere looks at none of it (docs/STOCK_PHOTO.md). */
class QuietPaperTest extends TestCase
{
    /** An invoice as a wholesaler prints it: name, unit, pack, count, price, sum, kept in, the last price of a base unit, what one sack held last time */
    private const INVOICE = [
        ['Говядина б/к', 'кг', '', '15', '102 000', '1 530 000', 'kg', '95000'],
        ['Рис лазер, 25 кг', 'мешок', '', '2', '450 000', '900 000', 'kg', '17500', '25'],
        ['Масло подсолн., 5 л', 'шт', '', '4', '85 000', '340 000', 'l', '16800'],
        ['Лук репчатый', 'кг', '', '28', '4 000', '112 000', 'kg', '3900', '30'],
        ['Мука в/с 50 кг', 'меш.', '', '3', '300 000', '900 000', 'kg', '6100', '50'],
        ['Кока-кола 1,5 л', 'бут', '', '24', '12 500', '300 000', 'piece', '12000'],
        ['Кола 12 x 1 л', 'кор', '', '2', '96 000', '192 000', 'piece', '8000'],
        ['Яйцо С1 (360 шт)', 'кор', '', '1', '540 000', '540 000', 'piece', '1450'],
        ['Томатная паста 0,8 кг', 'шт', '', '6', '24 000', '144 000', 'kg', '29500'],
        ['Сметана 20% 400 гр', 'шт', '', '10', '14 000', '140 000', 'kg', '34000'],
        ['Сыр голландский', 'кг', '', '3,450', '80 000', '276 000', 'kg', '78000'],
        ['Перец чёрный', 'гр', '', '500', '', '45 000', 'kg', '88000'],
        ['Сахар', 'меш', '50 кг', '1', '610 000', '610 000', 'kg', '12000'],
        ['Салфетки', 'упак', '', '20', '6 000', '120 000', 'piece', '6000', '1'],
        ['Соль 1 кг', 'шт', '', '10', '3 000', '30 000', 'kg', '3000'],
    ];

    /** A list from the market, written by hand; the store has bought all of it before */
    private const MARKET = [
        ["Go'sht", 'kg', '', '8', '', '760 ming', 'kg', '95000'],
        ['Sabzi', 'kg', '', '10', '', '50 ming', 'kg', '5000', '40'],
        ['Piyoz', '', '', '12 kg', '', '48 ming', 'kg', '3900', '30'],
        ['Pomidor', 'kg', '', '5', '', '80 ming', 'kg', '15000'],
        ['Kartoshka', '', '', '25', '', '125 ming', 'kg', '5200', '40'], // no unit: what a kilogram costs says which
        ['Bodring', 'kg', '', '4,5', '', '54 ming', 'kg', '12000'],
        ['Tuxum', 'dona', '', '60', '', '90 ming', 'piece', '1500', '30'],
        ['Tuz', 'kg', '', '2', '', '6 ming', 'kg', '3000'],
        ['Karam', 'kg', '', '2 yarim', '', '10 ming', 'kg', '4000'],
        ["Ko'kat", '', '', '20', '', '30 ming', 'bunch', '1500'],
    ];

    public function test_an_invoice_of_fifteen_lines_and_a_list_from_the_market(): void
    {
        $this->assertSame([], $this->yellow(self::INVOICE));
        $market = $this->yellow(self::MARKET);
        $this->assertLessThanOrEqual(1, count($market), implode("\n", $market));
    }

    /**
     * @param  list<list<string>>  $lines
     * @return list<string> the lines that are not white, and why
     */
    private function yellow(array $lines): array
    {
        $number = fn (string $printed) => ['state' => 'clear', 'printed' => $printed];
        $page = Paper::of(new PictureAnswer(['readable' => true, 'lines' => array_map(fn (array $line) => [
            'name' => $line[0], 'unit' => $line[1], 'pack' => $line[2], 'count' => $number($line[3]), 'price' => $number($line[4]), 'sum' => $number($line[5]), 'kept' => $line[6], 'sure' => true,
        ], $lines)], 900, 1200), []);
        $this->assertNotNull($page);
        $thousands = Paper::inThousands($page['lines']);
        $yellow = [];
        foreach ($page['lines'] as $i => $row) {
            [$unit, $sack] = [StockRowUnit::from($lines[$i][6]), $lines[$i][8] ?? null];
            $pack = match (true) {
                $sack === null => null,
                $unit === StockRowUnit::PIECE => StockPackUnit::PACK,
                default => StockPackUnit::SACK,
            };
            $kept = ['ingredient_id' => 1, 'unit' => $unit, 'pack_each' => $sack, 'pack_unit' => $pack, 'piece_each' => null, 'piece_unit' => null];
            $read = LineNumbers::of($row, $unit === StockRowUnit::BUNCH ? MenuUnit::PIECE : MenuUnit::from($lines[$i][6]), $kept, $thousands, $lines[$i][7], true);
            if ($read['marks'] !== [] || $read['ask'] !== null || $read['leave_out'] !== null) {
                $yellow[] = $row['name'] . ': ' . implode(', ', array_column($read['marks'], 'value')) . ' ' . ($read['ask']->value ?? '');
            }
        }

        return $yellow;
    }
}
