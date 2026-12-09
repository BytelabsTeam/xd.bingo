<?php

namespace App\Http\Requests\Api;

use App\Enums\Gender;
use App\Rules\DisplayNameFormat;
use App\Support\DisplayName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PhoneRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('display_name') && is_string($this->input('display_name'))) {
            $this->merge(['display_name' => trim($this->input('display_name'))]);
        }
    }

    public function rules(): array
    {
        return [
            'registration_token' => ['required', 'string', 'size:64'],
            'display_name' => [
                'required',
                'string',
                'min:'.DisplayName::MIN_LENGTH,
                'max:'.DisplayName::MAX_LENGTH,
                new DisplayNameFormat,
            ],
            'gender' => ['required', Rule::enum(Gender::class)],
            'birth_date' => [
                'required',
                'date_format:Y-m-d',
                'before:today',
                'before_or_equal:'.now()->subYears(16)->format('Y-m-d'),
                'after:1925-01-01',
            ],
            'referral_code' => ['nullable', 'string', 'max:16'],
        ];
    }
}
