<?php

namespace App\Http\Requests\Api\Admin;

use App\Rules\DisplayNameFormat;
use App\Support\DisplayName;
use Illuminate\Foundation\Http\FormRequest;

class AdminUpdateMemberDisplayNameRequest extends FormRequest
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

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'display_name' => [
                'required',
                'string',
                'min:'.DisplayName::MIN_LENGTH,
                'max:'.DisplayName::MAX_LENGTH,
                new DisplayNameFormat,
            ],
        ];
    }
}
