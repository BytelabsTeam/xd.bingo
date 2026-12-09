<?php

namespace App\Http\Requests\Api\Admin;

use App\Enums\ProductFeature;
use Illuminate\Foundation\Http\FormRequest;

class AdminUpdateFeaturesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'features' => ['required', 'array'],
        ];

        foreach (ProductFeature::all() as $feature) {
            $rules["features.{$feature->value}"] = ['required', 'boolean'];
        }

        return $rules;
    }
}
