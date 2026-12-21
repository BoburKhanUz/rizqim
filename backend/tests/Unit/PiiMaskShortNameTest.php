<?php

namespace Tests\Unit;

use App\Support\PiiMask;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * T4 (design section 2, Q3): a customer's name as a store owner's report shows it — the first word and the first
 * letter of the second; anything that could identify the person another way becomes "Mijoz". Review A S3: the words
 * are split at every blank, dot, comma, underscore, bar, dash and invisible format character, and a digit of any
 * script, any at-sign and any slash make it "Mijoz".
 */
class PiiMaskShortNameTest extends TestCase
{
    /** @return array<string, array{string|null, string}> */
    public static function names(): array
    {
        return [
            'two words' => ['Aziz Rahimov', 'Aziz R.'],
            'three words' => ['Aziz Rahimov Karimovich', 'Aziz R.'],
            'one word' => ['Aziz', 'Aziz'],
            'Cyrillic' => ['Азиз рахимов', 'Азиз Р.'],
            "o' and apostrophes" => ["O'ktam g'ulomov", "O'ktam G."],
            'extra blanks' => ["  Dilnoza \t Yusupova  ", 'Dilnoza Y.'],
            'a phone typed as the name' => ['+998 90 123 45 67', 'Mijoz'],
            'a digit anywhere' => ['Aziz 901234567', 'Mijoz'],
            'a handle' => ['@aziz_r', 'Mijoz'],
            'a handle as the second word' => ['Aziz @aziz_r', 'Mijoz'],
            'an e-mail' => ['aziz@example.com', 'Mijoz'],
            'empty' => ['', 'Mijoz'],
            'blank' => ['   ', 'Mijoz'],
            'null' => [null, 'Mijoz'],
            // Review A S3: a full name written without blanks does not get through as "one word"
            'dots' => ['Rahimov.Aziz.Karimovich', 'Rahimov A.'],
            'an underscore' => ['Aziz_Rahimov', 'Aziz R.'],
            'a comma' => ['Aziz,Rahimov', 'Aziz R.'],
            'a hyphen is a separator too' => ['Aziz-Rahimov', 'Aziz R.'],
            'a long dash' => ["Aziz\u{2014}Rahimov", 'Aziz R.'],
            'a bar' => ['Aziz|Rahimov', 'Aziz R.'],
            'a zero-width space' => ["Aziz\u{200B}Rahimov", 'Aziz R.'],
            'a zero-width joiner and a no-break space' => ["Aziz\u{200D}\u{00A0}Rahimov", 'Aziz R.'],
            'a link' => ['t.me/aziz_r', 'Mijoz'],
            'a link in capitals' => ['Aziz T.ME/aziz', 'Mijoz'],
            'any slash (a path, a date)' => ['Aziz/Rahimov', 'Mijoz'],
            'a fullwidth @' => ["aziz\u{FF20}mail.ru", 'Mijoz'],
            'a small @' => ["aziz\u{FE6B}mail.ru", 'Mijoz'],
            'the initial is the first LETTER of the second word' => ['Aziz (Rahimov)', 'Aziz R.'],
            'quotes around the second word' => ['Aziz «рахимов»', 'Aziz Р.'],
            'a second word without a letter gives no initial' => ['Aziz 🔥', 'Aziz'],
            'an emoji between the words' => ['Aziz 🔥 Rahimov', 'Aziz R.'],
            'no letter at all' => ['🔥🔥', 'Mijoz'],
            'only punctuation' => ['...', 'Mijoz'],
            'circled digits are digits' => ['Aziz ①②③', 'Mijoz'],
            'fullwidth digits' => ["Aziz \u{FF19}\u{FF10}", 'Mijoz'],
            'Arabic-Indic digits' => ["Aziz \u{0669}\u{0660}", 'Mijoz'],
            'a very long first word is cut' => [str_repeat('a', 50) . ' B', str_repeat('a', 30) . ' B.'],
        ];
    }

    #[DataProvider('names')]
    public function test_short_name(?string $name, string $expected): void
    {
        $this->assertSame($expected, PiiMask::shortName($name));
    }
}
