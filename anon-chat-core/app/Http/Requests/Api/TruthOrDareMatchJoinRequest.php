<?php

namespace App\Http\Requests\Api;

use App\Enums\TruthOrDareMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TruthOrDareMatchJoinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::enum(TruthOrDareMode::class)],
        ];
    }
}
