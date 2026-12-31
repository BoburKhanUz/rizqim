<?php

namespace Tests\Unit\StockPhoto;

use App\Domain\Ai\PictureAnswer;
use App\Domain\StockPhoto\Printed\LineNumbers;
use App\Domain\StockPhoto\Printed\Paper;
use App\Enums\MenuUnit;
use App\Enums\StockLineAsk;
use App\Enums\StockLineMark;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The one rule of a quantity (docs/STOCK_PHOTO.md): it stands unmarked only when the whole of its text, and of the text of
 * its unit, was understood. Anything left over makes the row yellow, or asks.
 */
class PrintedQuantityTest extends TestCase
{
    private const UNSURE = 'unsure';

    private const ASK = 'quantity';

    private const PACK = 'pack';

    /** @return array<string, array{string, string, string|null, 3?: string|null, 4?: list<string|null>, 5?: MenuUnit, 6?: string}> count, unit, quantity, what a person is told, the options, kept in, the pack's column */
    public static function notations(): array
    {
        $piece = MenuUnit::PIECE;
        $litre = MenuUnit::LITRE;

        return [
            // One number
            'a number' => ['15', 'кг', '15'],
            'a comma' => ['20,5', 'кг', '20.5'],
            'a full stop behind it' => ['15.', 'кг.', '15'],
            'its unit beside it' => ['8 kg', '', '8'],
            'its unit without a space' => ['8кг', '', '8'],
            'its unit twice' => ['8 kg', 'кг', '8'],
            'a dash before the unit' => ['8-kg', '', '8'],
            'the unit first' => ['kg 8', '', '8'],
            'grams' => ['500 гр', '', '0.5'],
            'cases of a Russian unit' => ['500 граммов', '', '0.5'],
            'thousands of grams' => ['2 500', 'гр', '2.5'],
            'spaced, in kilograms' => ['2 500', 'кг', '2500', self::UNSURE, ['2500', '2.5']],
            'a counting word and the pack' => ['2 ta qop', '', null, self::PACK],
            // Kilograms and grams
            'kilograms and grams' => ['2 kg 500 gr', '', '2.5'],
            'kilograms and grams, a unit beside' => ['2 кг 500 гр', 'кг', '2.5'],
            'kilograms and grams together' => ['5kg250g', '', '5.25'],
            'the grams without a word' => ['2 kg 500', '', '2.5'],
            'the grams in the column' => ['1 kg 200', 'gr', '1.2'],
            'few grams, the unit in the column' => ['1 kg 50', 'gr', '1.05'],
            'few grams without a word' => ['2 kg 50', '', null, self::ASK],
            'more grams than a kilogram' => ['2 kg 5000 gr', '', null, self::ASK],
            'litres' => ['1 л 500 мл', '', '1.5', null, [], $litre],
            'tons' => ['1 т 500 кг', '', '1500'],
            // Halves
            'yarim' => ['2 yarim', 'kg', '2.5'],
            'ярим' => ['2 ярим', 'кг', '2.5'],
            'yarim behind the unit' => ['2 kg yarim', '', '2.5'],
            'yarim before the unit' => ['2 yarim kg', '', '2.5'],
            'yarim alone' => ['yarim', 'kg', '0.5'],
            'с половиной' => ['2 с половиной', 'кг', '2.5'],
            'полтора' => ['полтора', 'кг', '1.5'],
            'полкило' => ['полкило', '', '0.5'],
            'a sign' => ['2½', 'кг', '2.5'],
            '1/2' => ['1/2', 'кг', '0.5'], '1 1/2' => ['1 1/2', 'кг', '1.5'], '1/4' => ['1/4', 'кг', '0.25'], '3/4' => ['3/4', 'кг', '0.75'],
            '1/3' => ['1/3', 'кг', '0.333333'], '2/3' => ['2/3', 'кг', '0.666667'],
            'a half nobody counts from' => ['ikki yarim', 'kg', null, self::ASK],
            // Whatever else has a slash is no part of one
            '1/25' => ['1/25', 'кг', null, self::ASK], '3/5' => ['3/5', 'кг', null, self::ASK], '5/12' => ['5/12', 'шт', null, self::ASK, [], $piece], '10/2' => ['10/2', 'кг', null, self::ASK],
            // Sums and differences
            'a sum' => ['10+5', 'кг', '15', self::UNSURE, ['15', '10']],
            'a sum with units' => ['10 kg + 5 kg', '', '15', self::UNSURE, ['15', '10']],
            'a sum of two units' => ['2 kg + 500 gr', '', '2.5', self::UNSURE, ['2.5', '2']],
            'a sum and its result' => ['25+24,5=49,5', 'кг', '49.5'],
            'a sum and another result' => ['25+25=51', 'кг', '51', self::UNSURE, ['51', '50']],
            'less' => ['10-2', 'кг', '8', self::UNSURE, ['8', '10']],
            'the tare' => ['50-1,5', 'кг', '48.5', self::UNSURE, ['48.5', '50']],
            'from and to' => ['10-12', 'кг', null, self::ASK],
            // Packs
            '2 x 25 кг' => ['2 x 25 кг', '', '50'], '2x25' => ['2x25', 'кг', '50'], '2 х 25 кг, in Cyrillic' => ['2х25кг', 'кг', '50'], '2*25' => ['2*25', 'kg', '50'],
            '25 кг x 2' => ['25 кг x 2', '', '50'], '25 кг x 2, a unit beside' => ['25 кг x 2', 'кг', '50'], '25 кг × 2 меш' => ['25 кг × 2 меш', '', '50'],
            '25 кг x 2, sacks beside' => ['25 кг x 2', 'мешок', '50'],
            'sacks times' => ['2 мешка x 25 кг', '', '50'], 'по' => ['2 мешка по 25 кг', '', '50'], 'dan' => ['2 qop 25 kg dan', '', '50'], 'kilolik' => ['2 qop 25 kilolik', '', '50'],
            'of what' => ['2 x 25', '', '50', self::UNSURE], 'of what, sacks' => ['2 x 25', 'меш', '50', self::UNSURE],
            'with the result' => ['2 x 25 = 50', 'кг', '50'], 'with another result' => ['2 x 25 = 55', 'кг', '55', self::UNSURE, ['55', '50']],
            'three factors' => ['2 x 12 x 1,5 л', '', '36', null, [], $litre], 'three factors, a unit beside' => ['2 x 12 x 1', 'л', '24', null, [], $litre],
            'sacks and a weight: of one, or of all' => ['2 qop 50 kg', '', '100', self::UNSURE, ['100', '50']],
            'a weight and sacks' => ['25 кг 2 меш', '', '50', self::UNSURE, ['50', '25']],
            // By the piece
            '2 x 30 шт' => ['2 x 30 шт', '', '60', null, [], $piece], '2 x 30, шт beside' => ['2 x 30', 'шт', '60', null, [], $piece], '30 шт x 2' => ['30 шт x 2', '', '60', null, [], $piece],
            '2 кор x 30 шт' => ['2 x 30 шт', 'кор', '60', null, [], $piece],
            'packets of eggs' => ['3 упак', '', null, self::PACK, [], $piece], 'packets of eggs, in the column' => ['3', 'упак', null, self::PACK, [], $piece],
            'bottles' => ['3', 'бут', '3', null, [], $piece], 'tens' => ['3 десятка', '', '30', null, [], $piece],
            // Two words that do not agree
            '8 dona, kg' => ['8 dona', 'kg', null, self::PACK], 'grams beside kilograms' => ['500 гр', 'кг', '0.5', self::UNSURE],
            'sacks beside kilograms' => ['2 меш', 'кг', null, self::PACK],
            // The columns of the unit and the pack
            'a size in the unit' => ['2', 'меш (25 кг)', '50'], 'a size alone in the unit' => ['2', '25 кг', '50'], 'an unknown unit' => ['5', 'порция', '5', self::UNSURE], 'a unit and something' => ['5', 'кг нетто', '5', self::UNSURE],
            'a size in the pack' => ['2', 'меш', '50', null, [], MenuUnit::KG, '25 кг'], 'sacks in the pack' => ['2', '', '50', null, [], MenuUnit::KG, 'мешок 25 кг'],
            'a number alone in the pack' => ['2', 'меш', '50', self::UNSURE, [], MenuUnit::KG, '25'], 'something else in the pack' => ['2', 'меш', '50', self::UNSURE, [], MenuUnit::KG, 'нетто 25 кг'], 'about so much in the pack' => ['2', 'меш', null, self::PACK, [], MenuUnit::KG, 'около 25 кг'],
            // What nobody can read
            'something behind it' => ['15 kg ?', '', '15', self::UNSURE], 'a word behind it' => ['15 taxminan', 'kg', '15', self::UNSURE], 'about' => ['~15', 'кг', '15', self::UNSURE],
            'half of a number' => [',5', 'кг', '5', self::UNSURE], 'thousands twice' => ['1.000.000', 'кг', null, self::ASK], 'two numbers' => ['15 20', 'кг', null, self::ASK],
            'boxes and pieces' => ['1 quti 5 dona', '', '5', self::UNSURE, [], $piece], 'a word' => ['ikki', 'kg', null, self::ASK],
        ];
    }

