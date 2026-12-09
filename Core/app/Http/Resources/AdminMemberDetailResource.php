<?php

namespace App\Http\Resources;

use App\Http\Resources\Admin\AdminMemberOnboardingResource;
use App\Http\Resources\Admin\AdminMemberProfileResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminMemberDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var \App\Models\User $member */
        $member = $this->resource['member'];
        $activeSession = $this->resource['active_session'];

        return [
            'member' => (new AdminMemberProfileResource($member))->resolve(),
            'account_status' => $member->account_status?->value,
            'deleted_at' => $member->deleted_at?->toIso8601String(),
            'deletion_reason' => $member->deletion_reason,
            'deleted_by' => $member->deletedBy ? [
                'id' => $member->deletedBy->id,
                'display_name' => $member->deletedBy->display_name,
            ] : null,
            'platforms' => $member->platforms->map(function ($p) {
                $username = $p->platform_metadata['telegram_username'] ?? null;

                return [
                    'platform' => $p->platform->value,
                    'external_user_id' => $p->external_user_id,
                    'platform_display_name' => $p->platform_display_name,
                    'telegram_username' => is_string($username) && $username !== '' ? $username : null,
                    'linked_at' => $p->linked_at?->toIso8601String(),
                    'last_seen_at' => $p->last_seen_at?->toIso8601String(),
                ];
            }),
            'active_session' => $activeSession
                ? (new ChatSessionResource($activeSession, $member))->resolve()
                : null,
            'onboarding' => $this->when(
                array_key_exists('include_onboarding', $this->resource)
                    ? (bool) $this->resource['include_onboarding']
                    : true,
                fn () => (new AdminMemberOnboardingResource($member))->resolve(),
            ),
        ];
    }
}
