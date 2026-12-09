<?php

namespace App\Http\Requests\Api\MiniApp\ProfilePhoto;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class UploadProfilePhotosRequest extends FormRequest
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
            'photos' => ['sometimes', 'array', 'min:1', 'max:10'],
            'photos.*' => ['file', 'image', 'max:25600'],
            'photo' => ['sometimes', 'file', 'image', 'max:25600'],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Normalized list of uploaded files, tolerating both the `photos[]` array
     * and the single `photo` field.
     *
     * @return array<int, UploadedFile>
     */
    public function photos(): array
    {
        $photos = $this->file('photos', []);
        if (! is_array($photos)) {
            $photos = [$photos];
        }

        if ($photos === [] && $this->hasFile('photo')) {
            $photos = [$this->file('photo')];
        }

        return array_values(array_filter($photos));
    }

    public function isPrimary(): bool
    {
        return $this->has('is_primary') ? $this->boolean('is_primary') : false;
    }
}
