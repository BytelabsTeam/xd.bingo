<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class AdminMemberSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'display_name' => $this->display_name,
            'telegram_username' => $this->resolveTelegramUsername(),
            'verification_status' => $this->verification_status?->value,
            'account_status' => $this->account_status?->value,
            'active_platform' => $this->active_platform?->value,
            'last_active_at' => $this->last_active_at?->toIso8601String(),
            'current_plan' => $this->whenLoaded('subscriptions', function () {
                $plan = $this->subscriptions->first()?->plan;

                return [
                    'code' => $plan?->code ?? 'free',
                    'name' => $plan?->name ?? 'Free',
                    'is_free_tier' => (bool) ($plan?->is_free_tier ?? true),
                ];
            }),
            'onboarding_completed' => (bool) $this->onboarding_completed,
            'onboarding_tag_restart_used_at' => $this->onboarding_tag_restart_used_at?->toIso8601String(),
            'onboarding_tag_restart_available' => (bool) $this->onboarding_completed
                && $this->onboarding_tag_restart_used_at === null,
            'platforms' => $this->whenLoaded('platforms', fn () => $this->platforms->map(fn ($p) => [
                'platform' => $p->platform->value,
                'external_user_id' => $p->external_user_id,
                'telegram_username' => self::usernameFromMetadata($p->platform_metadata),
            ])),
        ];
    }

    private function resolveTelegramUsername(): ?string
    {
        if (! $this->relationLoaded('platforms')) {
            return null;
        }

        foreach ($this->platforms as $platform) {
            $username = self::usernameFromMetadata($platform->platform_metadata);
            if ($username !== null) {
                return $username;
            }
        }

        return null;
    }

    /** @param  array<string, mixed>|null  $metadata */
    private static function usernameFromMetadata(?array $metadata): ?string
    {
        $username = $metadata['telegram_username'] ?? null;

        return is_string($username) && $username !== '' ? $username : null;
    }
}
