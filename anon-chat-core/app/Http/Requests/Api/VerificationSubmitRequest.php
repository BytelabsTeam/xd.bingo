<?php

namespace App\Http\Requests\Api;

use App\DTO\Verification\VerificationSubmitData;
use Illuminate\Foundation\Http\FormRequest;

class VerificationSubmitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'national_id' => ['required', 'string', 'size:10'],
            'birth_date' => ['required', 'date', 'before:today'],
        ];
    }

    public function toDto(): VerificationSubmitData
    {
        return new VerificationSubmitData(
            nationalId: $this->validated('national_id'),
            birthDate: $this->validated('birth_date'),
        );
    }
}
