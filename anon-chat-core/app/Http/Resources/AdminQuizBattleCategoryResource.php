<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminQuizBattleCategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title_fa' => $this->title_fa,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'questions_count' => $this->questions_count ?? null,
        ];
    }
}
