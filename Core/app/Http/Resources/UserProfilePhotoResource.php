<?php

namespace App\Http\Resources;

use App\Services\Profile\ProfilePhotoService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Facades\Storage;

/** @mixin \App\Models\UserProfilePhoto */
class UserProfilePhotoResource extends JsonResource
{
    private static ?bool $analysisEnabled = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'url' => Storage::disk('public')->url($this->storage_path),
            'sort_order' => $this->sort_order,
            'is_primary' => $this->is_primary,
            'face_detected' => $this->face_detected,
            'analysis_pending' => $this->face_detected === null && $this->photoAnalysisEnabled(),
        ];
    }

    private function photoAnalysisEnabled(): bool
    {
        if (self::$analysisEnabled === null) {
            self::$analysisEnabled = app(ProfilePhotoService::class)->photoAnalysisEnabled();
        }

        return self::$analysisEnabled;
    }
}
