<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ChatMediaUrlsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'session_id' => ['required', 'integer', 'min:1'],
            'media_refs' => ['required', 'array', 'min:1', 'max:50'],
            'media_refs.*' => ['required', 'string', 'max:500'],
        ];
    }
}
