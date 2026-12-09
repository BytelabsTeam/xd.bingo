<?php

namespace App\Http\Requests\Api\MiniApp\Chat;

use Illuminate\Foundation\Http\FormRequest;

class ResolveMediaUrlsRequest extends FormRequest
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
            'session_id' => ['required', 'integer', 'min:1'],
            'media_refs' => ['required', 'array', 'min:1', 'max:50'],
            'media_refs.*' => ['required', 'string', 'max:500'],
        ];
    }

    public function sessionId(): int
    {
        return (int) $this->integer('session_id');
    }

    /**
     * @return list<string>
     */
    public function mediaRefs(): array
    {
        return array_values(array_map(strval(...), (array) $this->input('media_refs', [])));
    }
}
