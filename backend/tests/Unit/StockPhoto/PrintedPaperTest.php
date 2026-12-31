<?php

namespace Tests\Unit\StockPhoto;

use App\Domain\Ai\Picture;
use App\Domain\Ai\PictureAnswer;
use App\Domain\PhotoImport\NameKey;
use App\Domain\StockPhoto\Printed\Goods;
use App\Domain\StockPhoto\Printed\LineNumbers;
use App\Domain\StockPhoto\Printed\PackSize;
use App\Domain\StockPhoto\Printed\Paper;
use App\Domain\StockPhoto\Printed\PaperDate;
use App\Domain\StockPhoto\Printed\PrintedMoney;
use App\Domain\StockPhoto\Printed\PrintedUnit;
use App\Domain\StockPhoto\Printed\Sheet;
use App\Domain\StockPhoto\Printed\UsualPack;
use App\Domain\StockPhoto\Reader\FakeStockReader;
use App\Enums\MenuUnit;
use App\Enums\StockLineAsk;
use App\Enums\StockPackUnit;
use App\Enums\StockRowUnit;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What becomes of a reader's answer about a supplier's paper (docs/STOCK_PHOTO.md): every number is made here, none by the reader. */
class PrintedPaperTest extends TestCase
{
    /** @return array<string, array{string, string|null, 2?: bool, 3?: bool}> as written, in so'm, whether it may leave its thousands out */
    public static function money(): array
    {
        return [
            'spaced' => ['1 530 000', '1530000'],
            'dotted' => ['1.530.000', '1530000'],
            'commas and tiyin' => ['1,530,000.00', '1530000.00'],
            'tiyin behind a comma' => ['25 000,00', '25000.00'],
            'tiyin that count' => ['102 000,50', '102000.50'],
            'one point is thousands' => ['25.000', '25000'],
            'no-break spaces' => ["112\u{A0}000", '112000'],
            'plain' => ['25000', '25000'],
            'ming' => ['760 ming', '760000'],
            'минг' => ['760 минг', '760000'],
            'т' => ['760 т', '760000'],
            'т.с.' => ['760 т.с.', '760000'],
            'к' => ['25к', '25000'],
            'тысяч' => ['25 тысяч', '25000'],
            'тыс.' => ['25 тыс.', '25000'],
            'half a thousand' => ['12,5 ming', '12500.0'],
            'many thousands' => ['1 200 ming', '1200000'],
            'million' => ['1,5 mln', '1500000.0'],
            'sum' => ['25 000 sum', '25000'],
            "so'm" => ["25 000 so'm", '25000'],
            'сўм' => ['25 000 сўм', '25000'],
            'сум/кг' => ['25 000 сум/кг', '25000'],
            '/кг сум' => ['25 000/кг сум', '25000'],
            'ming/kg' => ["25 ming so'm/kg", '25000'],
            '/kilo' => ['25 000/kilo', '25000'],
            'UZS' => ['UZS 25 000', '25000'],
            'an equals sign' => ['25000=', '25000'],
            'a slash and a dash' => ['25 000/-', '25000'],
            'a comma and a dash' => ['25 000,-', '25000'],
            'bare' => ['760', '760', true],
            'tiyin printed: in full' => ['850,00', '850.00'],
            'too little for anything, tiyin or not' => ['12,50', '12.50', true],
            'two amounts' => ['25 000 / 38 000', null],
            'a range' => ['25-30 ming', null],
            'words' => ['qarzga', null],
            'nothing' => ['', null],
            'zero' => ['0', null],
            'more than a receipt holds' => ['999 999 999 999 999', null],
        ];
    }

    #[DataProvider('money')]
    public function test_money(string $text, ?string $som, bool $short = false): void
    {
        $money = PrintedMoney::read($text);
        $this->assertSame($som, $money === null ? null : (string) $money->number);
        $this->assertSame($short, $money->short ?? false);
    }

    /** @return array<string, array{string, MenuUnit|StockPackUnit|null, 2?: string}> */
    public static function writtenUnits(): array
    {
        return [
            'кг' => ['кг', MenuUnit::KG], 'kg.' => ['kg.', MenuUnit::KG], 'кило' => ['кило', MenuUnit::KG],
            'гр' => ['гр', MenuUnit::KG, '0.001'], 'gramm' => ['gramm', MenuUnit::KG, '0.001'], 'тонна' => ['тонна', MenuUnit::KG, '1000'],
            'л' => ['л', MenuUnit::LITRE], 'мл' => ['мл', MenuUnit::LITRE, '0.001'], 'litr' => ['litr', MenuUnit::LITRE],
            'шт.' => ['шт.', MenuUnit::PIECE], 'dona' => ['dona', MenuUnit::PIECE], 'ta' => ['ta', MenuUnit::PIECE], 'десяток' => ['десяток', MenuUnit::PIECE, '10'],
            'мешок' => ['мешок', StockPackUnit::SACK], 'меш.' => ['меш.', StockPackUnit::SACK], 'qop' => ['qop', StockPackUnit::SACK], 'қоп' => ['қоп', StockPackUnit::SACK],
            'коробка' => ['коробка', StockPackUnit::BOX], 'quti' => ['quti', StockPackUnit::BOX], 'ящик' => ['ящик', StockPackUnit::BOX],
            // A small one is not the big one, whose weight the store has said
            'мешочек' => ['мешочек', StockPackUnit::PACK], 'мешочков' => ['мешочков', StockPackUnit::PACK], 'qopcha' => ['qopcha', StockPackUnit::PACK], 'қопча' => ['қопча', StockPackUnit::PACK],
            'коробочка' => ['коробочка', StockPackUnit::PACK], 'quticha' => ['quticha', StockPackUnit::PACK],
            'мешков' => ['мешков', StockPackUnit::SACK], 'qopda' => ['qopda', StockPackUnit::SACK],
            'упак' => ['упак', StockPackUnit::PACK], 'пачка' => ['пачка', StockPackUnit::PACK], 'бутылка' => ['бутылка', StockPackUnit::BOTTLE],
            'пучок' => ['пучок', StockPackUnit::BUNCH], "bog'" => ["bog'", StockPackUnit::BUNCH], "bog'lam" => ["bog'lam", StockPackUnit::BUNCH], 'боғлам' => ['боғлам', StockPackUnit::BUNCH],
            'nothing' => ['', null], 'something else' => ['порция', null],
        ];
    }

    #[DataProvider('writtenUnits')]
    public function test_units(string $text, MenuUnit|StockPackUnit|null $is, string $factor = '1'): void
    {
        $unit = PrintedUnit::read($text);
        $this->assertSame($is, $unit?->base ?? $unit?->pack);
        $this->assertSame($is === null ? null : $factor, $unit === null ? null : (string) $unit->factor);
    }