    /** @param  list<string|null>  $options */
    #[DataProvider('notations')]
    public function test_the_whole_text_is_understood_or_the_row_says_so(string $count, string $unit, ?string $quantity, ?string $told = null, array $options = [], MenuUnit $base = MenuUnit::KG, string $pack = ''): void
    {
        $line = $this->line($count, $unit, $base, $pack);
        $this->assertSame($quantity, $line['quantity']);
        if (in_array($told, [self::ASK, self::PACK], true)) {
            $this->assertSame($told, $line['ask']?->value);
        } else {
            $this->assertNull($line['ask']);
            $this->assertSame($told === null ? [] : [$told], array_column($line['marks'], 'value'));
        }
        if ($options !== []) {
            $this->assertSame($options, array_column($line['options'], 'quantity'));
        }
    }

    /** Whatever stands in a text that none of our words and signs explains: never in silence, wherever it stands. */
    public function test_an_unknown_rest_never_passes_silently(): void
    {
        mt_srand(418);
        $known = array_values(array_filter(self::notations(), fn (array $one) => ($one[3] ?? null) === null));
        $rests = ['порция', 'taxminan', 'ok', 'нетто', '?', '#', '№', '%', '~', '✓', '/', '"7"', '7', '07', '@', 'zzz', '+', '-', '&', 'abc 4', '=', '= ?'];
        for ($i = 0; $i < 4000; $i++) {
            [$count, $unit, $quantity] = $one = $known[mt_rand(0, count($known) - 1)];
            $rest = $rests[mt_rand(0, count($rests) - 1)];
            $inUnit = $unit !== '' && mt_rand(0, 2) === 0;
            $words = explode(' ', $inUnit ? $unit : $count);
            array_splice($words, mt_rand(0, count($words)), 0, [$rest]);
            $text = implode(' ', $words);
            if (in_array($rest, ['7', '07', '-', '+', '/', '='], true) && preg_match('~^[-+/=] |\d [-+/=] \d|\d - \p{L}|\d (?:kg|кг|л|т) 0?7(?!\d)|^0?7 |[-+=]$~u', $text) === 1) {
                continue; // that may be a notation of its own
            }
            // Money that goes with the number proves nothing about what was left over
            $money = mt_rand(0, 1) === 0 || $quantity === null ? [] : ['price' => '10 000', 'sum' => (string) BigDecimal::of($quantity)->multipliedBy(10_000)->toScale(0, RoundingMode::HalfUp), 'known' => '10000'];
            $line = $inUnit ? $this->line($count, $text, $one[5] ?? MenuUnit::KG, $one[6] ?? '', ...$money) : $this->line($text, $unit, $one[5] ?? MenuUnit::KG, $one[6] ?? '', ...$money);
            $this->assertTrue($line['ask'] === StockLineAsk::QUANTITY || in_array(StockLineMark::UNSURE, $line['marks'], true),
                "«{$count}» «{$unit}» = {$quantity}, with «{$rest}» in it («{$text}»): {$line['quantity']}, and not a word");
        }
    }

