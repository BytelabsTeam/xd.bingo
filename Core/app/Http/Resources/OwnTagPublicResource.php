<?php

namespace App\Http\Resources;

use App\Models\OwnTag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OwnTag */
class OwnTagPublicResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->type->value,
            'tag_id' => $this->id,
            'source' => $this->pivot?->source,
        ];
    }
}
