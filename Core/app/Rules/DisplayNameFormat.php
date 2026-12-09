<?php

namespace App\Rules;

use App\Support\DisplayName;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class DisplayNameFormat implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! DisplayName::matchesCharset($value)) {
            $fail(__('validation.display_name_charset'));
        }
    }
}