    /** Two numbers with whatever sign between them before "кг", in the name, the pack or the unit: no size in silence. */
    public function test_an_unknown_shape_of_a_size_never_passes_silently(): void
    {
        mt_srand(418);
        $signs = ['/', '~', '÷', ':', '+', '=', '|', '\\', '&', '…', '...', '-', '–', '—', '−', ' до ', '<', '>', '≈', '±', '_', '^', '@', '#', '!', '?', ';', '→', '//', ' / ', ' ~ ', ' - '];
        $about = ['до ', '~', '≈', '±', '<', '>', '≤', 'около ', 'примерно ', 'от ', 'taxminan '];
        for ($i = 0; $i < 4000; $i++) {
            $low = mt_rand(1, 39) / 10;
            $high = $low + mt_rand(1, 20) / 10;
            [$low, $high] = array_map(fn (float $number) => str_replace('.', ',', (string) round($number, 1)), [$low, $high]);
            $unit = ['кг', 'kg', 'л', 'г', 'гр'][mt_rand(0, 4)];
            $size = (mt_rand(0, 4) === 0 ? $about[mt_rand(0, count($about) - 1)] . $high : $low . $signs[mt_rand(0, count($signs) - 1)] . $high) . [' ', ''][mt_rand(0, 1)] . $unit;
            $base = $unit === 'л' ? MenuUnit::LITRE : MenuUnit::KG;
            $line = match (mt_rand(0, 2)) {
                0 => $this->line('10', 'шт', $base, name: "Tovar {$size}"),
                1 => $this->line('10', 'шт', $base, $size),
                default => $this->line('10', "кор {$size}", $base),
            };
            $this->assertTrue($line['ask'] !== null || in_array(StockLineMark::UNSURE, $line['marks'], true), "«{$size}»: {$line['quantity']}, and not a word");
        }
    }

