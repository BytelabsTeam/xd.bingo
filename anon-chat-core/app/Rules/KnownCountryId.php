<?php

namespace App\Rules;

use App\Services\Location\LocationIdRegistry;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class KnownCountryId implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! app(LocationIdRegistry::class)->countryExists((int) $value)) {
            $fail('The selected country is invalid.');
        }
    }
}
