<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Not a number too big for a float: `1e999` in a JSON body is INF, which `numeric` lets through and `between` fails on
 * with an error of its own (a 500). After `bail` and `numeric`, before `between`.
 */
class FiniteNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_numeric($value) && !is_finite((float) $value)) {
            $fail('validation.numeric')->translate();
        }
    }
}
