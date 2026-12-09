<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin \App\Models\User */
class AdminMemberReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'display_name' => $this->display_name,
            'gender' => $this->gender?->value,
            'looking_for' => $this->looking_for?->value,
            'city' => $this->whenLoaded('city', fn () => $this->city ? [
                'id' => $this->city->id,
                'name' => $this->city->name,
            ] : null),
            'bio' => $this->bio,
            'profile_hidden' => (bool) $this->profile_hidden,
            'account_status' => $this->account_status?->value,
            'photos' => $this->whenLoaded('profilePhotos', fn () => $this->profilePhotos->map(fn ($photo) => [
                'id' => $photo->id,
                'url' => Storage::disk('public')->url($photo->storage_path),
                'is_primary' => (bool) $photo->is_primary,
                'sort_order' => (int) $photo->sort_order,
            ])->values()->all()),
        ];
    }
}
