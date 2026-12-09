<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ChatCloseMediaViewRequest extends FormRequest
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
            'elapsed_ms' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    public function elapsedMs(): ?int
    {
        return isset($this->validated()['elapsed_ms'])
            ? (int) $this->validated()['elapsed_ms']
            : null;
    }
}