    /** @return array<string, array{string, string|null, 2?: MenuUnit, 3?: string}> */
    public static function sizes(): array
    {
        return [
            'behind a comma' => ['Рис лазер, 25 кг', '25', MenuUnit::KG, 'Рис лазер'],
            'less than one' => ['Томатная паста, 0,8 кг', '0.8', MenuUnit::KG, 'Томатная паста'],
            'grams' => ['Сметана 20% 400 гр', '0.400', MenuUnit::KG, 'Сметана 20%'],
            'litres' => ['Масло подсолн., 5 л', '5', MenuUnit::LITRE, 'Масло подсолн'],
            'a box of bottles' => ['Кола 12 x 1,5 л', '18.0', MenuUnit::LITRE, 'Кола'],
            'bottles in a box' => ['Кола 1,5 л x 12', '18.0', MenuUnit::LITRE, 'Кола'],
            'pieces' => ['Яйцо С1 (360 шт)', '360', MenuUnit::PIECE, 'Яйцо С1'],
            'thousands of grams' => ['Сметана 1 500 гр', '1.500', MenuUnit::KG, 'Сметана'],
            'a per cent and grams' => ['Сметана 20 400 гр', '0.400', MenuUnit::KG, 'Сметана 20'],
            'a bottle and how many' => ['Кола 1,5 л, 12 шт', '18.0', MenuUnit::LITRE, 'Кола'],
            'no size' => ['Говядина б/к', null],
            'a sort' => ['Мука 1 сорт', null],
        ];
    }

    #[DataProvider('sizes')]
    public function test_the_size_in_a_name(string $name, ?string $each, ?MenuUnit $base = null, ?string $rest = null): void
    {
        $size = PackSize::read($name);
        $this->assertSame([$each, $base], [$size === null ? null : (string) $size->each, $size?->base]);
        $this->assertSame($rest ?? $name, PackSize::cut($name));
    }

    /** @return array<string, array{string, string|null}> today is 31.12.2026 */
    public static function dates(): array
    {
        return [
            'points' => ['30.12.2026', '2026-12-30'], 'a short year' => ['30/12/26', '2026-12-30'], 'the other way round' => ['2026-12-30', '2026-12-30'],
            'Russian' => ['от 30 декабря 2026 г.', '2026-12-30'], 'Uzbek' => ['30-dekabr, bozor', '2026-12-30'], 'Uzbek with a year' => ['2026 yil 30 dekabr', '2026-12-30'],
            'Cyrillic Uzbek' => ['5 январь 2026', '2026-01-05'], 'no year' => ['30.12', '2026-12-30'],
            'more than a year ago' => ['30.11.2025', '2025-11-30'], 'longer ago than anybody enters a paper' => ['20.11.2025', null],
            'tomorrow' => ['01.01.2027', '2027-01-01'], 'to come' => ['05.03.2027', null], 'long past' => ['30.12.2016', null],
            'no such day' => ['31.02.2026', null], 'none' => ['', null], 'words' => ['bozor', null],
        ];
    }

    #[DataProvider('dates')]
    public function test_the_date(string $text, ?string $date): void
    {
        $this->assertSame($date, PaperDate::read($text, CarbonImmutable::parse('2026-12-31 14:00', 'Asia/Tashkent')));
    }

    public function test_a_day_without_a_year_is_the_last_such_day(): void
    {
        $this->assertSame('2026-12-30', PaperDate::read('30-dekabr', CarbonImmutable::parse('2027-01-04', 'Asia/Tashkent')));
    }

    public function test_a_sack_is_worked_out_only_near_a_usual_size(): void
    {
        $of = fn (string $paid, string $price, MenuUnit $base = MenuUnit::KG) => UsualPack::of(BigDecimal::of($paid), BigDecimal::of($price), $base);
        $this->assertSame([50, 25], $of('300000', '6100'));
        $this->assertSame([25, 50], $of('150000', '6000'));
        $this->assertSame([5, 10], $of('85000', '17000'));
        $this->assertSame([50, 25], $of('336000', '6000'), '56 kg, 12 % away');
        $this->assertNull($of('337000', '6000'), 'a little more than 12 % away');
        $this->assertNull($of('90000', '6000'), '15 kg is no usual size');
        $this->assertSame([5, 10], $of('90000', '18000', MenuUnit::LITRE));
        $this->assertSame([360, 30], $of('540000', '1500', MenuUnit::PIECE));
        $this->assertSame([25, 24], $of('450000', '18000', MenuUnit::PIECE));
        $this->assertSame([50, 30], $of('50000', '1000', MenuUnit::PIECE), 'lunch boxes');
        $this->assertNull($of('300000', '0'));
    }

    // --- One line -----------------------------------------------------------------------------------------------------

    public function test_a_plain_line(): void
    {
        $line = $this->line('кг', '15', '102 000', '1 530 000', known: '95000');
        $this->assertSame(['15', StockRowUnit::KG, 'kg', '1530000.00', '102000', '95000'],
            [$line['quantity'], $line['unit'], $line['unit_label'], $line['amount'], $line['unit_price'], $line['last_price']]);
        $this->assertYellow([], $line);
        $this->assertNull($line['pack']);
        $this->assertNull($line['printed_pack']);
    }

    public function test_the_last_price_is_only_for_somebody_who_sees_money(): void
    {
        $this->assertNull($this->line('кг', '15', '102 000', '1 530 000', known: '95000', seesMoney: false)['last_price']);
    }

    public function test_grams_and_tons(): void
    {
        $this->assertSame('0.5', $this->line('гр', '500', '', '20 000')['quantity']);
        $this->assertSame('1500', $this->line('т', '1,5', '', '20 000 000')['quantity']);
    }

    public function test_two_sacks_of_25_are_50(): void
    {
        foreach ([['мешок', '2', '', 'Рис лазер, 25 кг'], ['меш', '2', '25 кг', 'Рис'], ['мешок 25 кг', '2', '', 'Рис'], ['', '2 x 25 кг', '', 'Рис'], ['кг', '2 x 25', '', 'Рис'], ['', '2', '', 'Рис 25 кг']] as [$unit, $count, $pack, $name]) {
            $line = $this->line($unit, $count, '450 000', '900 000', name: $name, pack: $pack, known: '18000');
            $this->assertSame(['50', '2 × 25 кг', '900000.00', '18000'], [$line['quantity'], $line['printed_pack'], $line['amount'], $line['unit_price']], "{$unit} {$count}");
            $this->assertYellow([], $line, "{$unit} {$count}");
            $this->assertSame(['2', '25'], [$line['pack']['count'] ?? null, $line['pack']['each'] ?? null]);
        }
    }

    public function test_the_weight_of_a_sack_printed_then_remembered_then_from_the_price_then_asked(): void
    {
        $kept = $this->kept(pack: '40');
        // Printed
        $line = $this->line('мешок', '1', '300 000', '300 000', name: 'Мука 50 кг', kept: $kept, known: '6100');
        $this->assertSame(['50', '1 × 50 кг'], [$line['quantity'], $line['printed_pack']]);
        // Remembered
        $line = $this->line('мешок', '1', '300 000', '300 000', kept: $kept);
        $this->assertSame(['40', null, '40'], [$line['quantity'], $line['printed_pack'], $line['pack']['each'] ?? null]);
        $this->assertYellow([], $line);
        $this->assertYellow([], $this->line('мешок', '1', '240 000', '240 000', kept: $kept, known: '6100'));
        // Remembered, and the last price speaks of another size: both are offered
        $line = $this->line('мешок', '1', '300 000', '300 000', kept: $kept, known: '6100');
        $this->assertSame(['40', '40'], [$line['quantity'], $line['pack']['each'] ?? null]);
        $this->assertYellow(['pack_differs'], $line);
        $this->assertSame([['quantity' => '40', 'amount' => '300000.00'], ['quantity' => '50', 'amount' => '300000.00']], $line['options']);
        // From the last price
        $line = $this->line('мешок', '1', '300 000', '300 000', known: '6100');
        $this->assertSame(['50', '50'], [$line['quantity'], $line['pack']['each'] ?? null]);
        $this->assertYellow(['pack_from_price'], $line);
        $this->assertSame([['quantity' => '50', 'amount' => '300000.00'], ['quantity' => '25', 'amount' => '300000.00']], $line['options']);
        // Asked: no price to go by, or none that says anything
        foreach ([null, '20000'] as $known) {
            $line = $this->line('мешок', '3', '300 000', '900 000', known: $known);
            $this->assertSame([null, StockLineAsk::PACK, '900000.00', null], [$line['quantity'], $line['ask'], $line['amount'], $line['unit_price']]);
            $this->assertSame(['count' => '3', 'unit' => StockPackUnit::SACK, 'label' => 'qop', 'each' => null], $line['pack']);
        }
    }

