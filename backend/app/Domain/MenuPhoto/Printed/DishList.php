<?php

namespace App\Domain\MenuPhoto\Printed;

use App\Domain\Ai\PictureAnswer;
use App\Enums\MenuImportUnit;
use App\Enums\MenuPriceDoubt;

/**
 * What a reader answered, checked and cut to what we store: nothing in it is taken on trust, whoever wrote on the paper.
 * A dish without a name is left out; a price that is not a price is left empty for a person, never repaired.
 *
 * @phpstan-type Box array{x: float, y: float, w: float, h: float}
 * @phpstan-type Variant array{name: string|null, unit: string, price: int|null, reason: string|null, options: list<int>}
 * @phpstan-type Dish array{name: string, heading: string, category_id: int|null, box: Box|null, variants: list<Variant>}
 */
final class DishList
{
    public const DISHES_MAX = 150;

    public const TEXT_MAX = 255;

    /** Prices side by side that are taken from a corrected one */
    private const SEEN_MAX = 3;

    private const VARIANTS_MAX = 10;

    /**
     * @param  array<int, string>  $categories  the ones the reader was given
     * @return list<Dish>|null  null: the reader says that no menu can be read on the photo
     */
    public static function of(PictureAnswer $reading, array $categories): ?array
    {
        if (($reading->answer['readable'] ?? false) !== true) {
            return null;
        }
        $rows = array_filter(self::rows($reading->answer['dishes'] ?? null), fn (array $row) => self::text($row['name'] ?? null) !== '');
        $rows = array_slice(array_values($rows), 0, self::DISHES_MAX);
        $thousands = self::leavesThousandsOut($rows);

        $dishes = array_map(fn (array $row) => [
            'name' => self::text($row['name'] ?? null),
            'heading' => self::text($row['heading'] ?? null),
            'category_id' => is_int($row['category_id'] ?? null) && isset($categories[$row['category_id']]) ? $row['category_id'] : null,
            'box' => self::box($row['box'] ?? null, $reading->width, $reading->height),
            'variants' => self::variants($row['prices'] ?? null, $thousands),
        ], $rows);

        return $dishes === [] ? null : $dishes;
    }

    /**
     * @return list<Variant>
     */
    private static function variants(mixed $prices, bool $thousands): array
    {
        $variants = array_map(function (array $row) use ($thousands): array {
            $name = self::text($row['name'] ?? null);
            $state = $row['state'] ?? null;
            $printed = $state === 'clear' ? self::price($row['printed'] ?? null) : null;
            $seen = $state === MenuPriceDoubt::CORRECTED->value && is_array($row['seen'] ?? null)
                ? array_values(array_filter(array_map(self::price(...), array_slice(array_values($row['seen']), 0, self::SEEN_MAX)))) : [];

            // Only a whole kilo is sold by weight: "0,5 kg" or "100 gr" is a portion of that size, and its price is not a kilo's.
            // Where the price itself says "/kg", a size with another name cannot be priced by it
            $perKilo = array_filter([$printed, ...$seen], fn (?PrintedPrice $price) => $price?->perKilo === true) !== [];
            $kilo = ($perKilo || ($row['unit'] ?? null) === MenuImportUnit::KG->value) && PrintedPrice::isKilo($name);

            $readings = $printed?->readings($thousands) ?? [];
            $reason = match (true) {
                $state === MenuPriceDoubt::CORRECTED->value => MenuPriceDoubt::CORRECTED,
                $printed === null || $readings === [] || $printed->year || ($perKilo && !$kilo) => MenuPriceDoubt::UNREADABLE,
                $printed->isDoubtful($thousands) => MenuPriceDoubt::ZEROS,
                default => null,
            };

            return [
                'name' => $kilo || $name === '' ? null : $name,
                'unit' => $kilo ? MenuImportUnit::KG->value : MenuImportUnit::PIECE->value,
                'price' => $reason === null ? $readings[0] : null,
                'reason' => $reason?->value,
                'options' => $reason === null ? [] : array_values(array_unique([...$readings, ...self::seen($seen, $thousands)])),
            ];
        }, array_slice(self::rows($prices), 0, self::VARIANTS_MAX));

        return $variants !== [] ? $variants
            : [['name' => null, 'unit' => MenuImportUnit::PIECE->value, 'price' => null, 'reason' => MenuPriceDoubt::UNREADABLE->value, 'options' => []]];
    }

    /**
     * The prices that stand side by side, in their order: first as each is most likely meant, then the other readings of those
     * with three digits. What is still shorter can only be thousands.
     *
     * @param  list<PrintedPrice>  $seen
     * @return list<int>
     */
    private static function seen(array $seen, bool $thousands): array
    {
        $readings = array_map(fn (PrintedPrice $price) => $price->readings($thousands), $seen);
        $first = array_map(fn (array $of) => array_slice($of, 0, 1), $readings);
        $other = array_map(fn (array $of) => array_filter(array_slice($of, 1), fn (int $som) => $som > $of[0]), $readings);

        return [...array_merge(...$first), ...array_merge(...$other)];
    }

    /**
     * Whether the whole photo writes 25 for 25 000: some price is that short, and none stands in full. Where both stand, a short
     * one is left to a person.
     *
     * @param  list<array<array-key, mixed>>  $dishes
     */
    private static function leavesThousandsOut(array $dishes): bool
    {
        $short = false;
        foreach ($dishes as $dish) {
            foreach (self::rows($dish['prices'] ?? null) as $row) {
                foreach ([$row['printed'] ?? null, ...(is_array($row['seen'] ?? null) ? $row['seen'] : [])] as $text) {
                    $price = self::price($text);
                    if ($price?->full === true) {
                        return false;
                    }
                    $short = $short || $price?->short === true;
                }
            }
        }

        return $short;
    }

    private static function price(mixed $text): ?PrintedPrice
    {
        return is_string($text) ? PrintedPrice::read(mb_substr($text, 0, 40)) : null;
    }

    /**
     * Pixels of the picture the reader saw, as parts of its width and height.
     *
     * @return Box|null
     */
    private static function box(mixed $box, int $width, int $height): ?array
    {
        $sides = [];
        foreach (['left' => $width, 'top' => $height, 'right' => $width, 'bottom' => $height] as $side => $most) {
            $value = is_array($box) ? ($box[$side] ?? null) : null;
            if (!is_int($value)) {
                return null;
            }
            $sides[$side] = max(0, min($most, $value)) / max(1, $most);
        }
        if ($sides['right'] <= $sides['left'] || $sides['bottom'] <= $sides['top']) {
            return null;
        }

        return [
            'x' => round($sides['left'], 4),
            'y' => round($sides['top'], 4),
            'w' => round($sides['right'] - $sides['left'], 4),
            'h' => round($sides['bottom'] - $sides['top'], 4),
        ];
    }

    /** One line of text without control characters, cut to a column's length. */
    private static function text(mixed $value): string
    {
        $text = is_string($value) ? trim((string) preg_replace('/[\s\p{C}\x{A0}]+/u', ' ', $value)) : '';

        return trim(mb_substr($text, 0, self::TEXT_MAX));
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private static function rows(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }
}
