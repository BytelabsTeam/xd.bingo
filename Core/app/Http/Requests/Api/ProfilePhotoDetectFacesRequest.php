<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class ProfilePhotoDetectFacesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'photos' => ['required', 'array', 'min:1', 'max:30'],
            'photos.*' => ['required', 'image', 'max:25600'],
        ];
    }

    /** @return list<UploadedFile> */
    public function uploadedPhotos(): array
    {
        $uploaded = $this->file('photos');
        $uploaded = is_array($uploaded) ? $uploaded : [$uploaded];
        $files = [];

        foreach ($uploaded as $file) {
            if ($file instanceof UploadedFile) {
                $files[] = $file;
            }
        }

        return $files;
    }
}