    /** What one box holds says nothing about a sack, a packet or a piece. */
    public function test_a_remembered_weight_is_that_of_its_own_pack(): void
    {
        $box = $this->kept(pack: '20', of: StockPackUnit::BOX);
        $this->assertSame('60', $this->line('ящик', '3', '', '', kept: $box)['quantity']);
        foreach (['мешок', 'упак', 'шт', 'бут'] as $unit) {
            $line = $this->line($unit, '3', '', '', kept: $box);
            $this->assertSame([null, StockLineAsk::PACK], [$line['quantity'], $line['ask']], $unit);
        }
        // Eggs in packets: as many as the store said
        $eggs = $this->kept(StockRowUnit::PIECE, pack: '30', of: StockPackUnit::PACK);
        $this->assertSame('90', $this->line('упак', '3', '', '', base: MenuUnit::PIECE, kept: $eggs)['quantity']);
        $this->assertSame(StockLineAsk::PACK, $this->line('кор', '3', '', '', base: MenuUnit::PIECE, kept: $eggs)['ask']);
        // A bunch is not a piece
        $bunch = $this->kept(StockRowUnit::BUNCH, piece: '0.1');
        $this->assertSame([['kg', '1'], ['piece', null]], $this->choices($this->line('кг', '3', '', '', kept: ['unit' => StockRowUnit::KG] + $bunch)));
        $this->assertSame(StockLineAsk::PACK, $this->line('шт', '3', '', '', kept: $bunch)['ask']);
    }

    public function test_bottles_and_packets_with_their_size(): void
    {
        $line = $this->line('шт', '4', '85 000', '340 000', name: 'Масло подсолн., 5 л', base: MenuUnit::LITRE);
        $this->assertSame(['20', 'l', '4 × 5 л'], [$line['quantity'], $line['unit_label'], $line['printed_pack']]);
        $line = $this->line('шт', '6', '24 000', '144 000', name: 'Томатная паста, 0,8 кг', base: null);
        $this->assertSame(['4.8', StockRowUnit::KG, '30000'], [$line['quantity'], $line['unit'], $line['unit_price']]);
        // Kept by the piece: a bottle is one, a box of twelve is twelve
        $this->assertSame('12', $this->line('бут', '12', '', '', name: 'Кола 1,5 л', base: MenuUnit::PIECE)['quantity']);
        $this->assertSame('24', $this->line('кор', '2', '', '', name: 'Кола 12 x 1,5 л', base: MenuUnit::PIECE)['quantity']);
        $this->assertSame('720', $this->line('кор', '2', '', '', name: 'Яйцо, 360 шт', base: MenuUnit::PIECE)['quantity']);
        $this->assertSame('30', $this->line('десяток', '3', '', '', base: MenuUnit::PIECE)['quantity']);
    }

    public function test_a_number_changed_by_hand(): void
    {
        $line = $this->line('кг', ['28', '30'], '4 000', '120 000', known: '3900');
        $this->assertSame(['28', '112000.00', '4000'], [$line['quantity'], $line['amount'], $line['unit_price']]);
        $this->assertYellow(['corrected'], $line);
        $this->assertSame([['quantity' => '28', 'amount' => '112000.00'], ['quantity' => '30', 'amount' => '120000.00']], $line['options']);

        // Without a price the paper's sum belongs to the printed count
        $this->assertSame('112000.00', $this->line('кг', ['28', '30'], '', '120 000')['amount']);
        // The whole text of both numbers counts
        $this->assertSame(['50', '75'], array_column($this->line('', ['2 x 25 кг', '3 x 25 кг'], '', '900 000')['options'], 'quantity'));
        $this->assertSame('2.5', $this->line('', ['2 kg 500', '2 kg 300'], '', '')['quantity']);
        // The price was changed
        $line = $this->line('кг', '10', ['5 000', '4 000'], '40 000');
        $this->assertSame(['50000.00', [['quantity' => '10', 'amount' => '50000.00'], ['quantity' => '10', 'amount' => '40000.00']]], [$line['amount'], $line['options']]);
        // The sum was changed too: that is what was paid
        $this->assertSame('110000.00', $this->line('кг', ['28', '30'], '4 000', ['110 000', '120 000'])['amount']);
    }

    public function test_a_sum_that_is_not_the_count_times_the_price(): void
    {
        $line = $this->line('кг', '10', '5 000', '60 000');
        $this->assertSame('60000.00', $line['amount']);
        $this->assertYellow(['sum'], $line);
        $this->assertSame([['quantity' => '10', 'amount' => '60000.00'], ['quantity' => '10', 'amount' => '50000.00']], $line['options']);
        // Rounded, with VAT in the sum, or the price of a kilogram beside sacks: no mistake
        $this->assertYellow([], $this->line('кг', '3,333', '30 000', '100 000'));
        $this->assertYellow([], $this->line('кг', '10', '50 000', '560 000'));
        $this->assertYellow([], $this->line('мешок', '2', '18 000', '900 000', name: 'Рис 25 кг'));
        $this->assertYellow(['sum'], $this->line('кг', '1', '5 000', '5 200'));
    }

    public function test_a_line_without_a_sum(): void
    {
        $line = $this->line('кг', '10', '5 000', '');
        $this->assertSame('50000.00', $line['amount']);
        $this->assertYellow([], $line);
        $this->assertYellow(['unsure'], $this->line('кг', '10', '5 000', null));
        // No money at all is no doubt: a list of what came
        $line = $this->line('кг', '10', '', '');
        $this->assertNull($line['amount']);
        $this->assertYellow([], $line);
        // Money nobody can read is
        foreach ([null, 'qarzga'] as $sum) {
            $line = $this->line('кг', '10', '', $sum);
            $this->assertNull($line['amount']);
            $this->assertYellow(['unsure'], $line);
        }
        // The price of a kilogram beside a count of sacks, by what a kilogram cost last time
        $this->assertSame('900000.00', $this->line('мешок', '2', '18 000', '', name: 'Рис 25 кг', known: '17500')['amount']);
        $this->assertSame('900000.00', $this->line('мешок', '2', '450 000', '', name: 'Рис 25 кг', known: '17500')['amount']);
    }

