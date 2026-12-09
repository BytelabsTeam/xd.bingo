<?php

namespace App\Services\Chat;

use App\Exceptions\BusinessRuleException;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Support\SupportAgentRegistry;
use App\Support\ApiErrorCode;

class ChatSessionAccessGuard
{
    public function assertCanAccessSession(User $user, ChatSession $session): void
    {
        if ($this->userCanAccessSession($user, $session)) {
            return;
        }

        throw new BusinessRuleException(
            'You are not part of this conversation.',
            ApiErrorCode::ChatNotParticipant,
        );
    }

    public function userCanAccessSession(User $user, ChatSession $session): bool
    {
        if ($session->isSupport()) {
            if ($session->member_one_id === $user->id) {
                return true;
            }

            return app(SupportAgentRegistry::class)->isSupportAgent($user);
        }

        if ($session->includesUser($user)) {
            return true;
        }

        return $session->recipient_id === $user->id || $session->member_two_id === $user->id;
    }

    /**
     * @return list<int>
     */
    public function participantUserIds(ChatSession $session): array
    {
        if ($session->isSupport()) {
            $ids = [];

            if ($session->member_one_id) {
                $ids[] = $session->member_one_id;
            }

            $ids = array_merge($ids, app(\App\Services\Support\SupportAgentRegistry::class)->allSupportAgentIds());

            return array_values(array_unique($ids));
        }

        $ids = [];

        if ($session->member_one_id) {
            $ids[] = $session->member_one_id;
        }

        if ($session->member_two_id) {
            $ids[] = $session->member_two_id;
        }

        if ($session->recipient_id && ! in_array($session->recipient_id, $ids, true)) {
            $ids[] = $session->recipient_id;
        }

        return array_values(array_unique($ids));
    }
}
