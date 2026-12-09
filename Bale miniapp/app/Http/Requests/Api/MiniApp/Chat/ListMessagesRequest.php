<?php

namespace App\Http\Requests\Api\MiniApp\Chat;

use Illuminate\Foundation\Http\FormRequest;

class ListMessagesRequest extends FormRequest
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
            'after_id' => ['nullable', 'integer', 'min:0'],
            'before_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * Build the core message-history query, preferring cursor paging
     * (after_id / before_id) over offset paging.
     *
     * @return array<string, mixed>
     */
    public function toQuery(): array
    {
        $validated = $this->validated();

        $query = ['session_id' => (int) $validated['session_id']];
        $query['per_page'] = (int) ($validated['per_page'] ?? 30);

        if (isset($validated['after_id'])) {
            $query['after_id'] = (int) $validated['after_id'];
        } elseif (isset($validated['before_id'])) {
            $query['before_id'] = (int) $validated['before_id'];
        } else {
            $query['page'] = (int) ($validated['page'] ?? 1);
        }

        return $query;
    }
}