    public function test_a_quantity_nobody_can_read_is_asked_or_worked_out_with_a_mark(): void
    {
        $line = $this->line('кг', null, '', '60 000');
        $this->assertSame([null, StockLineAsk::QUANTITY], [$line['quantity'], $line['ask']]);
        $line = $this->line('кг', null, '5 000', '60 000');
        $this->assertSame(['12', null], [$line['quantity'], $line['ask']]);
        $this->assertYellow(['unsure'], $line);
        $this->assertSame(StockLineAsk::QUANTITY, $this->line('кг', null, '7 000', '60 000')['ask'], 'no number goods are weighed in');
        $this->assertSame(StockLineAsk::QUANTITY, $this->line('шт', null, '40 000', '60 000', base: MenuUnit::PIECE)['ask'], 'nobody brings one and a half');
    }

    public function test_a_factor_of_a_thousand_never_passes_unmarked(): void
    {
        // The whole paper writes 760 for 760 000
        $this->assertSame('760000.00', $this->line('kg', '8', '', '760', thousands: true)['amount']);
        $line = $this->line('kg', '8', '', '1 200', thousands: true);
        $this->assertSame('1200000.00', $line['amount']);
        $this->assertYellow(['unsure'], $line);
        // One short number among full ones
        $line = $this->line('kg', '8', '', '760');
        $this->assertSame(['760000.00', [['quantity' => '8', 'amount' => '760000.00'], ['quantity' => '8', 'amount' => '760.00']]], [$line['amount'], $line['options']]);
        $this->assertYellow(['unsure'], $line);
        $line = $this->line('kg', '8', '95', '');
        $this->assertSame('760000.00', $line['amount']);
        $this->assertYellow(['unsure'], $line);
        $this->assertYellow(['unsure'], $this->line('kg', '30', '4', '120'));
        // The line's own arithmetic proves it
        foreach ([['102', '1 530 000'], ['102 000', '1530']] as [$price, $sum]) {
            $this->assertSame('1530000.00', $this->line('kg', '15', $price, $sum === '1530' ? '1 530 000' : $sum)['amount']);
        }
        $this->assertYellow([], $this->line('kg', '15', '102', '1 530 000'));
        $this->assertSame('510000.00', $this->line('kg', '5', '102 000', '510')['amount']);
        $this->assertYellow([], $this->line('kg', '5', '102 000', '510'));
        // A cheap thing is cheap
        $line = $this->line('шт', '100', '500', '50 000', base: MenuUnit::PIECE);
        $this->assertSame('50000.00', $line['amount']);
        $this->assertYellow([], $line);
    }

    public function test_whether_a_whole_paper_leaves_its_thousands_out(): void
    {
        $paper = fn (string ...$sums) => Paper::inThousands(array_map(fn (string $sum) => $this->row('kg', '1', '', $sum), $sums));
        $this->assertTrue($paper('760', '50', '80', '15'));
        $this->assertTrue($paper('760', '1 200'));
        $this->assertFalse($paper('760', '50 000'));
        $this->assertFalse($paper('760', '5 000'));
        $this->assertFalse($paper('760 ming', '50 ming'));
        $this->assertTrue($paper('760', '50 ming'));
        $this->assertFalse($paper('760', '850,00'), 'whoever prints tiyin leaves no thousands out');
        $this->assertFalse($paper());
        // Whoever prints the tiyin of a round sum writes it in full
        foreach (['85,00', '850.0', '85.0', '85,00 сум'] as $alone) {
            $this->assertFalse($paper($alone), $alone);
            $line = $this->line('кг', '1', '', $alone, thousands: $paper($alone));
            $this->assertYellow(['unsure'], $line);
            $this->assertCount(2, $line['options']);
        }
        $this->assertTrue($paper('12,5', '760'));
    }

    public function test_one_and_a_half_kilos_or_fifteen_hundred_eggs(): void
    {
        $this->assertSame('1.5', $this->line('кг', '1,500', '', '')['quantity']);
        $this->assertSame('1500', $this->line('кг', '1.500', '6 000', '9 000 000')['quantity']);
        $this->assertSame('1500', $this->line('шт', '1.500', '', '', base: MenuUnit::PIECE)['quantity']);
        $this->assertSame('2', $this->line('шт', '2,000', '', '', base: MenuUnit::PIECE)['quantity']);
        // With a full stop it is two, or two thousand
        $line = $this->line('шт', '2.000', '', '', base: MenuUnit::PIECE);
        $this->assertYellow(['unsure'], $line);
        $this->assertSame(['2', '2000'], array_column($line['options'], 'quantity'));
        $this->assertYellow([], $this->line('шт', '2.000', '1 500', '3 000', base: MenuUnit::PIECE));
        // Kilograms with a space: the arithmetic of the line tells, or the row says so
        $this->assertSame('2.5', $this->line('кг', '2 500', '10 000', '25 000')['quantity']);
        $this->assertYellow([], $this->line('кг', '2 500', '10 000', '25 000 000'));
    }

    /** @param  list<string|null>  $quantities  the one taken, and the other */
    private function assertBoth(array $quantities, array $line, string $message = ''): void
    {
        $this->assertYellow(['unsure'], $line, $message);
        $this->assertSame([$quantities[0], $quantities], [$line['quantity'], array_column($line['options'], 'quantity')], $message);
    }

    /** Bottles by the bottle, or boxes of twelve by the box: the unit "шт" says neither. */
    public function test_a_box_in_the_name_beside_a_count_of_bottles(): void
    {
        foreach (['Кола 0,5л х12', 'Кола 12 x 0,5 л', 'Кола 0,5 л 12 шт'] as $name) {
            foreach (['шт', 'бут', ''] as $unit) {
                $this->assertBoth(['24', '288'], $this->line($unit, '24', '5 000', '120 000', name: $name, base: MenuUnit::PIECE, likely: 'piece'), "{$name}, {$unit}");
                $line = $this->line($unit, '24', '5 000', '120 000', name: $name, base: MenuUnit::LITRE);
                $this->assertBoth(['12', '144'], $line, "{$name}, {$unit}");
                $this->assertSame('24 × 0,5 л', str_replace('0,5л', '0,5 л', $line['printed_pack']));
            }
        }
        $this->assertBoth(['24', '288'], $this->line('шт', '24', '', '', name: 'Кола', pack: '12 x 0,5 л', base: MenuUnit::PIECE));
        // Boxes are boxes
        $line = $this->line('кор', '2', '', '', name: 'Кола 0,5л х12', base: MenuUnit::PIECE);
        $this->assertSame('24', $line['quantity']);
        $this->assertYellow([], $line);
        $this->assertYellow([], $this->line('кор', '2', '', '', name: 'Кола 0,5л х12', base: MenuUnit::LITRE));
    }

    /** No unit on the paper, and this store has had it by the sack: two kilograms, or two sacks. */
    public function test_no_unit_beside_a_remembered_sack(): void
    {
        $sack = $this->kept(pack: '25');
        $this->assertBoth(['2', '50'], $this->line('', '2', '', '', kept: $sack));
        $this->assertBoth(['2', '50'], $this->line('', '2', '', '30 000', kept: $sack));
        $this->assertBoth(['2', '60'], $this->line('', '2', '', '', base: MenuUnit::PIECE, likely: 'piece', kept: $this->kept(StockRowUnit::PIECE, pack: '30', of: StockPackUnit::BOX)));
        // The price of a sack: both, and the price looks odd too
        $line = $this->line('', '2', '', '300 000', kept: $sack, known: '6000');
        $this->assertSame([['2', '50'], ['unsure', 'price']], [array_column($line['options'], 'quantity'), array_column($line['marks'], 'value')]);
        // More than a sack holds, or no whole number of them: still nobody has said it
        $this->assertBoth(['40', '1000'], $this->line('', '40', '', '', kept: $sack));
        $this->assertBoth(['2.5', '62.5'], $this->line('', '2,5', '', '30 000', kept: $sack));
        // No doubt: it cost what so many kilograms cost
        $this->assertYellow([], $this->line('', '2', '', '12 000', kept: $sack, known: '6000'));
        $this->assertYellow([], $this->line('', '40', '6 200', '248 000', kept: $sack, known: '6000'));
        $this->assertYellow([], $this->line('', '2,5', '', '15 000', kept: $sack, known: '6000'));
        $this->assertYellow([], $this->line('кг', '2', '', '', kept: $sack));
        $this->assertYellow([], $this->line('', '2', '', '', kept: $this->kept()));
    }

