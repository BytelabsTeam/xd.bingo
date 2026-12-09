<?php

namespace App\Http\Requests\Api\MiniApp\IdentityVerification;

use Illuminate\Foundation\Http\FormRequest;

class KycVerifyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'national_code' => ['required', 'string'],
            'birth_year' => ['required', 'integer'],
            'birth_month' => ['required', 'integer'],
            'birth_day' => ['required', 'integer'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->only(['national_code', 'birth_year', 'birth_month', 'birth_day']);
    }
}
