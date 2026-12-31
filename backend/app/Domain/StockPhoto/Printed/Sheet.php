<?php

namespace App\Domain\StockPhoto\Printed;

use App\Enums\MenuUnit;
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
 * @phpstan-import-type Numbers from LineNumbers
 * @phpstan-type Head array{number: string|null, date: string|null, supplier: string|null, total: string|null}
 */
final class Sheet
{
    /** @var list<array{key: string, photo: int, row: Row, ingredient: Known|null, new: string|null}> */
    private array $lines = [];

    private readonly bool $thousands;

    /**
     * @param  array<int, Page>  $pages  photo => what stands on it, in the order of the paper
     */
    public function __construct(private readonly array $pages, private readonly Goods $goods)
    {
        $rows = [];
        foreach ($pages as $n => $page) {
            foreach ($page['lines'] as $index => $row) {
                $rows[] = $row;
                $found = $goods->find($row['name'], $row['ingredient_id'], $row['new_name']);
                // Where the store or the name itself says what it is, the reader's doubt about it says nothing
                $row['sure'] = $row['sure'] || !$found['read'];
                $this->lines[] = ['key' => self::key($n, $index), 'photo' => $n, 'row' => $row, 'ingredient' => $found['ingredient'], 'new' => $found['new']];
            }
        }
        $this->thousands = Paper::inThousands($rows);
    }

    /** The line's name in the API: "1-4" is the fourth line of the first photo */
    public static function key(int $photo, int $index): string
    {
        return $photo . '-' . ($index + 1);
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
     * @return array{ingredient_id: int, unit: StockRowUnit, pack_each: string|null, piece_each: string|null}|null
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
        $totals = array_filter(array_map(fn (string $text) => PrintedMoney::read($text), array_column($this->pages, 'total')));
        $total = end($totals);

        return [
            'number' => $first('number'),
            'date' => array_values($dates)[0] ?? null,
            'supplier' => $first('supplier'),
            'total' => $total === false ? null : self::som($total->som($this->thousands)),
        ];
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