    /** "кг" in one column and "мешок" in another. */
    public function test_kilograms_beside_a_word_for_a_pack(): void
    {
        $this->assertYellow(['unsure'], $this->line('кг', '2', '', '', pack: 'мешок'));
        $this->assertYellow(['unsure'], $this->line('', '2 кг', '', '', pack: 'мешок'));
        $this->assertBoth(['2', '50'], $this->line('кг', '2', '', '', pack: 'мешок', kept: $this->kept(pack: '25')));
        $this->assertYellow([], $this->line('кг', '50', '', '300 000', pack: 'мешок', known: '6100'), 'what a kilogram costs says so');
        $this->assertBoth(['50', '1250'], $this->line('кг', '50', '', '', pack: 'мешок', kept: $this->kept(pack: '25')));
        $this->assertYellow([], $this->line('кг', '50', '', '', pack: 'мешок 25 кг'));
    }

    public function test_grams_with_three_decimals(): void
    {
        $this->assertBoth(['1.5', '0.0015'], $this->line('гр', '1.500', '', ''));
        $this->assertBoth(['1.5', '0.0015'], $this->line('', '1,500 гр', '', ''));
        $this->assertBoth(['25', '0.025'], $this->line('мл', '25.000', '', '', base: MenuUnit::LITRE));
        $this->assertBoth(['0.50025', '500.25'], $this->line('г', '500,250', '', ''), 'scales weigh so');
        // Whatever the money says: 1,25 x 80 000 is the price of 1 kg 250
        foreach ([['гр', '1.500', '30', '45 000', '1.5'], ['гр', '1.250', '80 000', '100 000', '1.25'], ['гр', '0,750', '80 000', '60 000', '0.75'], ['гр', '0,750', '', '', '0.75'], ['гр', '0,5', '', '40 000', '0.5'],
            ['', '0.5 гр', '', '', '0.5'], ['г', '500,250', '10 000', '5 002 500', '500.25'], ['г', '500,250', '10 000', '5 002,50', '0.50025']] as [$unit, $count, $price, $sum, $quantity]) {
            $line = $this->line($unit, $count, $price, $sum);
            $this->assertSame([$quantity, true], [$line['quantity'], in_array('unsure', array_column($line['marks'], 'value'), true)], "{$count} {$unit}, {$sum}");
        }
        $this->assertBoth(['0.5', '0.0005'], $this->line('мл', '0,500', '', '', base: MenuUnit::LITRE));
        $this->assertSame(StockLineAsk::QUANTITY, $this->line('', '2 кг 0,500 гр', '', '')['ask']);
        $this->assertYellow([], $this->line('гр', '1 500', '', ''));
        $this->assertYellow([], $this->line('кг', '1.500', '', ''));
        // In a size too
        $this->assertBoth(['3', '0.003'], $this->line('шт', '2', '', '', name: 'Сыр 1.500 гр'));
        $this->assertBoth(['3', '0.003'], $this->line('', '2 x 1.500 гр', '', ''));
    }

    /** 80 000 beside "250 гр" is what a kilogram costs. */
    public function test_a_price_beside_grams(): void
    {
        $line = $this->line('гр', '250', '80 000', '');
        $this->assertYellow(['unsure'], $line);
        $this->assertSame(['20000.00', ['20000.00', '20000000.00']], [$line['amount'], array_column($line['options'], 'amount')]);
        $this->assertSame(['40000.00', ['40000.00', '40000000.00']], [($line = $this->line('мл', '500', '80 000', '', base: MenuUnit::LITRE))['amount'], array_column($line['options'], 'amount')]);
        // The last price, or the sum, says which
        $line = $this->line('гр', '250', '80 000', '', known: '78000');
        $this->assertSame('20000.00', $line['amount']);
        $this->assertYellow([], $line);
        $this->assertSame('20000.00', $this->line('гр', '250', '80', '', known: '78000')['amount'], 'thousands left out');
        foreach ([['80 000', '20 000'], ['800', '200 000']] as [$price, $sum]) {
            $line = $this->line('гр', '250', $price, $sum);
            $this->assertSame([str_replace(' ', '', $sum) . '.00', []], [$line['amount'], $line['marks']]);
        }
        // Of a ton, or of one of its kilograms
        $this->assertYellow(['unsure'], $this->line('т', '1,5', '4 000', ''));
        $this->assertSame('6000000.00', $this->line('т', '1,5', '4 000', '', known: '3900')['amount']);
    }

    /** "1,4-1,6 кг" is what one weighs, more or less: how much came nobody can say from it. */
    public function test_a_range_is_no_weight(): void
    {
        foreach (['Курица 200/300 г', 'Курица 0,8~1 кг', 'Курица до 1,5 кг', 'Курица 1,5/2 кг', 'Курица 1/2 кг', 'Курица ~1,5 кг', 'Курица около 1,5 кг', 'Курица 1,5 кг gacha', 'Курица >1 кг', 'Курица 1,4-1,6 кг', 'Курица 1,4 – 1,6 кг', 'Курица 1,4кг-1,6кг', 'Курица 1400-1600 г', 'Курица от 1,4 до 1,6 кг', 'Курица (1.4…1.6 кг)'] as $name) {
            foreach ([MenuUnit::KG, null] as $base) {
                $line = $this->line('шт', '10', '', '450 000', name: $name, base: $base);
                $this->assertSame([null, StockLineAsk::PACK, null, 'kg'], [$line['quantity'], $line['ask'], $line['printed_pack'], $line['unit']->value], $name);
            }
            $this->assertYellow([], $this->line('кг', '15,2', '', '450 000', name: $name));
        }
        foreach ([['шт', '300-400 г'], ['шт (300-400 г)', '']] as [$unit, $pack]) {
            $this->assertSame(StockLineAsk::PACK, $this->line($unit, '3', '', '', name: 'Филе', pack: $pack)['ask']);
        }
        $this->assertSame('Курица', PackSize::cut('Курица 1,4-1,6 кг'));
        // Eggs by the packet of ten to twelve
        $this->assertSame(StockLineAsk::PACK, $this->line('упак', '3', '', '', name: 'Яйцо 10-12 шт', base: MenuUnit::PIECE)['ask']);
        // Not from and to
        foreach (['Кола-2 - 1 л', 'Мука в/с-1 кг'] as $name) {
            $this->assertSame('1', (string) PackSize::read($name)?->each, $name);
        }
    }

