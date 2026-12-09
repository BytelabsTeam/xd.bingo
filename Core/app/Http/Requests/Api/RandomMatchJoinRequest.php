<?php

namespace App\Http\Requests\Api;

use App\Enums\MatchPreference;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RandomMatchJoinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'match_preference' => ['nullable', Rule::enum(MatchPreference::class)],
            'age_min' => ['nullable', 'integer', 'min:18', 'max:100'],
            'age_max' => ['nullable', 'integer', 'min:18', 'max:100', 'gte:age_min'],
            'filter_province_id' => ['nullable', 'integer', 'exists:provinces,id'],
            'filter_city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'desired_tag_ids' => ['nullable', 'array', 'min:1'],
            'desired_tag_ids.*' => ['integer', 'exists:tags,id'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->filled('filter_city_id') && ! $this->filled('filter_province_id')) {
                $validator->errors()->add('filter_city_id', 'Province is required when filtering by city.');
            }

            if ($this->filled('filter_city_id') && $this->filled('filter_province_id')) {
                $valid = \App\Models\City::query()
                    ->where('id', $this->integer('filter_city_id'))
                    ->where('province_id', $this->integer('filter_province_id'))
                    ->exists();

                if (! $valid) {
                    $validator->errors()->add('filter_city_id', 'City must belong to the selected province.');
                }
            }

            if ($this->filled('age_min') || $this->filled('age_max')) {
                $user = $this->user();
                if (! $user?->birth_date) {
                    $validator->errors()->add('age_min', 'Profile birth_date is required to use age filters.');
                }
            }
        });
    }
}
