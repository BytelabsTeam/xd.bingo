<?php

namespace App\Http\Requests\Api;

use App\Enums\MediaKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChatMediaUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file'],
            'media_kind' => ['sometimes', Rule::enum(MediaKind::class)],
        ];
    }
}