    /** The name says one weight and the column another. */
    public function test_two_weights_that_differ(): void
    {
        $this->assertBoth(['100', '50'], $this->line('меш', '2', '', '', name: 'Рис 25 кг', pack: '50 кг'));
        $this->assertBoth(['100', '50'], $this->line('меш 50 кг', '2', '', '', name: 'Рис 25 кг'));
        $this->assertBoth(['100', '50'], $this->line('', '2 x 50 кг', '', '', name: 'Рис 25 кг'));
        $this->assertBoth(['50', '100'], $this->line('меш', '2', '', '', name: 'Мука 50 кг 25 кг'));
        $this->assertYellow([], $this->line('меш', '2', '', '', name: 'Рис 25 кг', pack: '25 кг'));
        $this->assertYellow([], $this->line('кор', '2', '', '', name: 'Кола 1 л', pack: '12 x 1 л', base: MenuUnit::LITRE));
        $this->assertYellow([], $this->line('кг', '100', '', '', name: 'Рис 25 кг', pack: '50 кг'));
    }

    /** "2" of something whose name says how much is in one: two, or two of those. */
    public function test_a_size_nobody_counted_by(): void
    {
        $line = $this->line('кг', '2', '', '900 000', name: 'Рис 25 кг');
        $this->assertYellow(['unsure'], $line);
        $this->assertSame([['quantity' => '2', 'amount' => '900000.00'], ['quantity' => '50', 'amount' => '900000.00']], $line['options']);
        $this->assertYellow([], $this->line('кг', '2', '', '36 000', name: 'Рис 25 кг', known: '17500'), 'what it cost says which');
        $this->assertYellow([], $this->line('кг', '50', '', '900 000', name: 'Рис 25 кг'));
        $line = $this->line('шт', '2', '', '', name: 'Яйцо, 30 шт', base: MenuUnit::PIECE);
        $this->assertSame([['2', '60'], ['unsure']], [array_column($line['options'], 'quantity'), array_column($line['marks'], 'value')]);
        // A name with two weights, or a bottle and a box of them
        $this->assertYellow(['unsure'], $this->line('меш', '2', '', '', name: 'Мука 50 кг 25 кг'));
        $this->assertYellow(['unsure'], $this->line('шт', '3', '', '', name: 'Кола 1,5 л, 12 шт', base: MenuUnit::LITRE));
    }

    public function test_the_price_beside_the_last_one(): void
    {
        $this->assertYellow([], $this->line('кг', '1', '', '15 000', known: '5000'));
        $this->assertYellow(['price'], $this->line('кг', '1', '', '15 100', known: '5000'));
        $this->assertYellow(['price'], $this->line('кг', '1', '', '1 600', known: '5000'));
        $this->assertYellow([], $this->line('кг', '1', '', '15 100', known: null));
    }

    public function test_the_first_price_of_an_ingredient(): void
    {
        $packed = ['мешок', '2', '450 000', '900 000'];
        $this->assertYellow(['first_price'], $this->line(...$packed, name: 'Рис 25 кг', priced: false));
        $this->assertYellow([], $this->line(...$packed, name: 'Рис 25 кг', base: null, priced: false), 'a new one says "yangi" itself');
        $this->assertYellow([], $this->line('кг', '2', '', '900 000', priced: false), 'the quantity stands on the paper');
    }

    /** What did not come, went back or cost nothing is left out until a person says otherwise, with a word why. */
    public function test_lines_that_are_no_receipt(): void
    {
        $out = fn (string $count, string $price, string $sum, string $name = 'Мука') => ($line = $this->line('кг', $count, $price, $sum, name: $name)) ? [$line['leave_out']?->value, $line['quantity'], $line['amount'], $line['ask']?->value] : null;
        $back = ['return', null, null, 'quantity'];
        $this->assertSame($back, $out('-5', '6 000', '-30 000'));
        $this->assertSame($back, $out('5', '6 000', '-30 000'));
        $this->assertSame($back, $out('5', '6 000', '30 000', 'Возврат: мука'));
        $this->assertSame($back, $out('5', '6 000', '30 000', 'Un (qaytarildi)'));
        $this->assertSame(['nothing', null, null, 'quantity'], $out('0', '6 000', '0'));
        $this->assertSame(['nothing', null, null, 'quantity'], $out('0,000', '', ''));
        $this->assertSame(['nothing', null, null, 'quantity'], $out('', '6 000', '0,00'));
        // A misread digit, more likely
        $this->assertSame([null, '5', '30000.00', null], $out('0', '6 000', '30 000'));
        $this->assertSame([null, null, '30000.00', 'quantity'], $out('0', '', '30 000'));
        // It came, and cost nothing
        $this->assertSame(['free', '5', null, null], $out('5', '0', '0'));
        $this->assertSame(['free', '5', null, null], $out('5', '6 000', '0.00 сум'));
        $this->assertSame(['free', '5', null, null], $out('5', '0', ''));
        $this->assertSame([null, '5', null, null], $out('5', '', ''));
        $this->assertSame([[], []], [$this->line('кг', '5', '—', '-')['marks'], $this->line('кг', '5', '0', '0')['marks']], 'a dash is no sum nobody can read');
    }

    public function test_the_readers_own_doubt(): void
    {
        $this->assertYellow(['unsure'], $this->line('кг', '1', '', '5 000', sure: false));
    }

    // --- Bunches, and the choice of the unit --------------------------------------------------------------------------

    public function test_bunches_of_something_kept_by_the_piece(): void
    {
        $line = $this->line('пучок', '20', '1 500', '30 000', base: MenuUnit::PIECE, likely: 'bunch');
        $this->assertSame(['20', StockRowUnit::BUNCH, "bog'lam", '1500'], [$line['quantity'], $line['unit'], $line['unit_label'], $line['unit_price']]);
        $this->assertSame([['bunch', '1'], ['kg', null]], $this->choices($line));
        $this->assertYellow([], $line);
    }

    public function test_bunches_of_something_kept_in_kilograms(): void
    {
        $line = $this->line("bog'", '20', '', '30 000', likely: 'bunch', known: '15000');
        $this->assertSame(['20', StockRowUnit::BUNCH, StockLineAsk::PACK], [$line['quantity'], $line['unit'], $line['ask']]);
        $this->assertSame(['count' => '20', 'unit' => StockPackUnit::BUNCH, 'label' => "bog'lam", 'each' => null], $line['pack']);
        $this->assertSame([['bunch', null], ['kg', '1']], $this->choices($line));
        // Told once
        $line = $this->line("bog'", '20', '', '30 000', kept: $this->kept(StockRowUnit::BUNCH, piece: '0.1'), known: '15000');
        $this->assertSame([null, '0.1', '1500', '1500'], [$line['ask'], $line['pack']['each'] ?? null, $line['unit_price'], $line['last_price']]);
        $this->assertYellow([], $line);
        // The paper says it
        $this->assertSame('0.1', $this->line('пучок', '20', '', '', pack: '100 гр')['pack']['each'] ?? null);
    }

    public function test_kilograms_of_something_kept_by_the_bunch(): void
    {
        $line = $this->line('кг', '2', '', '30 000', base: MenuUnit::PIECE, likely: 'bunch', kept: $this->kept(StockRowUnit::BUNCH, piece: '0.1', weighed: StockRowUnit::KG), known: '1500');
        $this->assertSame(['2', StockRowUnit::KG, null, '15000', '15000'], [$line['quantity'], $line['unit'], $line['ask'], $line['unit_price'], $line['last_price']]);
        $this->assertSame([['kg', '0.1'], ['bunch', '1']], $this->choices($line));
        $this->assertSame(StockLineAsk::PACK, $this->line('кг', '2', '', '', base: MenuUnit::PIECE)['ask']);
    }

