<?php

namespace App\Http\Resources;

use App\Models\OwnTag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OwnTag */
class OwnTagResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->type->value,
            'group_id' => $this->group_id,
            'group_slug' => $this->relationLoaded('group') ? $this->group?->slug : null,
            'tag_id' => $this->id,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
            'source' => $this->pivot?->source,
        ];
    }
}
