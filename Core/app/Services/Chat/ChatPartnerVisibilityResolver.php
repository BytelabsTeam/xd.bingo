<?php

namespace App\Services\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ProfileVisibility;
use App\Models\ChatSession;
use App\Models\User;
use App\Support\DeletedAccountLabel;

class ChatPartnerVisibilityResolver
{
    /**
     * @return array{display_name: ?string, visibility: ProfileVisibility, partner_user_id: ?int, account_status: ?string}
     */
    public function resolve(ChatSession $session, User $viewer): array
    {
        if ($session->product_line === ChatProductLine::Support) {
            return $this->resolveSupport($session, $viewer);
        }

        if ($session->product_line === ChatProductLine::AnonymousLink) {
            return $this->resolveAnonymousLink($session, $viewer);
        }

        $partner = $session->partnerOf($viewer);

        if (! $partner) {
            return [
                'display_name' => null,
                'visibility' => ProfileVisibility::Anonymous,
                'partner_user_id' => null,
                'account_status' => null,
            ];
        }

        if (DeletedAccountLabel::isDeleted($partner)) {
            return [
                'display_name' => DeletedAccountLabel::displayName(),
                'visibility' => ProfileVisibility::Revealed,
                'partner_user_id' => $partner->id,
                'account_status' => $partner->account_status->value,
            ];
        }

        if (in_array($session->product_line, [ChatProductLine::DirectRequest, ChatProductLine::DirectChat], true)) {
            return [
                'display_name' => $partner->display_name,
                'visibility' => ProfileVisibility::Revealed,
                'partner_user_id' => $partner->id,
                'account_status' => $partner->account_status->value,
            ];
        }

        $revealed = $session->isRevealedFor($viewer);

        return [
            'display_name' => $revealed ? $partner->display_name : null,
            'visibility' => $revealed ? ProfileVisibility::Revealed : ProfileVisibility::Anonymous,
            'partner_user_id' => $partner->id,
            'account_status' => $partner->account_status->value,
        ];
    }

    /**
     * @return array{display_name: ?string, visibility: ProfileVisibility, partner_user_id: ?int}
     */
    private function resolveSupport(ChatSession $session, User $viewer): array
    {
        if (app(\App\Services\Support\SupportAgentRegistry::class)->isSupportAgent($viewer)) {
            $member = $session->memberOne;

            return [
                'display_name' => $member?->display_name,
                'visibility' => ProfileVisibility::Revealed,
                'partner_user_id' => $member?->id,
                'account_status' => $member?->account_status?->value,
            ];
        }

        return [
            'display_name' => 'Support',
            'visibility' => ProfileVisibility::Anonymous,
            'partner_user_id' => null,
            'account_status' => null,
        ];
    }

    /**
     * @return array{display_name: ?string, visibility: ProfileVisibility, partner_user_id: ?int}
     */
    private function resolveAnonymousLink(ChatSession $session, User $viewer): array
    {
        if ($session->member_two_id === $viewer->id) {
            $recipient = User::query()->find($session->recipient_id);

            return [
                'display_name' => $recipient?->display_name,
                'visibility' => ProfileVisibility::Revealed,
                'partner_user_id' => $recipient?->id,
                'account_status' => $recipient?->account_status?->value,
            ];
        }

        if ($session->recipient_id === $viewer->id || $session->member_one_id === $viewer->id) {
            return [
                'display_name' => $session->anonymous_alias,
                'visibility' => ProfileVisibility::Anonymous,
                'partner_user_id' => $session->member_two_id,
                'account_status' => null,
            ];
        }

        return [
            'display_name' => $session->anonymous_alias,
            'visibility' => ProfileVisibility::Anonymous,
            'partner_user_id' => null,
            'account_status' => null,
        ];
    }
}
