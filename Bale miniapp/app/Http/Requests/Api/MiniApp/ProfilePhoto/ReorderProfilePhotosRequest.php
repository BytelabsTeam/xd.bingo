<?php

namespace App\Http\Requests\Api\MiniApp\ProfilePhoto;

use Illuminate\Foundation\Http\FormRequest;

class ReorderProfilePhotosRequest extends FormRequest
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
            'order' => ['required', 'array', 'min:1'],
            'order.*' => ['integer', 'min:1'],
        ];
    }

    /**
     * @return array<int, int>
     */
    public function order(): array
    {
        return array_map('intval', $this->input('order'));
    }
}
