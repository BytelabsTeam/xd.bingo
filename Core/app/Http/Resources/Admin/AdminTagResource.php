<?php

namespace App\Http\Resources\Admin;

use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Tag */
class AdminTagResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_normalized' => $this->name_normalized,
            'type' => $this->type->value,
            'is_active' => (bool) $this->is_active,
            'self_count' => (int) ($this->self_count ?? 0),
            'desired_count' => (int) ($this->desired_count ?? 0),
            'own_tag' => [
                'id' => $this->id,
                'name' => $this->name,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
