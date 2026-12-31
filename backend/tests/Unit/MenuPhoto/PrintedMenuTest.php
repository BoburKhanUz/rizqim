<?php

namespace Tests\Unit\MenuPhoto;

use App\Domain\Ai\PictureAnswer;
use App\Domain\MenuPhoto\Printed\DishList;
use App\Domain\MenuPhoto\Printed\ImportItems;
use App\Domain\MenuPhoto\Printed\NameKey;
use App\Domain\MenuPhoto\Printed\PriceZeros;
use App\Domain\MenuPhoto\Printed\PrintedPrice;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What becomes of a reader's answer (docs/MENU_PHOTO.md): prices, names, zeros, twins, what the menu has already. */
class PrintedMenuTest extends TestCase
{
    /**
     * @return array<string, array{string, int|null, int|null}>  as printed, in so'm, in so'm on a menu that leaves the thousands out
     */
    public static function prices(): array
    {
        return [
            'spaced' => ['25 000', 25000, 25000],
            'a no-break space' => ["25\u{A0}000", 25000, 25000],
            'dotted' => ['25.000', 25000, 25000],
            'with a comma' => ['25,000', 25000, 25000],
            'plain' => ['25000', 25000, 25000],
            'with the currency' => ["25 000 so'm", 25000, 25000],
            'with another apostrophe' => ['25 000 soʻm.', 25000, 25000],
            'in Cyrillic' => ['25 000 сўм', 25000, 25000],
            'a dash after it' => ['25 000,-', 25000, 25000],
            'with tiyin' => ['25 000.00', 25000, 25000],
            'a word' => ['25 ming', 25000, 25000],
            'a word in Cyrillic' => ['25 минг', 25000, 25000],
            'a letter' => ['25k', 25000, 25000],
            'half a thousand' => ['12,5 ming', 12500, 12500],
            'a big one' => ['1 250 000', 1250000, 1250000],
            'bare' => ['25', 25, 25000],
            'bare with a half' => ['25.5', null, 25500],
            'with a straight apostrophe less common' => ['25 000 so´m', 25000, 25000],
            'without the apostrophe' => ['25 000 som', 25000, 25000],
            'sum' => ['25 000 SUM', 25000, 25000],
            'soum' => ['25,000 soum', 25000, 25000],
            'uzs' => ['25 000 UZS', 25000, 25000],
            'the currency before' => ['UZS 25,000', 25000, 25000],
            'the currency before, in Uzbek' => ["so‘m: 25 000", 25000, 25000],
            'the currency before, in Russian' => ['сум 25000', 25000, 25000],
            'р' => ['25 000 р.', 25000, 25000],
            'т.с.' => ['25 т.с.', 25000, 25000],
            'тыс.' => ['25 тыс.', 25000, 25000],
            'тысяч and the currency' => ['25 тысяч сум', 25000, 25000],
            'ming and the currency' => ["12,5 ming so'm", 12500, 12500],
            'for a kilo' => ['190 000/kg', 190000, 190000],
            'for a kilo, with the currency' => ["190 000 so'm / 1 кг", 190000, 190000],
            'an equals sign' => ['25000=', 25000, 25000],
            'a slash and a dash' => ['25 000/-', 25000, 25000],
            'a range' => ['25 000 - 30 000', null, null],
            'a short range' => ['25-30', null, null],
            'from, in Russian' => ['от 25 000', null, null],
            'from, in Uzbek' => ['25 000 dan', null, null],
            'from, with the currency' => ["25 000 so'mdan", null, null],
            'thousands of thousands' => ['25 000 т.с.', null, null],
            'for a hundred grams' => ['15 000/100 gr', null, null],
            'a second price cut off' => ['24 000 /', null, null],
            'nothing' => ['', null, null],
            'zero' => ['0', null, null],
            'two prices' => ['24 000 / 38 000', null, null],
            'a word alone' => ['kelishiladi', null, null],
            'digits missing' => ['2? 000', null, null],
            'a phone number' => ['+998 90 123 45 67', null, null],
            'above any price' => ['900 000 000', null, null],
        ];
    }

    #[DataProvider('prices')]
    public function test_a_printed_price(string $text, ?int $som, ?int $inThousands): void
    {
        $price = PrintedPrice::read($text);
        $this->assertSame([$som, $inThousands], [$price?->som(false), $price?->som(true)]);
    }

