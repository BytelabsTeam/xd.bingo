<?php

namespace App\Rules;

use App\Services\Location\LocationIdRegistry;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class KnownProvinceId implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! app(LocationIdRegistry::class)->provinceExists((int) $value)) {
            $fail('The selected province is invalid.');
        }
    }
}
