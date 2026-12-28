<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A price or a sum in whole so'm: 15000, '15000' and '15000.00' pass, '15000.50' does not. The till and the couriers handle
 * whole so'm only, so a price with tiyin ends in an order total or a courier's balance that nobody can pay to the end.
 *
 * $kept: what the record holds now. A value stored with tiyin before this rule, sent back unchanged with the rest of the
 * form, is not refused (and not rounded): only a new one with tiyin is. Beside `numeric`, which refuses what is no number.
 */
class WholeSom implements ValidationRule
{
    public const MESSAGE = "Summani tiyinsiz, butun so'mda yozing (masalan 15000).";

    /** @var array<int|string, mixed> */
    private readonly array $kept;

    public function __construct(mixed ...$kept)
    {
        $this->kept = $kept;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_numeric($value)) {
            return;
        }
        $plain = self::plain($value);
        if ($plain !== null && (!str_contains($plain, '.') || in_array($plain, array_map(self::plain(...), $this->kept), true))) {
            return;
        }
        $fail(self::MESSAGE);
    }

    /**
     * The number as digits without needless zeros ('015000.50' is '15000.5'); null: not written that way (1e3). As text: a
     * float would lose a tiyin of a big sum, and an exponent could name a number of a billion digits.
     */
    private static function plain(mixed $value): ?string
    {
        if (!is_scalar($value) || preg_match('/^\s*([+-]?)0*(\d*)(?:\.(\d*?)0*)?\s*$/', (string) $value, $parts) !== 1) {
            return null;
        }
        $whole = $parts[2] === '' ? '0' : $parts[2];

        return ($parts[1] === '-' ? '-' : '') . $whole . (($parts[3] ?? '') === '' ? '' : ".{$parts[3]}");
    }
}
