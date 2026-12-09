<?php

namespace App\Http\Requests\Api;

use App\Enums\LookingFor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AiOnboardingMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'message' => ['nullable', 'string', 'max:5000'],
            'own_tag_ids' => ['nullable', 'array', 'min:1', 'max:10'],
            'own_tag_ids.*' => ['integer', 'distinct', 'min:1'],
            'looking_for' => ['nullable', 'string', Rule::enum(LookingFor::class)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $message = trim((string) $this->input('message', ''));
            $ownTagIds = $this->input('own_tag_ids');
            $lookingFor = trim((string) $this->input('looking_for', ''));

            $hasOwnTags = is_array($ownTagIds) && $ownTagIds !== [];
            $hasLookingFor = $lookingFor !== '';
            if ($message === '' && ! $hasOwnTags && ! $hasLookingFor) {
                $validator->errors()->add('message', 'A message, own_tag_ids, or looking_for is required.');
            }
        });
    }
}
