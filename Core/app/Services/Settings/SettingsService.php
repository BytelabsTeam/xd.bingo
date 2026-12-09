<?php

namespace App\Services\Settings;

use App\DTO\Settings\UpdateMemberPreferencesData;
use App\Http\Resources\MemberSettingsResource;
use App\Models\User;
use App\Services\Miniapp\MiniappBootstrapCacheInvalidator;

class SettingsService
{
    public function __construct(
        private readonly MemberPreferencesService $preferences,
        private readonly SettingsResponseCache $cache,
        private readonly MiniappBootstrapCacheInvalidator $bootstrapInvalidator,
    ) {}

    public function get(User $user): MemberSettingsResource|array
    {
        $cached = $this->cache->get((int) $user->id);
        if ($cached !== null) {
            return $cached;
        }

        $resource = new MemberSettingsResource([
            'preferences' => $this->preferences->get($user),
        ]);
        $payload = $resource->resolve();
        $this->cache->put((int) $user->id, $payload);

        return $resource;
    }

    public function update(User $user, UpdateMemberPreferencesData $data): MemberSettingsResource
    {
        $incoming = $data->preferences;
        $breakEnabled = null;

        if (array_key_exists('break_enabled', $incoming)) {
            $breakEnabled = (bool) $incoming['break_enabled'];
            unset($incoming['break_enabled']);
        }

        $mergedJson = array_merge(
            array_diff_key($this->preferences->get($user), ['break_enabled' => true]),
            $incoming,
        );
        // Drop break_enabled from JSON storage — column is source of truth.
        unset($mergedJson['break_enabled']);

        $updates = ['member_preferences' => $mergedJson];
        if ($breakEnabled !== null) {
            $updates['break_enabled'] = $breakEnabled;
        }

        $user->update($updates);
        $this->cache->forget((int) $user->id);

        $fresh = $user->fresh() ?? $user;

        if ($breakEnabled !== null) {
            $this->bootstrapInvalidator->refreshProfileAndBootstrap($fresh);
        }

        return new MemberSettingsResource([
            'preferences' => $this->preferences->get($fresh),
        ]);
    }
}
