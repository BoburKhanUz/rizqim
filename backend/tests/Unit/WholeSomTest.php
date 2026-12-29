<?php

namespace Tests\Unit;

use App\Rules\WholeSom;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Prices and cash sums in whole so'm; a value stored with tiyin before the rule may be sent back unchanged.
 */
class WholeSomTest extends TestCase
{
    /** @param  list<mixed>  $kept */
    private static function refusal(mixed $value, array $kept = []): ?string
    {
        $message = null;
        (new WholeSom(...$kept))->validate('price', $value, function (string $text) use (&$message): void {
            $message = $text;
        });

        return $message;
    }

    /** @return array<string, array{mixed, 1?: list<mixed>}> */
    public static function fine(): array
    {
        return [
            'text' => ['15000'],
            'text with zeros' => ['15000.00'],
            'int' => [15000],
            'float' => [15000.0],
            'zero' => ['0'],
            'zero with zeros' => ['0.00'],
            'the largest sum' => ['9999999999.00'],
            'not a number: another rule says so' => ['abc'],
            'nothing' => [null],
            'the stored value' => ['12000.50', ['12000.50']],
            'the stored value, written shorter' => ['12000.5', ['12000.50']],
            'the stored value as a number' => [12000.5, ['12000.50']],
            'the stored value was a number (JSON)' => ['12000.50', [12000.5]],
            'one of several stored values' => ['7.25', ['12000.50', '7.25']],
            'a whole value in place of the stored one' => ['12000', ['12000.50']],
        ];
    }

    /** @param  list<mixed>  $kept */
    #[DataProvider('fine')]
    public function test_a_whole_or_unchanged_value_passes(mixed $value, array $kept = []): void
    {
        $this->assertNull(self::refusal($value, $kept));
    }

    /** @return array<string, array{mixed, 1?: list<mixed>}> */
    public static function wrong(): array
    {
        return [
            'half a so\'m' => ['15000.50'],
            'as a number' => [15000.5],
            'one tiyin' => ['0.01'],
            'less than a tiyin' => ['15000.001'],
            'one tiyin of a big sum' => ['9999999999.01'],
            'an exponent' => ['1e3'],
            'another value with tiyin than the stored one' => ['12000.75', ['12000.50']],
            'nothing stored' => ['12000.50', [null]],
        ];
    }

    /** @param  list<mixed>  $kept */
    #[DataProvider('wrong')]
    public function test_a_new_value_with_tiyin_is_refused_in_plain_words(mixed $value, array $kept = []): void
    {
        $this->assertSame("Summani tiyinsiz, butun so'mda yozing (masalan 15000).", self::refusal($value, $kept));
    }
}
