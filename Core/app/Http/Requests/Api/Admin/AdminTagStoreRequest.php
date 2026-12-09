<?php

namespace App\Http\Requests\Api\Admin;

use App\Enums\TagType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminTagStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $types = array_map(
            static fn (TagType $type): string => $type->value,
            TagType::cases(),
        );

        return [
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', Rule::in($types)],
        ];
    }
}
