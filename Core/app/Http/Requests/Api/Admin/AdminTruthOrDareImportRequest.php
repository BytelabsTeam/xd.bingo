<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;

class AdminTruthOrDareImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'min:1', 'max:500'],
            'rows.*.category_code' => ['required', 'string', 'max:32'],
            'rows.*.content_en' => ['required', 'string', 'max:2000'],
            'rows.*.content_fa' => ['required', 'string', 'max:2000'],
        ];
    }
}
