<?php

namespace App\Http\Requests\Api\MiniApp\AiOnboarding;

use Illuminate\Foundation\Http\FormRequest;

class UploadOnboardingPhotoRequest extends FormRequest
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
            'photo' => ['sometimes', 'file', 'image', 'max:25600'],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }

    public function isPrimary(): bool
    {
        return $this->has('is_primary') ? $this->boolean('is_primary') : true;
    }
}
