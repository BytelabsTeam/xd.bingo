<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class DeleteAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'confirmation' => ['required', 'string'],
            'answers' => ['required', 'array', 'min:1'],
            'answers.*.question_id' => ['required', 'integer'],
            'answers.*.option_ids' => ['sometimes', 'array'],
            'answers.*.option_ids.*' => ['integer'],
            'answers.*.free_text' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'answers.*.scale_value' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
