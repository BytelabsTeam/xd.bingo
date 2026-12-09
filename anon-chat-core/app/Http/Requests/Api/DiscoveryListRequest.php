<?php

namespace App\Http\Requests\Api;

use App\DTO\Discovery\DiscoveryFiltersData;
use App\Models\City;
use App\Rules\KnownCityId;
use App\Rules\KnownProvinceId;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DiscoveryListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'age_min' => ['nullable', 'integer', 'min:16', 'max:80'],
            'age_max' => ['nullable', 'integer', 'min:16', 'max:80'],
            'province_id' => ['nullable', 'integer', new KnownProvinceId],
            'city_id' => ['nullable', 'integer', new KnownCityId],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->hasFilterOverride()) {
                return;
            }

            $hasAgeMin = $this->filled('age_min');
            $hasAgeMax = $this->filled('age_max');

            if ($hasAgeMin xor $hasAgeMax) {
                $validator->errors()->add(
                    $hasAgeMin ? 'age_max' : 'age_min',
                    'Both age_min and age_max are required when filtering by age.',
                );
            }

            if ($hasAgeMin && $hasAgeMax
                && (int) $this->input('age_min') > (int) $this->input('age_max')) {
                $validator->errors()->add('age_min', 'age_min must be less than or equal to age_max.');
            }

            if ($this->filled('city_id') && ! $this->filled('province_id')) {
                $validator->errors()->add('city_id', 'Province is required when filtering by city.');
            }

            if ($this->filled('city_id') && $this->filled('province_id')) {
                $valid = City::query()
                    ->where('id', $this->integer('city_id'))
                    ->where('province_id', $this->integer('province_id'))
                    ->exists();

                if (! $valid) {
                    $validator->errors()->add('city_id', 'City must belong to the selected province.');
                }
            }
        });
    }

    public function page(): int
    {
        return (int) $this->validated('page', 1);
    }

    public function hasFilterOverride(): bool
    {
        return $this->exists('age_min')
            || $this->exists('age_max')
            || $this->exists('province_id')
            || $this->exists('city_id');
    }

    public function filtersOverride(): ?DiscoveryFiltersData
    {
        if (! $this->hasFilterOverride()) {
            return null;
        }

        $validated = $this->validated();

        return DiscoveryFiltersData::fromArray([
            'age_min' => $validated['age_min'] ?? null,
            'age_max' => $validated['age_max'] ?? null,
            'province_id' => $validated['province_id'] ?? null,
            'city_id' => $validated['city_id'] ?? null,
        ]);
    }
}
