<?php

namespace App\Http\Resources;

use App\Enums\Platform;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class AdminAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'display_name' => $this->display_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'telegram_username' => $this->resolveTelegramUsername(),
            'telegram_external_user_id' => $this->resolveTelegramExternalUserId(),
            'account_status' => $this->account_status?->value,
            'is_admin' => (bool) $this->is_admin,
            'platforms' => $this->whenLoaded('platforms', fn () => $this->platforms->map(fn ($p) => [
                'platform' => $p->platform->value,
                'external_user_id' => $p->external_user_id,
            ])->values()->all()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function resolveTelegramUsername(): ?string
    {
        if (! $this->relationLoaded('platforms')) {
            return null;
        }

        foreach ($this->platforms as $platform) {
            if ($platform->platform !== Platform::Telegram) {
                continue;
            }

            $username = $platform->platform_metadata['telegram_username'] ?? null;
            if (is_string($username) && $username !== '') {
                return $username;
            }
        }

        return null;
    }

    private function resolveTelegramExternalUserId(): ?string
    {
        if (! $this->relationLoaded('platforms')) {
            return null;
        }

        foreach ($this->platforms as $platform) {
            if ($platform->platform === Platform::Telegram) {
                return $platform->external_user_id;
            }
        }

        return null;
    }
}
