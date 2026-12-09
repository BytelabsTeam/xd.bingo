<?php

namespace App\Services\Settings;

use App\Enums\OnlineStatusVisibility;
use App\Models\User;
use App\Services\Notification\MemberNotificationService;
use App\Support\MemberPreferencesNormalizer;

class MemberPreferencesService
{
    public function __construct(
        private readonly MemberNotificationService $notifications,
    ) {}

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        return array_merge($this->notifications->defaultPreferences(), [
            'online_status_visibility' => OnlineStatusVisibility::Everybody->value,
            'break_enabled' => false,
        ]);
    }

    /** @return array<string, mixed> */
    public function get(User $user): array
    {
        $prefs = array_merge(
            $this->defaults(),
            MemberPreferencesNormalizer::normalize($user->member_preferences),
        );

        // Durable column — authoritative for discovery/search/AI Match exclusion.
        $prefs['break_enabled'] = (bool) $user->break_enabled;

        return $prefs;
    }

    public function onlineStatusVisibility(User $user): OnlineStatusVisibility
    {
        $raw = $this->get($user)['online_status_visibility'] ?? OnlineStatusVisibility::Everybody->value;

        return OnlineStatusVisibility::tryFrom((string) $raw) ?? OnlineStatusVisibility::Everybody;
    }
}
