<?php

namespace App\Http\Requests\Api\Admin;

use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Services\Ai\Onboarding\Support\OnboardingQuickReplies;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminUpdateAiOnboardingStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'tag_type' => ['sometimes', 'nullable', Rule::enum(TagType::class)],
            'tag_types' => ['sometimes', 'nullable', 'array'],
            'tag_types.*' => [Rule::enum(TagType::class)],
            'assignment_type' => ['sometimes', 'nullable', Rule::enum(TagAssignmentType::class)],
            'title' => ['sometimes', 'nullable', 'array'],
            'title.fa' => ['sometimes', 'nullable', 'string', 'max:120'],
            'title.en' => ['sometimes', 'nullable', 'string', 'max:120'],
            'prompts' => ['sometimes', 'nullable', 'array'],
            'hardcoded_messages' => ['sometimes', 'nullable', 'array'],
            'hardcoded_messages.*.content_fa' => ['sometimes', 'string', 'max:2000'],
            'hardcoded_messages.*.content_en' => ['sometimes', 'string', 'max:2000'],
            'extraction_config' => ['sometimes', 'nullable', 'array'],
            'extraction_config.auto_advance' => ['sometimes', 'boolean'],
            'extraction_config.min_required' => ['sometimes', 'integer', 'min:0', 'max:20'],
            'extraction_config.candidate_count' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'extraction_config.quick_replies' => ['sometimes', 'nullable', 'array', 'max:6'],
            'extraction_config.quick_replies.*' => ['string', 'max:32', Rule::in(OnboardingQuickReplies::ALLOWED_TOKENS)],
        ];
    }
}
