<?php

namespace App\Http\Resources;

use App\Enums\PublicProfileContext;
use App\Models\MemberProfileView;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfileViewReceivedItemResource extends JsonResource
{
    public function __construct(
        private readonly MemberProfileView $view,
        private readonly PublicProfileResource $profile,
    ) {
        parent::__construct($view);
    }

    public function toArray(Request $request): array
    {
        $unlocked = $this->view->isUnlocked();
        $context = $unlocked
            ? PublicProfileContext::ProfileViewUnlocked
            : PublicProfileContext::ProfileViewReceived;

        return [
            'profile_view_id' => $this->view->id,
            'unlocked' => $unlocked,
            'created_at' => $this->view->created_at?->toIso8601String(),
            'last_viewed_at' => $this->view->last_viewed_at?->toIso8601String(),
            'unlocked_at' => $this->view->unlocked_at?->toIso8601String(),
            'chat_session_id' => $this->view->chat_session_id,
            'has_direct_chat' => $this->view->chat_session_id !== null,
            'context' => $context->value,
            'profile' => $this->profile,
        ];
    }
}