    /** Grams and millilitres are whole numbers: one with three decimals, or less than one of them, is doubted whatever it cost. */
    public function test_odd_grams_never_pass_silently(): void
    {
        mt_srand(418);
        for ($i = 0; $i < 3000; $i++) {
            $kilos = mt_rand(0, 3) === 0 ? '0' : (string) mt_rand(0, 999);
            $number = $kilos === '0' && mt_rand(0, 1) === 0 ? '0,' . mt_rand(1, 99) : $kilos . ['.', ','][mt_rand(0, 1)] . sprintf('%03d', mt_rand(1, 999));
            $value = BigDecimal::of(str_replace(',', '.', $number));
            [$unit, $base] = [['гр', MenuUnit::KG], ['г', MenuUnit::KG], ['мл', MenuUnit::LITRE]][mt_rand(0, 2)];
            $price = mt_rand(1, 200) * 1000;
            $sum = $value->multipliedBy($price)->multipliedBy([1, '0.001', 1000][mt_rand(0, 2)])->toScale(0, RoundingMode::HalfUp);
            $money = mt_rand(0, 3) === 0 ? [] : ['price' => (string) $price, 'sum' => (string) $sum, 'known' => mt_rand(0, 1) === 0 ? null : (string) $price];
            $line = mt_rand(0, 1) === 0 ? $this->line($number, $unit, $base, ...$money) : $this->line("{$number} {$unit}", '', $base, ...$money);
            $this->assertTrue($line['ask'] !== null || $line['leave_out'] !== null || in_array(StockLineMark::UNSURE, $line['marks'], true), "«{$number}» {$unit}: {$line['quantity']}, and not a word");
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function line(string $count, string $unit, MenuUnit $base = MenuUnit::KG, string $pack = '', string $name = 'Tovar', string $price = '', string $sum = '', ?string $known = null): array
    {
        $number = fn (string $printed) => ['state' => 'clear', 'printed' => $printed];
        $page = Paper::of(new PictureAnswer(['readable' => true, 'lines' => [[
            'name' => $name, 'unit' => $unit, 'pack' => $pack, 'count' => $number($count), 'price' => $number($price), 'sum' => $number($sum), 'kept' => $base === MenuUnit::PIECE ? 'piece' : 'kg', 'sure' => true,
        ]]], 900, 1000), []);
        $this->assertNotNull($page);

        return LineNumbers::of($page['lines'][0], $base, known: $known, priced: true);
    }
}
