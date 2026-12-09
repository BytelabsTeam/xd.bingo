<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;

class AdminQuizBattleImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.category_slug' => ['required', 'string'],
            'rows.*.prompt_fa' => ['required', 'string'],
            'rows.*.options' => ['required', 'array'],
            'rows.*.correct_option_key' => ['required', 'string'],
            'rows.*.is_active' => ['sometimes', 'boolean'],
        ];
    }
}
