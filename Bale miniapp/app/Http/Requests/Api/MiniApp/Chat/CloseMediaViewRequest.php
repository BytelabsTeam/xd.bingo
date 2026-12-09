<?php

namespace App\Http\Requests\Api\MiniApp\Chat;

use Illuminate\Foundation\Http\FormRequest;

class CloseMediaViewRequest extends FormRequest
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
            'elapsed_ms' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function elapsedMs(): ?int
    {
        return $this->filled('elapsed_ms') ? (int) $this->input('elapsed_ms') : null;
    }
}
