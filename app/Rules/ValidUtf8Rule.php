<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates that a text is valid UTF-8. Laravel's `string` and `max` rules accept any bytes, while MySQL refuses to
 * store invalid ones in a utf8mb4 column.
 */
class ValidUtf8Rule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && !mb_check_encoding($value, 'UTF-8')) {
            $fail(__('rules.valid_utf8_rule.invalid'));
        }
    }
}
