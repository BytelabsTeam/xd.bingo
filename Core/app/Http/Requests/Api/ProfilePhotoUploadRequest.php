<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class ProfilePhotoUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'photo' => ['sometimes', 'image', 'max:25600'],
            'photos' => ['sometimes', 'array', 'min:1', 'max:10'],
            'photos.*' => ['image', 'max:25600'],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if (! $this->hasFile('photo') && ! $this->hasFile('photos')) {
                $validator->errors()->add('photos', 'At least one of "photo" or "photos[]" is required.');
            }
        });
    }

    /** @return list<UploadedFile> */
    public function uploadedPhotos(): array
    {
        $files = [];

        if ($this->hasFile('photos')) {
            $uploaded = $this->file('photos');
            $uploaded = is_array($uploaded) ? $uploaded : [$uploaded];
            foreach ($uploaded as $file) {
                if ($file instanceof UploadedFile) {
                    $files[] = $file;
                }
            }
        }

        if ($this->hasFile('photo')) {
            $single = $this->file('photo');
            if ($single instanceof UploadedFile) {
                $files[] = $single;
            }
        }

        return $files;
    }
}
