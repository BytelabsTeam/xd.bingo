<?php

namespace App\Http\Requests\Api\MiniApp\AiOnboarding;

use Illuminate\Foundation\Http\FormRequest;

class ImportTelegramPhotoRequest extends FormRequest
{
    /** Matches Core admin validation max for `ai_onboarding_max_photos`. */
    public const ABSOLUTE_MAX_PHOTOS = 20;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $max = self::ABSOLUTE_MAX_PHOTOS;

        return [
            'is_primary' => ['sometimes', 'boolean'],
            'indices' => ['sometimes', 'array', 'max:'.$max],
            'indices.*' => ['integer', 'min:0', 'max:'.($max - 1)],
            'photos' => ['sometimes', 'array', 'max:'.$max],
            'photos.*' => ['file', 'image', 'max:25600'],
        ];
    }

    public function isPrimary(): bool
    {
        return $this->has('is_primary') ? $this->boolean('is_primary') : true;
    }
}
