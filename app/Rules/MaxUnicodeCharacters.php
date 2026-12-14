<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final readonly class MaxUnicodeCharacters implements ValidationRule
{
    public function __construct(
        private int $max,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail("The {$attribute} must be a string.");

            return;
        }

        if (mb_strlen($value, 'UTF-8') > $this->max) {
            $fail("The {$attribute} must not exceed {$this->max} Unicode characters.");
        }
    }
}
