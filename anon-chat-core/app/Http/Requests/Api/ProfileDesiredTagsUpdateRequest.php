<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ProfileDesiredTagsUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'desired_own_tag_ids' => ['present', 'array'],
            'desired_own_tag_ids.*' => ['integer', 'distinct', 'exists:tags,id'],
        ];
    }

    /** @return list<int> */
    public function desiredOwnTagIds(): array
    {
        return array_values(array_map('intval', $this->validated('desired_own_tag_ids') ?? []));
    }
}
