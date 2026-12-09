<?php

namespace App\Http\Requests\Api\MiniApp\Profile;

use Illuminate\Foundation\Http\FormRequest;

class SetGenderRequest extends FormRequest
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
            'gender' => ['required', 'string'],
        ];
    }

    public function gender(): string
    {
        return (string) $this->input('gender');
    }
}
