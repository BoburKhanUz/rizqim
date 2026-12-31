<?php

namespace App\Domain\StockPhoto\Printed;

use App\Domain\PhotoImport\ImportedPhoto;
use App\Domain\PhotoImport\NameKey;
use App\Enums\MenuUnit;
use App\Enums\StockLineMark;
use App\Enums\StockRowUnit;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The one list a person looks at: the lines of all photos of a paper in its order, each with the store's ingredient (or a new
 * one) and its numbers, and the head of the paper.
 *
 * @phpstan-import-type Page from Paper
 * @phpstan-import-type Row from Paper
 * @phpstan-import-type Known from Goods
 * @phpstan-import-type Remembered from Goods
 * @phpstan-import-type Numbers from LineNumbers
 * @phpstan-type Head array{number: string|null, date: string|null, supplier: string|null, total: string|null}
 */
final class Sheet
{
    /** @var list<array{key: string, photo: int, row: Row, ingredient: Known|null, new: string|null, repeated: bool}> */
    private array $lines = [];

    private readonly bool $thousands;

    /**
     * @param  array<int, Page>  $pages  photo => what stands on it, in the order of the paper
     * @param  array<int, int>  $ids  photo => its id, for the keys (ImportedPhoto::key); without one its number
     */
    public function __construct(private readonly array $pages, private readonly Goods $goods, array $ids = [])
    {
        $rows = [];
        $before = [];
        foreach ($pages as $n => $page) {
            $repeated = self::repeated($before, $page['lines']);
            $before = $page['lines'];
            foreach ($page['lines'] as $index => $row) {
                $rows[] = $row;
                $found = $goods->find($row['name'], $row['ingredient_id'], $row['new_name']);
                // Where the store or the name itself says what it is, the reader's doubt about it says nothing
                $row['sure'] = $row['sure'] || !$found['read'];
                $this->lines[] = ['key' => ImportedPhoto::key($ids[$n] ?? $n, $index), 'photo' => $n, 'row' => $row, 'ingredient' => $found['ingredient'], 'new' => $found['new'], 'repeated' => in_array($index, $repeated, true)];
            }
        }
        $this->thousands = Paper::inThousands($rows);
    }

    /**
     * The lines at the head of a photo that stand at the foot of the one before it. A line cut off by either edge may be in
     * between.
     *
     * @param  list<Row>  $before
     * @param  list<Row>  $lines
     * @return list<int> their places
     */
    private static function repeated(array $before, array $lines): array
    {
        $read = fn (array $row) => implode('|', array_map(NameKey::of(...), [$row['name'], $row['unit'], $row['pack'], ...array_map(fn (string $field) => str_replace(' ', '', implode(' ', $row[$field]['seen'])), ['count', 'price', 'sum'])]));
        [$foot, $head] = [array_map($read, $before), array_map($read, $lines)];
        foreach ([[0, 0], [1, 0], [0, 1], [1, 1]] as [$last, $first]) {
            [$end, $start] = [array_slice($foot, 0, count($foot) - $last), array_slice($head, $first)];
            for ($same = min(count($end), count($start)); $same > 0; $same--) {
                if (array_slice($end, -$same) === array_slice($start, 0, $same)) {
                    return range($first, $first + $same - 1);
                }
            }
        }

        return [];
    }

    /** How many lines more the photos have than are taken */
    public function cut(): int
    {
        return array_sum(array_map(fn (array $page) => $page['cut'] ?? 0, $this->pages));
    }

    /**
     * Key => the name as printed, of every line.
     *
     * @return array<string, string>
     */
    public function printed(): array
    {
        return array_column(array_map(fn (array $line) => ['key' => $line['key'], 'name' => $line['row']['name']], $this->lines), 'name', 'key');
    }

    /**
     * What the store said of a line's printed name last time.
     *
     * @return Remembered|null
     */
    public function remembered(string $key): ?array
    {
        return $this->goods->remembered($this->printed()[$key] ?? '');
    }

    /** @return list<int> the store's ingredients that stand on the paper */
    public function ingredients(): array
    {
        return array_values(array_unique(array_filter(array_map(fn (array $line) => $line['ingredient']['id'] ?? null, $this->lines))));
    }

    /**
     * @param  array<int, string|null>  $known  ingredient => the last price of a base unit this person may compare with
     * @param  array<int, true>  $priced  the ingredients that have had a price
     * @return list<array{key: string, photo: int, box: array{x: float, y: float, w: float, h: float}|null, printed: string, printed_pack: string|null, ingredient: array{id: int, name: string}|null, new: array{name: string, base_unit: MenuUnit, unit: StockRowUnit}|null, ...}>
     */
    public function lines(array $known, array $priced, bool $seesMoney): array
    {
        return array_map(function (array $line) use ($known, $priced, $seesMoney): array {
            $id = $line['ingredient']['id'] ?? null;
            $numbers = LineNumbers::of(
                $line['row'],
                $line['ingredient']['base'] ?? null,
                $this->goods->remembered($line['row']['name']),
                $this->thousands,
                $id === null ? null : $known[$id] ?? null,
                $id !== null && isset($priced[$id]),
                $seesMoney,
            );
            if ($line['repeated']) {
                $numbers['marks'][] = StockLineMark::REPEATED;
            }

            return [
                'key' => $line['key'],
                'photo' => $line['photo'],
                'box' => $line['row']['box'],
                'printed' => $line['row']['name'],
                'ingredient' => $line['ingredient'] === null ? null : ['id' => $line['ingredient']['id'], 'name' => $line['ingredient']['name']],
                'new' => $line['new'] === null ? null : ['name' => $line['new'], 'base_unit' => $numbers['unit']->base(), 'unit' => $numbers['unit']],
            ] + $numbers;
        }, $this->lines);
    }

    /**
     * The head of the paper, from the first photo that has each part of it; the total stands at the end.
     *
     * @return Head
     */
    public function head(CarbonImmutable $today): array
    {
        $first = fn (string $field): ?string => array_values(array_filter(array_column($this->pages, $field), fn (string $text) => $text !== ''))[0] ?? null;
        $dates = array_filter(array_map(fn (string $text) => PaperDate::read($text, $today), array_column($this->pages, 'date')));

        return [
            'number' => $first('number'),
            'date' => array_values($dates)[0] ?? null,
            'supplier' => $first('supplier'),
            'total' => self::printedTotal($this->pages, $this->thousands),
        ];
    }

    /**
     * What the paper says at its foot.
     *
     * @param  array<int, Page>  $pages
     */
    public static function printedTotal(array $pages, ?bool $thousands = null): ?string
    {
        $totals = array_filter(array_map(fn (string $text) => PrintedMoney::read($text), array_column($pages, 'total')));
        $total = end($totals);

        return $total === false ? null : self::som($total->som($thousands ?? Paper::inThousands(array_merge(...array_column($pages, 'lines')))));
    }

    /**
     * The sum of the lines.
     *
     * @param  list<array{amount: string|null, ...}>  $lines
     */
    public static function total(array $lines): string
    {
        return self::som(array_reduce($lines, fn (BigDecimal $sum, array $line) => $sum->plus($line['amount'] ?? '0'), BigDecimal::zero()));
    }

    private static function som(BigDecimal $money): string
    {
        return (string) $money->toScale(2, RoundingMode::HalfUp);
    }
}
