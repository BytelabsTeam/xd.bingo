<?php

namespace App\Http\Requests\Api\MiniApp\Chat;

use App\Enums\MediaKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class UploadChatMediaRequest extends FormRequest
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
            'file' => ['required', 'file', 'max:51200'],
            'media_kind' => ['nullable', Rule::in(MediaKind::values())],
        ];
    }

    public function uploadedFile(): UploadedFile
    {
        return $this->file('file');
    }

    public function mediaKind(): ?string
    {
        return $this->filled('media_kind') ? (string) $this->input('media_kind') : null;
    }
}
