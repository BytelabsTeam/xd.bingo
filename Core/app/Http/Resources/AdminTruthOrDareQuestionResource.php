<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminTruthOrDareQuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        if ($this->resource instanceof \App\Models\TruthOrDareQuestionCategory) {
            return [
                'id' => $this->id,
                'code' => $this->code->value,
                'name_en' => $this->name_en,
                'name_fa' => $this->name_fa,
                'sort_order' => $this->sort_order,
                'is_active' => $this->is_active,
            ];
        }

        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'code' => $this->category->code->value,
                'name_en' => $this->category->name_en,
                'name_fa' => $this->category->name_fa,
            ]),
            'content_en' => $this->content_en,
            'content_fa' => $this->content_fa,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
