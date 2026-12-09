<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminAccountDeletionQuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'prompt_fa' => $this->prompt_fa,
            'type' => $this->type->value,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'scale_min' => $this->scale_min,
            'scale_max' => $this->scale_max,
            'options' => $this->whenLoaded('options', fn () => $this->options->map(fn ($option) => [
                'id' => $option->id,
                'label_fa' => $option->label_fa,
                'sort_order' => $option->sort_order,
                'is_active' => $option->is_active,
            ])->values()->all()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
