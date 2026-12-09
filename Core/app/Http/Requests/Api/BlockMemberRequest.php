<?php

namespace App\Http\Requests\Api;

use App\DTO\Safety\BlockMemberData;
use App\Enums\BlockScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BlockMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'blocked_user_id' => ['required', 'integer', 'exists:users,id'],
            'scope' => ['sometimes', Rule::enum(BlockScope::class)],
        ];
    }

    public function toDto(): BlockMemberData
    {
        return new BlockMemberData(
            blockedUserId: (int) $this->validated('blocked_user_id'),
            scope: isset($this->validated()['scope'])
                ? BlockScope::from($this->validated('scope'))
                : BlockScope::Global,
        );
    }
}