    public function test_the_unit_a_paper_does_not_say(): void
    {
        // What the store chose last time, else what the ingredient is kept in, else the likelier one
        $greens = fn (?MenuUnit $base, ?array $kept = null) => $this->line('', '', '', '15 ming', base: $base, kept: $kept, likely: 'bunch');
        $this->assertSame([['bunch', null], ['kg', '1']], $this->choices($greens(MenuUnit::KG, $this->kept(StockRowUnit::BUNCH))));
        $this->assertSame([['kg', '1'], ['bunch', null]], $this->choices($greens(MenuUnit::KG)));
        $this->assertSame([['bunch', '1'], ['kg', null]], $this->choices($greens(MenuUnit::PIECE)));
        $line = $greens(null);
        $this->assertSame([['bunch', '1'], ['kg', '1']], $this->choices($line), 'a new one is kept in what is chosen');
        $this->assertSame([StockLineAsk::QUANTITY, null, '15000.00', []], [$line['ask'], $line['quantity'], $line['amount'], $line['marks']]);

        // A quantity without a unit is taken for the ingredient's own, and marked; not when the store said it before
        $this->assertYellow(['unsure'], $this->line('', '5', '', '15 ming'));
        $this->assertYellow([], $this->line('', '5', '', '15 ming', kept: $this->kept()));
        $this->assertSame([['kg', '1'], ['piece', null]], $this->choices($this->line('кг', '5', '', '')));
        $this->assertSame([['l', '1'], ['kg', '1'], ['piece', '1']], $this->choices($this->line('л', '5', '', '', base: null)));
    }

    // --- Which ingredient ---------------------------------------------------------------------------------------------

    public function test_which_ingredient_a_line_is(): void
    {
        $known = fn (int $id, string $name, ?MenuUnit $base = MenuUnit::KG, bool $prepared = false, bool $archived = false) => compact('id', 'name', 'base', 'prepared', 'archived');
        $goods = new Goods([
            $known(1, 'Piyoz'), $known(2, 'Sabzi'), $known(3, 'Oq piyoz'), $known(4, 'Zira', archived: true), $known(5, 'Qiyma', prepared: true),
            $known(6, "Ko'kat", base: null), $known(7, 'Tuz'), $known(8, 'Xamir', prepared: true), $known(9, 'Xamir (sotib olingan)'),
        ], [
            NameKey::of('Лук репчатый') => $this->kept(id: 3),
            NameKey::of('Соль') => ['ingredient_id' => 77] + $this->kept(),
        ]);
        $is = fn (string $printed, ?int $picked = null, string $new = 'Yangi') => ($found = $goods->find($printed, $picked, $new)) ? [$found['ingredient']['id'] ?? null, $found['new'], $found['read']] : null;

        $this->assertSame([3, null, false], $is('Лук репчатый', 1), 'what this store said last time comes first');
        $this->assertSame([1, null, false], $is('ПИЁЗ', 2), 'the same name in other letters');
        $this->assertSame([2, null, false], $is('Sabzi, 25 kg', null), 'the size is no part of the name');
        $this->assertSame([4, null, false], $is('Zira'), 'an archived one comes back');
        $this->assertSame([2, null, true], $is('Морковь', 2), "the reader's pick");
        $this->assertSame([7, null, true], $is('Соль', 7), 'one that was deleted since is forgotten');
        $this->assertSame([null, 'Tomat pastasi', true], $is('Томатная паста, 0,8 кг', null, 'tomat pastasi'));
        $this->assertSame([1, null, true], $is('Лук', null, 'piyoz'), 'a new name that is ours is ours');
        $this->assertSame([null, 'Томатная паста', true], $is('Томатная паста, 0,8 кг', null, ''));
        $this->assertSame([null, 'Томатная паста', true], $is('Томатная паста, 0,8 кг', 999, ''));
        $this->assertSame([null, 'Qiyma (sotib olingan)', false], $is('Qiyma'), 'the kitchen makes it: what was bought is another one');
        $this->assertSame([9, null, false], $is('Xamir'));
        $this->assertSame([null, "Ko'kat", false], $is("Ko'kat"), 'no unit yet: gets it here');
    }

    // --- The reader's answer ------------------------------------------------------------------------------------------

    public function test_a_readers_answer_is_checked_and_cut(): void
    {
        $of = fn (array $answer) => Paper::of(new PictureAnswer($answer, 900, 1000), [5 => 'Piyoz']);
        $this->assertNull($of([]));
        $this->assertNull($of(['readable' => false, 'lines' => [['name' => 'Лук']]]));
        $this->assertNull($of(['readable' => true, 'lines' => [['name' => ' '], 'junk', 7]]));

        $page = $of(['readable' => true, 'number' => '№ 418', 'supplier' => str_repeat('a', 400), 'lines' => [
            ['name' => "Лук\n репчатый", 'ingredient_id' => 5, 'count' => ['state' => 'corrected', 'seen' => ['28', '30', '31']], 'kept' => 'bunch', 'sure' => true],
            ['name' => 'Морковь', 'ingredient_id' => 6, 'count' => ['state' => 'clear', 'printed' => '20'], 'sum' => 'junk', 'kept' => 'mile', 'box' => ['left' => 90, 'top' => 100, 'right' => 450, 'bottom' => 200]],
            ...array_fill(0, 200, ['name' => 'x']), ['name' => ' '],
        ]]);
        $this->assertNotNull($page);
        $this->assertSame(['418', 255, 100, 102], [$page['number'], mb_strlen($page['supplier']), count($page['lines']), $page['cut'] ?? null]);
        [$onion, $carrot] = $page['lines'];
        $this->assertSame(['Лук репчатый', 5, ['state' => 'corrected', 'seen' => ['28', '30']], 'bunch', true], [$onion['name'], $onion['ingredient_id'], $onion['count'], $onion['kept'], $onion['sure']]);
        $this->assertSame([null, ['state' => 'clear', 'seen' => ['20']], ['state' => 'unreadable', 'seen' => []], 'kg', false], [$carrot['ingredient_id'], $carrot['count'], $carrot['sum'], $carrot['kept'], $carrot['sure']]);
        $this->assertSame(['x' => 0.1, 'y' => 0.1, 'w' => 0.4, 'h' => 0.1], $carrot['box']);
    }

