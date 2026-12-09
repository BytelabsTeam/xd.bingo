<?php

namespace App\Http\Requests\Api\MiniApp\Chat;

use Illuminate\Foundation\Http\FormRequest;

class ResolveMediaUrlRequest extends FormRequest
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
            'media_ref' => ['required', 'string', 'max:500'],
        ];
    }

    public function mediaRef(): string
    {
        return (string) $this->query('media_ref');
    }
}
