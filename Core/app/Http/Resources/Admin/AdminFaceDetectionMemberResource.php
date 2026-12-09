<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin \App\Models\User */
class AdminFaceDetectionMemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'display_name' => $this->display_name,
            'has_face_in_profile' => (bool) $this->has_face_in_profile,
            'photos' => $this->profilePhotos->map(static function ($photo): array {
                return [
                    'id' => $photo->id,
                    'url' => Storage::disk('public')->url($photo->storage_path),
                    'sort_order' => $photo->sort_order,
                    'is_primary' => (bool) $photo->is_primary,
                    'face_detected' => $photo->face_detected,
                ];
            })->values()->all(),
        ];
    }
}
