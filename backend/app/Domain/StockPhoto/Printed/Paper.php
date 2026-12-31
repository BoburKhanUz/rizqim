<?php

namespace App\Domain\StockPhoto\Printed;

use App\Domain\Ai\PictureAnswer;
use App\Domain\PhotoImport\Checked;
use App\Enums\StockRowUnit;

/**
 * What a reader answered about one photo of a paper, checked and cut to what we store: texts as they are printed, never a
 * number made of them. A line without a name is left out. The numbers are made when the import is shown (Sheet). `cut`: how
 * many lines more the photo has than we take.
 *
 * @phpstan-type Box array{x: float, y: float, w: float, h: float}
 * @phpstan-type Field array{state: string, seen: list<string>}
 * @phpstan-type Row array{name: string, box: Box|null, count: Field, unit: string, pack: string, price: Field, sum: Field, ingredient_id: int|null, new_name: string, kept: string, sure: bool}
 * @phpstan-type Page array{number: string, date: string, supplier: string, total: string, lines: list<Row>, cut?: int}
 */
final class Paper
{
    public const LINES_MAX = 100;

    /** The numbers as they stand, the newest first when one was changed by hand; none: nobody can read it */
    public const CLEAR = 'clear';

    public const CORRECTED = 'corrected';

    public const UNREADABLE = 'unreadable';

    /** Its NameKey, up to twice as long in Latin letters, still fits into its column */
    private const NAME_MAX = 120;

    private const NUMBER_MAX = 40;

    /**
     * @param  array<int, string>  $offered  the ingredients the reader was given, id => name
     * @return Page|null  null: the reader says that no paper can be read on the photo
     */
    public static function of(PictureAnswer $answer, array $offered): ?array
    {
        if (($answer->answer['readable'] ?? false) !== true) {
            return null;
        }
        $rows = array_filter(Checked::rows($answer->answer['lines'] ?? null), fn (array $row) => Checked::text($row['name'] ?? null) !== '');
        $lines = array_map(fn (array $row) => [
            'name' => trim(mb_substr(Checked::text($row['name'] ?? null), 0, self::NAME_MAX)),
            'box' => Checked::box($row['box'] ?? null, $answer->width, $answer->height),
            'count' => self::field($row['count'] ?? null),
            'unit' => self::short($row['unit'] ?? null),
            'pack' => self::short($row['pack'] ?? null),
            'price' => self::field($row['price'] ?? null),
            'sum' => self::field($row['sum'] ?? null),
            'ingredient_id' => is_int($row['ingredient_id'] ?? null) && isset($offered[$row['ingredient_id']]) ? $row['ingredient_id'] : null,
            'new_name' => Checked::text($row['new_name'] ?? null),
            'kept' => (StockRowUnit::tryFrom(is_string($row['kept'] ?? null) ? $row['kept'] : '') ?? StockRowUnit::KG)->value,
            'sure' => ($row['sure'] ?? null) === true,
        ], array_slice(array_values($rows), 0, self::LINES_MAX));
        $cut = count($rows) - count($lines);

        return $lines === [] ? null : [
            'number' => mb_substr((string) preg_replace('/^[\s№#:]+(?=\S)/u', '', Checked::text($answer->answer['number'] ?? null)), 0, 64),
            'date' => self::short($answer->answer['date'] ?? null),
            'supplier' => Checked::text($answer->answer['supplier'] ?? null),
            'total' => self::short($answer->answer['total'] ?? null),
            'lines' => $lines,
        ] + ($cut > 0 ? ['cut' => $cut] : []);
    }

    /**
     * Whether a paper writes 760 for 760 000: some of its sums are that short, and none stands in full ("85,00" on its own
     * proves neither). "1 200" beside them is
     * then 1 200 000; "5 000" is a number written in full, and leaves a short one to a person.
     *
     * @param  list<Row>  $rows  of all its photos
     */
    public static function inThousands(array $rows): bool
    {
        $short = false;
        foreach ($rows as $row) {
            foreach (['price', 'sum'] as $name) {
                foreach ($row[$name]['seen'] as $text) {
                    $money = PrintedMoney::read($text);
                    if ($money?->full === true) {
                        return false;
                    }
                    if ($money === null || !$money->bare) {
                        continue;
                    }
                    if ($money->number->isGreaterThanOrEqualTo(10_000) || (!$money->short && $money->number->remainder(1000)->isZero())) {
                        return false;
                    }
                    $short = $short || ($money->short && !$money->round && $name === 'sum');
                }
            }
        }

        return $short;
    }

    /**
     * @return Field
     */
    private static function field(mixed $field): array
    {
        $field = is_array($field) ? $field : [];
        $state = $field['state'] ?? null;
        $seen = match ($state) {
            self::CLEAR => [$field['printed'] ?? null],
            self::CORRECTED => is_array($field['seen'] ?? null) ? array_slice(array_values($field['seen']), 0, 2) : [],
            default => [],
        };

        return [
            'state' => in_array($state, [self::CLEAR, self::CORRECTED], true) ? $state : self::UNREADABLE,
            'seen' => array_values(array_filter(array_map(self::short(...), $seen), fn (string $text) => $text !== '')),
        ];
    }

    private static function short(mixed $text): string
    {
        return trim(mb_substr(Checked::text($text), 0, self::NUMBER_MAX));
    }
}
