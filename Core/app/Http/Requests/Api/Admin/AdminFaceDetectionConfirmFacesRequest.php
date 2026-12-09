<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;

class AdminFaceDetectionConfirmFacesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'photo_ids' => ['required', 'array', 'min:1', 'max:5000'],
            'photo_ids.*' => ['integer', 'min:1'],
        ];
    }
}
