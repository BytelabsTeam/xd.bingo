<?php

namespace App\Http\Resources;

use App\Models\TruthOrDareQuestionCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TruthOrDareQuestionCategory */
class TruthOrDareCategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code->value,
            'name_en' => $this->name_en,
            'name_fa' => $this->name_fa,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
        ];
    }
}
