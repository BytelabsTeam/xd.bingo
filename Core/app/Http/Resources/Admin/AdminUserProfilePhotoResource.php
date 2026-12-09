<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin \App\Models\UserProfilePhoto */
class AdminUserProfilePhotoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $analysis = is_array($this->ai_analysis) ? $this->ai_analysis : null;

        return [
            'id' => $this->id,
            'url' => Storage::disk('public')->url($this->storage_path),
            'sort_order' => $this->sort_order,
            'is_primary' => $this->is_primary,
            'face_detected' => $this->face_detected,
            'analysis_pending' => $this->face_detected === null,
            'ai_analysis' => $analysis !== null ? [
                'summary' => $analysis['summary'] ?? null,
                'appearance_tags' => collect($analysis['appearance_tags'] ?? [])
                    ->map(fn ($tag) => is_array($tag) ? (string) ($tag['name'] ?? '') : (string) $tag)
                    ->filter()
                    ->values()
                    ->all(),
            ] : null,
        ];
    }
}
