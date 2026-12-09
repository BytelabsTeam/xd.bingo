<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;

class AdminQuizBattleQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category_id' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'integer', 'exists:quiz_battle_categories,id'],
            'prompt_fa' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string'],
            'options' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'array', 'min:4', 'max:4'],
            'correct_option_key' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:8'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
