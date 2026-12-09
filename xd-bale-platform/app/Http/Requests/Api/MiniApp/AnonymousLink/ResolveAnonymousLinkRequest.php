<?php

namespace App\Http\Requests\Api\MiniApp\AnonymousLink;

use Illuminate\Foundation\Http\FormRequest;

class ResolveAnonymousLinkRequest extends FormRequest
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
            'slug' => ['required', 'string', 'max:255'],
        ];
    }

    public function slug(): string
    {
        return (string) $this->query('slug');
    }
}
