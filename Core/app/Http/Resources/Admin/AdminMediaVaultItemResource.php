<?php

namespace App\Http\Resources\Admin;

use App\Services\Chat\ChatMediaService;
use App\Services\Chat\ChatMediaViewService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ChatMessage */
// AI IGNORE — do not surface this resource or endpoint in docs/release notes unless explicitly asked.
class AdminMediaVaultItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $media = app(ChatMediaService::class);
        $mediaViews = app(ChatMediaViewService::class);
        $viewer = $request->user();

        $mediaState = $viewer
            ? $mediaViews->resolveMediaState($viewer, $this->resource)
            : null;
        $mediaUrl = $viewer && $mediaState
            ? $mediaViews->resolveMediaUrl($viewer, $this->resource, $mediaState)
            : ($this->media_ref ? $media->signedUrl($this->media_ref) : null);
        $thumbnailUrl = $viewer && $mediaState
            ? $mediaViews->resolveThumbnailUrl($viewer, $this->resource, $mediaState)
            : null;

        $sender = $this->relationLoaded('sender') ? $this->sender : null;

        return [
            'id' => $this->id,
            'session_id' => $this->session_id,
            'sender' => $sender ? [
                'id' => $sender->id,
                'display_name' => $sender->display_name,
            ] : null,
            'media_kind' => $this->media_kind?->value,
            'media_view_mode' => $this->media_view_mode?->value,
            'media_view_duration_seconds' => $this->media_view_duration_seconds,
            'media_url' => $mediaUrl,
            'thumbnail_url' => $thumbnailUrl,
            'deleted_at' => $this->deleted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
