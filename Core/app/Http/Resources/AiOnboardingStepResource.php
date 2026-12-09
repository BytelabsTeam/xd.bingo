<?php

namespace App\Http\Resources;

use App\Models\AiOnboardingStep;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AiOnboardingStep
 */
class AiOnboardingStepResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'title' => $this->title,
            'kind' => $this->kind->value,
            'tag_type' => $this->tag_type?->value,
            'tag_types' => $this->tag_types ?? [],
            'assignment_type' => $this->assignment_type?->value,
            'enabled' => $this->enabled,
            'sort_order' => $this->sort_order,
            'prompts' => $this->prompts,
            'hardcoded_messages' => $this->hardcoded_messages,
            'extraction_config' => $this->extraction_config,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