    public function test_the_approved_invoice(): void
    {
        $names = [1 => ["Go'sht (mol, suyaksiz)", MenuUnit::KG, '95000'], 2 => ['Guruch (lazer)', MenuUnit::KG, '17500'], 3 => ["O'simlik yog'i", MenuUnit::LITRE, '16800'],
            4 => ['Piyoz', MenuUnit::KG, '3900'], 5 => ['Sabzi', MenuUnit::KG, '5000'], 6 => ['Un (oliy nav)', MenuUnit::KG, '6100']];
        $sheet = $this->sheet(new Picture('', 900, 1000), $names);
        $lines = $sheet->lines(array_map(fn (array $one) => $one[2], $names), array_fill_keys(array_keys($names), true), true);
        $this->assertSame([
            ['1-1', 1, null, '15', 'kg', '1530000.00', []],
            ['1-2', 2, null, '50', 'kg', '900000.00', []],
            ['1-3', 3, null, '20', 'l', '340000.00', []],
            ['1-4', 4, null, '28', 'kg', '112000.00', ['corrected']],
            ['1-5', 5, null, '20', 'kg', '100000.00', []],
            ['1-6', null, 'Tomat pastasi', '4.8', 'kg', '144000.00', []],
            ['1-7', 6, null, '50', 'kg', '300000.00', ['pack_from_price']],
        ], array_map(fn (array $line) => [$line['key'], $line['ingredient']['id'] ?? null, $line['new']['name'] ?? null, $line['quantity'], $line['unit_label'], $line['amount'], array_column($line['marks'], 'value')], $lines));
        $this->assertSame('3426000.00', Sheet::total($lines));
        $this->assertSame(['number' => '418', 'date' => '2026-12-30', 'supplier' => 'ООО «Namuna Savdo»', 'total' => '3434000.00'], $sheet->head(CarbonImmutable::parse('2026-12-31')));
    }

    public function test_the_approved_list_from_the_market(): void
    {
        $sheet = $this->sheet(new Picture('', 900, 760), [1 => ["Go'sht (mol, suyaksiz)", MenuUnit::KG, null], 2 => ['Sabzi', MenuUnit::KG, null]]);
        $lines = $sheet->lines([], [], true);
        $this->assertSame([[1, null, '8', '760000.00', null], [2, null, '10', '50000.00', null], [null, 'Pomidor', '5', '80000.00', null], [null, "Ko'kat", null, '15000.00', 'quantity'], [null, 'Tuz', '2', '6000.00', null]],
            array_map(fn (array $line) => [$line['ingredient']['id'] ?? null, $line['new']['name'] ?? null, $line['quantity'], $line['amount'], $line['ask']?->value], $lines));
        $this->assertSame([], array_merge(...array_column($lines, 'marks')));
        $this->assertSame(['911000.00', '911000.00'], [Sheet::total($lines), $sheet->head(CarbonImmutable::parse('2026-12-31'))['total']]);
        $this->assertSame(["Go'sht", 'Sabzi', 'Pomidor', "Ko'kat", 'Tuz'], array_values($sheet->printed()));
    }

    /** A long paper on two photos: what stands at the foot of the one and at the head of the other is one and the same. */
    public function test_photos_that_overlap(): void
    {
        $page = fn (string ...$rows) => Paper::of(new PictureAnswer(['readable' => true, 'lines' => array_map(function (string $row) {
            [$name, $count, $sum] = explode('|', $row);

            return ['name' => $name, 'unit' => 'кг', 'count' => ['state' => 'clear', 'printed' => $count], 'price' => ['state' => 'clear', 'printed' => ''], 'sum' => ['state' => 'clear', 'printed' => $sum], 'kept' => 'kg', 'sure' => true];
        }, $rows)], 900, 1000), []);
        $repeated = function (?array ...$pages): array {
            $lines = (new Sheet(array_combine(range(1, count($pages)), $pages), new Goods([], [])))->lines([], [], true);

            return array_values(array_map(fn (array $line) => $line['key'], array_filter($lines, fn (array $line) => in_array('repeated', array_column($line['marks'], 'value'), true))));
        };
        $this->assertSame(['2-1', '2-2'], $repeated($page('Лук|5|20 000', 'Мука|2|12 000', 'Соль|1|3 000'), $page('Мука|2|12000', 'СОЛЬ|1|3 000', 'Рис|4|70 000')));
        // Cut off at the edge, and read another way
        $this->assertSame(['2-1'], $repeated($page('Лук|5|20 000', 'Мука|2|12 000', 'Со|1|'), $page('Мука|2|12 000', 'Соль|1|3 000')));
        // Twice on a paper, not at the joint; and another quantity at it
        $this->assertSame([], $repeated($page('Мука|2|12 000', 'Лук|5|20 000', 'Чай|1|9 000'), $page('Рис|4|70 000', 'Сок|1|8 000', 'Мука|2|12 000')));
        $this->assertSame([], $repeated($page('Лук|5|20 000', 'Мука|2|12 000'), $page('Мука|3|18 000', 'Рис|4|70 000')));
        $this->assertSame([], $repeated($page('Мука|2|12 000', 'Мука|2|12 000')));
    }

    // --- Shared -------------------------------------------------------------------------------------------------------

    /**
     * @param  array<int, array{string, MenuUnit, string|null}>  $names
     */
    private function sheet(Picture $picture, array $names): Sheet
    {
        $offered = array_map(fn (array $one) => $one[0], $names);
        $page = Paper::of((new FakeStockReader)->read($picture, $offered), $offered);
        $this->assertNotNull($page);

        return new Sheet([1 => $page], new Goods(array_map(fn (int $id, array $one) => ['id' => $id, 'name' => $one[0], 'base' => $one[1], 'prepared' => false, 'archived' => false], array_keys($names), array_values($names)), []));
    }

    /** null: unreadable; two: changed by hand, the newest first */
    private function row(string $unit, string|array|null $count, string|array|null $price, string|array|null $sum, string $name = 'Мука', string $pack = '', string $likely = 'kg', bool $sure = true): array
    {
        $number = fn (string|array|null $seen) => match (true) {
            $seen === null => ['state' => 'unreadable'],
            is_array($seen) => ['state' => 'corrected', 'seen' => $seen],
            default => ['state' => 'clear', 'printed' => $seen],
        };
        $page = Paper::of(new PictureAnswer(['readable' => true, 'lines' => [[
            'name' => $name, 'unit' => $unit, 'pack' => $pack, 'count' => $number($count), 'price' => $number($price), 'sum' => $number($sum), 'kept' => $likely, 'sure' => $sure,
        ]]], 900, 1000), []);
        $this->assertNotNull($page);

        return $page['lines'][0];
    }

    private function line(string $unit, string|array|null $count, string|array|null $price, string|array|null $sum, string $name = 'Мука', string $pack = '', ?MenuUnit $base = MenuUnit::KG,
        string $likely = 'kg', ?array $kept = null, ?string $known = null, bool $priced = true, bool $seesMoney = true, bool $thousands = false, bool $sure = true): array
    {
        return LineNumbers::of($this->row($unit, $count, $price, $sum, $name, $pack, $likely, $sure), $base, $kept, $thousands, $known, $priced, $seesMoney);
    }

    private function kept(StockRowUnit $unit = StockRowUnit::KG, ?string $pack = null, ?string $piece = null, int $id = 1, StockPackUnit $of = StockPackUnit::SACK, ?StockRowUnit $weighed = null): array
    {
        return ['ingredient_id' => $id, 'unit' => $unit, 'pack_each' => $pack, 'pack_unit' => $pack === null ? null : $of, 'piece_each' => $piece, 'piece_unit' => $piece === null ? null : $weighed ?? $unit];
    }

    /** @return list<array{string, string|null}> */
    private function choices(array $line): array
    {
        return array_map(fn (array $unit) => [$unit['unit']->value, $unit['each']], $line['units']);
    }

    /** @param  list<string>  $marks */
    private function assertYellow(array $marks, array $line, string $message = ''): void
    {
        $this->assertSame($marks, array_column($line['marks'], 'value'), $message);
    }
}
