<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class AnonymousLinkTargetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->anonymous_link_slug,
            'display_hint' => 'Send an anonymous message',
        ];
    }
}
