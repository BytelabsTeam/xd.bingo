<?php

namespace App\Http\Requests\Api\Admin;

use App\Enums\AccountDeletionQuestionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminAccountDeletionQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'prompt_fa' => [$required, 'string', 'max:500'],
            'type' => [$required, 'string', Rule::enum(AccountDeletionQuestionType::class)],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'scale_min' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:20'],
            'scale_max' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:20'],
            'options' => ['sometimes', 'array'],
            'options.*.id' => ['sometimes', 'integer'],
            'options.*.label_fa' => ['required_with:options', 'string', 'max:255'],
            'options.*.sort_order' => ['sometimes', 'integer', 'min:0'],
            'options.*.is_active' => ['sometimes', 'boolean'],
        ];
    }
}
