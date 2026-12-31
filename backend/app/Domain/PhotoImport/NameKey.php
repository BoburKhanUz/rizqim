<?php

namespace App\Domain\PhotoImport;

/**
 * What two spellings of one dish or ingredient have in common: letter case, spaces, the kinds of apostrophe, brackets and
 * Uzbek written in Latin or Cyrillic letters do not make another one. "Лағмон" is "Lag'mon", "Manti (5 dona)" is "manti 5
 * dona". What stands between two digits stays: "1/2" is not "12", and "1.5" not "15". Empty for a name without letters and
 * digits: that is nobody's twin.
 */
final class NameKey
{
    private const CYRILLIC = [
        'ў' => 'o', 'ғ' => 'g', 'қ' => 'q', 'ҳ' => 'h', 'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'ё' => 'yo',
        'ж' => 'j', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p',
        'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'x', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sh',
        'ъ' => '', 'ы' => 'i', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya', 'е' => 'e',
    ];

    public static function of(string $name): string
    {
        $key = mb_strtolower($name);
        // е is "ye" at the start of a word and after a vowel
        $key = (string) preg_replace('/(?<![\p{L}])е|(?<=[аоуэиыўеёюя])е/u', 'ye', $key);
        $key = strtr($key, self::CYRILLIC);
        // One sign between two digits: 1.5 and 1,5 are one number, a dash is a dash, and "1 / 2" is "1/2"
        $key = (string) preg_replace_callback('/(?<=\d)[^\p{L}\p{N}]+(?=\d)/u', function (array $between): string {
            $sign = mb_substr(trim($between[0]), 0, 1);

            return ['' => ' ', ',' => '.', '–' => '-', '—' => '-', '−' => '-'][$sign] ?? $sign;
        }, $key);

        // Letters and digits stay; ʻ and ʼ count as letters of their own kind (Lm) in Unicode, and go
        return (string) preg_replace('/(?<!\d)[^\p{Ll}\p{Lo}\p{N}]+|[^\p{Ll}\p{Lo}\p{N}]+(?!\d)/u', '', $key);
    }
}
