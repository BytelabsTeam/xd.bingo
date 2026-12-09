<?php

namespace App\Http\Requests\Api\MiniApp\AnonymousLink;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class UploadAnonymousMediaRequest extends FormRequest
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
            'file' => ['sometimes', 'file', 'max:51200'],
            'media_kind' => ['sometimes', 'string', Rule::in(['Image', 'Voice', 'Video', 'Document'])],
        ];
    }

    public function uploadedFile(): ?UploadedFile
    {
        return $this->file('file');
    }

    public function mediaKind(): ?string
    {
        return $this->input('media_kind');
    }
}
