<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;

class AdminTruthOrDareQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category_id' => [$this->isMethod('post') ? 'required' : 'sometimes', 'integer', 'exists:truth_or_dare_question_categories,id'],
            'content_en' => [$this->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:2000'],
            'content_fa' => [$this->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
