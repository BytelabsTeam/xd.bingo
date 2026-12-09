<?php

namespace App\Http\Requests\Api\Admin;

use App\Enums\TagType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminOwnTagBulkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $collectable = array_map(
            static fn (TagType $type): string => $type->value,
            TagType::collectableCases(),
        );

        return [
            'rows' => ['required', 'array', 'min:1', 'max:2000'],
            'rows.*.name' => ['required', 'string', 'max:100'],
            'rows.*.category' => ['required', 'string', Rule::in($collectable)],
            'rows.*.group_slug' => ['sometimes', 'nullable', 'string', 'max:64'],
            'rows.*.is_active' => ['sometimes', 'boolean'],
            'rows.*.sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
