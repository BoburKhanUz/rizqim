<?php

namespace App\Domain\PhotoImport;

/** Pieces of a reader's answer, checked and cut to what we store: nothing in it is taken on trust, whoever wrote on the paper. */
final class Checked
{
    public const TEXT_MAX = 255;

    /**
     * Pixels of the picture the reader saw, as parts of its width and height.
     *
     * @return array{x: float, y: float, w: float, h: float}|null
     */
    public static function box(mixed $box, int $width, int $height): ?array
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

    /** One line of text without control characters, cut to a column's length; not a text: "". */
    public static function text(mixed $value): string
    {
        $text = is_string($value) ? trim((string) preg_replace('/[\s\p{C}\x{A0}]+/u', ' ', $value)) : '';

        return trim(mb_substr($text, 0, self::TEXT_MAX));
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    public static function rows(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }
}
