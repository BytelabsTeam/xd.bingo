<?php

namespace App\Http\Resources\Admin;

use App\Enums\MessageContentType;
use App\Models\User;
use App\Services\Chat\ChatMediaService;
use App\Services\Chat\ChatMediaViewService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ChatMessage */
class AdminMemberChatMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $member = $request->route('user');
        $memberId = $member instanceof User ? $member->id : (int) $member;
        $media = app(ChatMediaService::class);
        $mediaViews = app(ChatMediaViewService::class);

        $sender = $this->relationLoaded('sender') ? $this->sender : null;

        $side = 'system';
        if ($this->sender_id === $memberId) {
            $side = 'self';
        } elseif ($this->sender_id !== null) {
            $side = 'partner';
        }

        $mediaState = null;
        $mediaUrl = null;
        $thumbnailUrl = null;

        if ($this->media_ref && $viewer) {
            if (
                $this->content_type !== MessageContentType::Text
                && $this->content_type !== MessageContentType::System
            ) {
                $mediaState = $mediaViews->resolveMediaState($viewer, $this->resource);
                $mediaUrl = $mediaViews->resolveMediaUrl($viewer, $this->resource, $mediaState);
                $thumbnailUrl = $mediaViews->resolveThumbnailUrl($viewer, $this->resource, $mediaState);
            } else {
                $mediaUrl = $media->signedUrl($this->media_ref);
            }
        }

        return [
            'id' => $this->id,
            'session_id' => $this->session_id,
            'content_type' => $this->content_type->value,
            'body' => $this->body,
            'media_ref' => $this->media_ref,
            'media_kind' => $this->media_kind?->value,
            'media_view_mode' => $this->media_view_mode?->value,
            'media_view_duration_seconds' => $this->media_view_duration_seconds,
            'media_state' => $mediaState?->value,
            'media_url' => $mediaUrl,
            'thumbnail_url' => $thumbnailUrl,
            'side' => $side,
            'sender' => $sender ? [
                'id' => $sender->id,
                'display_name' => $sender->display_name,
                'avatar_url' => $sender->avatar_path ? '/storage/'.$sender->avatar_path : null,
            ] : null,
            'reply_to_message_id' => $this->reply_to_message_id,
            'deleted_at' => $this->deleted_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'edited_at' => $this->edited_at?->toIso8601String(),
            'is_edited' => $this->edited_at !== null,
        ];
    }
}