    /** A bare 2024 is more often a year than a price; with a gap or the currency it is a price like any other. */
    public function test_a_year_is_a_doubt(): void
    {
        $first = fn (string $printed, string ...$others) => array_slice(((array) $this->dishes([$this->dish('Osh', $printed), ...array_map(fn (string $other) => $this->dish('Manti', $other), $others)]))[0]['variants'][0], 2);
        foreach (['1998', '2000', '2024', '2024.'] as $year) {
            $this->assertSame(['price' => null, 'reason' => 'unreadable', 'options' => [(int) $year]], $first($year, '25 000'), $year);
        }
        foreach (['2 000' => 2000, "2000 so'm" => 2000, '1800' => 1800, '2100' => 2100, '20000' => 20000] as $printed => $price) {
            $this->assertSame(['price' => $price, 'reason' => null, 'options' => []], $first((string) $printed), (string) $printed);
        }
        $this->assertSame(['price' => 25000, 'reason' => null, 'options' => []], $first('25', '2024'), 'a year does not say that the menu writes its thousands');
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function names(): array
    {
        return [
            'letter case' => ['LAG\'MON', "Lag'mon", true],
            'spaces' => ["Qo'y  go'shti ", "Qo'ygo'shti", true],
            'kinds of apostrophe' => ["Sho‘rva", "Shoʻrva", true],
            'an accent and a backtick' => ["Lag`mon", "Lag’mon", true],
            'Cyrillic letters' => ['Лағмон', "Lag'mon", true],
            'Cyrillic o and g' => ['Қўй гўшти', "Qo'y go'shti", true],
            'Cyrillic sh and ch' => ['Шашлик, чучвара', 'Shashlik chuchvara', true],
            'Cyrillic ye' => ['Ели', 'yeli', true],
            'Cyrillic e inside' => ['Перашки', 'Perashki', true],
            'brackets' => ['Manti (5 dona)', 'Manti, 5 dona', true],
            'another count' => ['Manti (5 dona)', 'Manti (3 dona)', false],
            'a litre and a half' => ['Cola 1,5 l', 'Cola 1.5L', true],
            'not fifteen' => ['Cola 1.5 l', 'Cola 15 l', false],
            'half a portion' => ['Osh 1/2', 'Osh 12', false],
            'one for free' => ['Somsa 1+1', 'Somsa 11', false],
            'half and one and two' => ['Osh 1/2', 'Osh 1-2', false],
            'spaces round the stroke' => ['Osh 1 / 2', 'Osh 1/2', true],
            'two numbers' => ['Set 1 5', 'Set 15', false],
            'a dash of another length' => ['Set 1–5', 'Set 1-5', true],
            'another dish' => ["Ko'k choy", 'Qora choy', false],
            'a longer name' => ['Osh', "To'y oshi", false],
        ];
    }

    #[DataProvider('names')]
    public function test_one_dish_in_two_spellings(string $one, string $other, bool $same): void
    {
        $this->assertSame($same, NameKey::of($one) === NameKey::of($other), NameKey::of($one) . ' / ' . NameKey::of($other));
    }

    /** The partner panel has a copy of NameKey (nameKey.ts): both run the table in tests/Fixtures/name_key_cases.json. */
    public function test_the_shared_table_of_names(): void
    {
        $table = json_decode((string) file_get_contents(__DIR__ . '/../../Fixtures/name_key_cases.json'), true, flags: JSON_THROW_ON_ERROR);

        $this->assertNotEmpty($table['cases']);
        $this->assertSame($table['cases'], array_map(fn (array $case) => [$case[0], NameKey::of($case[0])], $table['cases']));
    }

    public function test_a_zero_too_many_or_too_few(): void
    {
        $tea = [5000, 50000, 5000, 12000, 15000, 14000];
        $this->assertSame(5000, PriceZeros::likely($tea, 1));
        foreach ([0, 2, 3, 4, 5] as $right) {
            $this->assertNull(PriceZeros::likely($tea, $right), "{$tea[$right]} is right");
        }
        $this->assertNull(PriceZeros::likely([28000, 35000, 40000, 62000, 190000], 4), 'a dear dish: 19 000 is not among the others');
        $this->assertSame(30000, PriceZeros::likely([28000, 3000, 35000, 40000], 1), 'a zero too few');
        $this->assertNull(PriceZeros::likely([28000, 1000, 35000, 40000], 1), 'bread: 10 000 is not among the others');
        $this->assertNull(PriceZeros::likely([5000, 50000, 5000], 1), 'two others say too little');
        $this->assertNull(PriceZeros::likely([20000, 50000, 20000, 20000], 1), 'exactly 2.5 times is not far');
    }

    /**
     * @param  list<array<string, mixed>>  $dishes
     * @return list<array<string, mixed>>|null
     */
    private function dishes(array $dishes, bool $readable = true): ?array
    {
        return DishList::of(new PictureAnswer(['readable' => $readable, 'dishes' => $dishes], 1000, 2000), [5 => 'Kaboblar']);
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function dish(string $name, string $printed, array $more = [], array $price = []): array
    {
        return $more + ['name' => $name, 'heading' => '', 'category_id' => 0, 'box' => ['left' => 0, 'top' => 0, 'right' => 0, 'bottom' => 0],
            'prices' => [$price + ['name' => '', 'unit' => 'piece', 'state' => 'clear', 'printed' => $printed, 'seen' => []]]];
    }

    public function test_an_answer_becomes_dishes(): void
    {
        $dishes = $this->dishes([
            $this->dish("Qo'y go'shti", '', ['heading' => 'KABOBLAR, 1 SIX', 'category_id' => 5, 'box' => ['left' => 100, 'top' => 500, 'right' => 900, 'bottom' => 600]],
                ['name' => '1 six', 'state' => 'corrected', 'seen' => ['28 000', '25 000']]),
            $this->dish("To'y oshi", '', ['prices' => [
                ['name' => 'yarim', 'unit' => 'piece', 'state' => 'clear', 'printed' => '24 000', 'seen' => []],
                ['name' => "to'liq", 'unit' => 'piece', 'state' => 'clear', 'printed' => '38 000', 'seen' => []],
            ]]),
            $this->dish('Qozon kabob', '190 000', [], ['name' => '1 kg', 'unit' => 'kg']),
            $this->dish('Mastava', '', [], ['state' => 'unreadable']),
        ]);

        $this->assertSame([
            ['name' => "Qo'y go'shti", 'heading' => 'KABOBLAR, 1 SIX', 'category_id' => 5, 'box' => ['x' => 0.1, 'y' => 0.25, 'w' => 0.8, 'h' => 0.05],
                'variants' => [['name' => '1 six', 'unit' => 'piece', 'price' => null, 'reason' => 'corrected', 'options' => [28000, 25000]]]],
            ['name' => "To'y oshi", 'heading' => '', 'category_id' => null, 'box' => null, 'variants' => [
                ['name' => 'yarim', 'unit' => 'piece', 'price' => 24000, 'reason' => null, 'options' => []],
                ['name' => "to'liq", 'unit' => 'piece', 'price' => 38000, 'reason' => null, 'options' => []],
            ]],
            ['name' => 'Qozon kabob', 'heading' => '', 'category_id' => null, 'box' => null, 'variants' => [['name' => null, 'unit' => 'kg', 'price' => 190000, 'reason' => null, 'options' => []]]],
            ['name' => 'Mastava', 'heading' => '', 'category_id' => null, 'box' => null, 'variants' => [['name' => null, 'unit' => 'piece', 'price' => null, 'reason' => 'unreadable', 'options' => []]]],
        ], $dishes);
    }

    /** 25 is 25 000 only where every price is written so. */
    public function test_a_menu_without_thousands(): void
    {
        $price = fn (array $dishes) => array_map(fn (array $dish) => $dish['variants'][0]['price'], (array) $this->dishes($dishes));

        $this->assertSame([25000, 32500, 40000], $price([$this->dish('Osh', '25'), $this->dish('Manti', '32.5'), $this->dish('Norin', '40 ming')]));
        $corrected = $this->dishes([$this->dish('Osh', '25'), $this->dish('Manti', '', [], ['state' => 'corrected', 'seen' => ['30', '28']])]);
        $this->assertSame([30000, 28000], $corrected[1]['variants'][0]['options'] ?? null);
    }

    /** One sheep for 2 500 000 among prices in thousands: 25 is hardly 25 so'm, and not surely 25 000. A person says it. */
    public function test_short_prices_beside_full_ones_are_left_to_a_person(): void
    {
        $first = fn (array $dishes) => array_map(fn (array $dish) => array_slice($dish['variants'][0], 2), (array) $this->dishes($dishes));
        $doubt = fn (int ...$options) => ['price' => null, 'reason' => 'zeros', 'options' => $options];
        $right = fn (int $price) => ['price' => $price, 'reason' => null, 'options' => []];

        $this->assertSame([$doubt(25000, 25), $doubt(32500), $right(40000), $right(2500000)],
            $first([$this->dish('Osh', '25'), $this->dish('Manti', '32.5'), $this->dish('Norin', '40 ming'), $this->dish("Butun qo'y", '2 500 000')]));
        $this->assertSame([$doubt(25000, 25), $right(12500)], $first([$this->dish('Osh', '25'), $this->dish('Manti', '12.500')]));
        // What stands beside a corrected price is read as the thousands it must be
        $this->assertSame([['price' => null, 'reason' => 'corrected', 'options' => [30000, 28000]], $right(12500)],
            $first([$this->dish('Osh', '', [], ['state' => 'corrected', 'seen' => ['30', '28 000']]), $this->dish('Manti', '12.500')]));
    }

    /** 800 beside 25 000 may well be bread for 800: what is printed stands first. */
    public function test_a_price_of_three_digits_beside_full_ones(): void
    {
        $first = fn (array $price) => array_slice(((array) $this->dishes([$this->dish('Non', '', [], $price), $this->dish('Osh', '25 000')]))[0]['variants'][0], 2);
        $this->assertSame(['price' => null, 'reason' => 'zeros', 'options' => [800, 800000]], $first(['printed' => '800']));
        $this->assertSame(['price' => null, 'reason' => 'zeros', 'options' => [300, 300000]], $first(['printed' => '300']));
        $this->assertSame(['price' => null, 'reason' => 'corrected', 'options' => [800, 500, 800000, 500000]], $first(['state' => 'corrected', 'seen' => ['800', '500']]));
        $this->assertSame(['price' => null, 'reason' => 'corrected', 'options' => [12000, 900, 900000]], $first(['state' => 'corrected', 'seen' => ['12 000', '900']]));

        $short = $this->dishes([$this->dish('Barra', '', [], ['state' => 'corrected', 'seen' => ['800', '500']]), $this->dish('Osh', '25')]);
        $this->assertSame([800000, 500000], $short[0]['variants'][0]['options'] ?? null, 'where all prices leave their thousands out there is one reading');
    }

    public function test_no_price_under_five_hundred_passes_unmarked(): void
    {
        $first = fn (string $printed) => array_slice(((array) $this->dishes([$this->dish('Osh', $printed)]))[0]['variants'][0], 2);
        $this->assertSame(['price' => null, 'reason' => 'zeros', 'options' => [300, 300000]], $first('0,3 ming'));
        $this->assertSame(['price' => null, 'reason' => 'zeros', 'options' => [499, 499000]], $first('0.499'));
        $this->assertSame(['price' => 500, 'reason' => null, 'options' => []], $first('0,5 ming'));
    }

    /** Only a whole kilo is sold by weight; half a kilo for a price is a portion of that size. */
    public function test_a_price_by_weight(): void
    {
        $first = fn (string $name) => array_slice(((array) $this->dishes([$this->dish('Kabob', '95 000', [], ['name' => $name, 'unit' => 'kg'])]))[0]['variants'][0], 0, 2);
        foreach (['', 'kg', 'КГ', 'Kg.', '1 kg', '1kg', '1 кг', '1 кило', '1 kilo', 'kilogramm', '1,0 kg', '1.0 кг', '1000 gr', '1000 г', '1 000 g'] as $kilo) {
            $this->assertSame(['name' => null, 'unit' => 'kg'], $first($kilo), $kilo);
        }
        foreach (['0,5 kg', '100 gr', '1.5 кг', '2 kg', '11 kg', 'yarim kilo', '1,5 kg', '1 gr', '1000', '10 000 gr'] as $size) {
            $this->assertSame(['name' => $size, 'unit' => 'piece'], $first($size), $size);
        }
    }

    /** The paper says "/kg", the reader says a piece: the price is a kilo's. For a size with a name the two cannot both be right. */
    public function test_a_kilo_said_by_the_price_alone(): void
    {
        $first = fn (string $printed, string $name = '', array $price = []) => ((array) $this->dishes([$this->dish('Kabob', $printed, [], $price + ['name' => $name])]))[0]['variants'][0];
        $kilo = ['name' => null, 'unit' => 'kg', 'price' => 190000, 'reason' => null, 'options' => []];
        foreach (['190 000/kg', "190 000 so'm / 1 кг", '190 000/ 1 kilo', '190 000 / 1000 gr', '190 ming/kg.'] as $printed) {
            $this->assertSame($kilo, $first($printed), $printed);
        }
        $this->assertSame($kilo, $first('190 000/kg', '1 kg'));
        $this->assertSame(['name' => null, 'unit' => 'kg', 'price' => null, 'reason' => 'corrected', 'options' => [190000, 170000]],
            $first('', '', ['state' => 'corrected', 'seen' => ['190 000/kg', '170 000']]));
        foreach (['0,5 kg', "qo'y"] as $size) {
            $this->assertSame(['name' => $size, 'unit' => 'piece', 'price' => null, 'reason' => 'unreadable', 'options' => [190000]], $first('190 000/kg', $size), $size);
        }
        $this->assertSame(['name' => null, 'unit' => 'piece'], array_slice($first('190 000'), 0, 2));
    }

    /** Whatever the paper talked the reader into: cut, checked, never a guess. */
    public function test_nothing_in_an_answer_is_taken_on_trust(): void
    {
        $dishes = $this->dishes([
            $this->dish('   ', '10 000'),
            $this->dish(str_repeat('a', 400), '10 000', ['heading' => str_repeat('b', 400), 'category_id' => 77, 'box' => ['left' => -50, 'top' => 1900, 'right' => 5000, 'bottom' => 9000]]),
            $this->dish("Osh\u{0}\n<b>", 'bepul', ['category_id' => '5', 'box' => ['left' => 900, 'top' => 10, 'right' => 100, 'bottom' => 20]]),
            $this->dish('Norin', '', [], ['state' => 'corrected', 'seen' => ['1 000', '1 000', '2 000', '3 000', 'x', 7]]),
            $this->dish('Somsa', '', ['prices' => 'yo\'q']),
            ['name' => ['Osh']],
        ]);

        $this->assertSame([str_repeat('a', 255), 'Osh <b>', 'Norin', 'Somsa'], array_column((array) $dishes, 'name'));
        $this->assertSame([255, null], [mb_strlen($dishes[0]['heading']), $dishes[0]['category_id']]);
        $this->assertSame(['x' => 0.0, 'y' => 0.95, 'w' => 1.0, 'h' => 0.05], $dishes[0]['box']);
        $this->assertSame([null, null, 'unreadable'], [$dishes[1]['category_id'], $dishes[1]['box'], $dishes[1]['variants'][0]['reason']]);
        $this->assertSame([1000, 2000], $dishes[2]['variants'][0]['options']);
        $this->assertSame([['name' => null, 'unit' => 'piece', 'price' => null, 'reason' => 'unreadable', 'options' => []]], $dishes[3]['variants']);

        $this->assertCount(150, (array) $this->dishes(array_map(fn (int $i) => $this->dish("Taom {$i}", '10 000'), range(1, 200))));
        $this->assertNull($this->dishes([$this->dish('Osh', '10 000')], false), 'the reader says it could not read');
        $this->assertNull($this->dishes([]), 'no dish is no menu');
        $this->assertNull(DishList::of(new PictureAnswer(['osh'], 10, 10), []));
    }

    /**
     * @return array<string, mixed>
     */
    private function read(string $name, ?int $price, string $heading = '', array $variant = []): array
    {
        return ['name' => $name, 'heading' => $heading, 'category_id' => null, 'box' => null,
            'variants' => [$variant + ['name' => null, 'unit' => 'piece', 'price' => $price, 'reason' => $price === null ? 'unreadable' : null, 'options' => []]]];
    }

    public function test_the_photos_become_one_list(): void
    {
        $items = ImportItems::of([
            1 => [$this->read("Lag'mon", 35000), $this->read('Manti (5 dona)', 35000), $this->read("Lag'mon", 38000)],
            3 => [$this->read('ЛАҒМОН', 35000), $this->read('Norin', 30000)],
        ], [
            NameKey::of('Manti, 5 dona') => ['product_id' => 7, 'variants' => [['id' => 9, 'name' => 'Standart', 'unit' => 'piece', 'price' => 33000]]],
            NameKey::of('Norin') => ['product_id' => 8, 'variants' => [['id' => 10, 'name' => 'yarim', 'unit' => 'piece', 'price' => 30000], ['id' => 11, 'name' => "to'liq", 'unit' => 'piece', 'price' => 40000]]],
        ]);

        $this->assertSame(['1-1', '1-2', '1-3', '3-2'], array_column($items, 'key'), 'the twin of another photo is dropped, the one with another price stays');
        $this->assertSame([1, 1, 1, 3], array_column($items, 'photo'));
        $this->assertSame([null, ['product_id' => 7, 'variant_id' => 9, 'price' => 33000], null, ['product_id' => 8, 'variant_id' => null, 'price' => null]], array_column($items, 'existing'));
        $this->assertSame([null, null, null, null], array_map(fn (array $item) => $item['variants'][0]['reason'], $items));
    }

    /** A portion's price says nothing about a kilo's: which variant is meant is a person's to say. */
    public function test_an_existing_dish_of_another_unit(): void
    {
        $menu = ['osh' => ['product_id' => 1, 'variants' => [['id' => 2, 'name' => 'Standart', 'unit' => 'piece', 'price' => 30000]]]];
        $items = ImportItems::of([1 => [$this->read('Osh', 190000, '', ['unit' => 'kg'])]], $menu);
        $this->assertSame(['product_id' => 1, 'variant_id' => null, 'price' => null], $items[0]['existing']);
    }

    /** One size on the menu and another on the paper: no price of the one for the other. */
    public function test_an_existing_dish_in_another_size(): void
    {
        $variant = fn (?string $read, string $onMenu, ?int $price = 24000) => ImportItems::of([1 => [$this->read('Osh', $price, '', ['name' => $read])]],
            ['osh' => ['product_id' => 1, 'variants' => [['id' => 2, 'name' => $onMenu, 'unit' => 'piece', 'price' => 38000]]]])[0]['existing'];

        $this->assertSame(['product_id' => 1, 'variant_id' => null, 'price' => null], $variant('yarim', "to'liq"));
        foreach ([[null, 'Standart'], [null, "to'liq"], ['Standart', "to'liq"], ['1 SIX', '1 six'], ["To'liq", 'Тўлиқ']] as [$read, $onMenu]) {
            $this->assertSame(['product_id' => 1, 'variant_id' => 2, 'price' => 38000], $variant($read, $onMenu), "{$read} / {$onMenu}");
        }
        // A size on the paper, none on the menu: the same dish while its price is near, for half a portion it is not
        foreach ([24000 => false, 29230 => false, 29231 => true, 38000 => true, 49400 => true, 49401 => false] as $price => $near) {
            $this->assertSame($near ? 2 : null, $variant('yarim', 'Standart', $price)['variant_id'] ?? null, (string) $price);
        }
        $this->assertSame(['product_id' => 1, 'variant_id' => null, 'price' => null], $variant('yarim', 'Standart', null));
    }

    /** Names of signs alone have nothing in common but having no letters. */
    public function test_a_name_without_letters_is_like_no_other(): void
    {
        $items = ImportItems::of([1 => [$this->read('***', 5000), $this->read('???', 5000)]], ['' => ['product_id' => 1, 'variants' => []]]);
        $this->assertSame([null, null], array_column($items, 'existing'));
        $this->assertCount(2, $items);
    }

    public function test_zeros_are_looked_at_under_one_heading(): void
    {
        $drinks = array_map(fn (int $i, int $price) => $this->read("Choy {$i}", $price, 'ICHIMLIKLAR'), range(1, 6), [5000, 50000, 5000, 12000, 15000, 14000]);
        $hot = array_map(fn (int $i, int $price) => $this->read("Taom {$i}", $price, 'TAOMLAR'), range(1, 4), [28000, 40000, 62000, 190000]);
        $kilo = $this->read('Kabob', 300000, 'TAOMLAR', ['unit' => 'kg']);

        $items = ImportItems::of([1 => [...$drinks, ...$hot, $kilo]], []);
        $doubtful = array_values(array_filter($items, fn (array $item) => $item['variants'][0]['price'] === null));
        $this->assertCount(1, $doubtful);
        $this->assertSame('1-2', $doubtful[0]['key']);
        $this->assertSame(['name' => null, 'unit' => 'piece', 'price' => null, 'reason' => 'zeros', 'options' => [5000, 50000]], $doubtful[0]['variants'][0]);

        // The heading goes on with the next page's photo
        $over = ImportItems::of([1 => array_slice($drinks, 0, 2), 2 => array_slice($drinks, 2)], []);
        $this->assertSame('zeros', $over[1]['variants'][0]['reason']);
    }
}
