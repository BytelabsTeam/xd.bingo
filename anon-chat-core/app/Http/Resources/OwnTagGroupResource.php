<?php

namespace App\Http\Resources;

use App\Models\OwnTagGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OwnTagGroup */
class OwnTagGroupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'category' => $this->category->value,
            'selection_mode' => $this->selection_mode->value,
            'min_selections' => $this->min_selections,
            'max_selections' => $this->max_selections,
            'is_required' => $this->is_required,
            'visible_to_gender' => $this->visible_to_gender?->value,
            'sort_order' => $this->sort_order,
            'tags' => OwnTagResource::collection($this->whenLoaded('ownTags')),
        ];
    }
}
