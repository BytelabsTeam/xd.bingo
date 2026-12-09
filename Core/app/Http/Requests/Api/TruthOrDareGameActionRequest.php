<?php

namespace App\Http\Requests\Api;

use App\Enums\TruthOrDareCategoryCode;
use App\Enums\TruthOrDareGameAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TruthOrDareGameActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::enum(TruthOrDareGameAction::class)],
            'category_code' => [
                'nullable',
                Rule::enum(TruthOrDareCategoryCode::class),
                Rule::requiredIf(fn () => $this->input('action') === TruthOrDareGameAction::ChooseCategory->value),
            ],
        ];
    }
}
