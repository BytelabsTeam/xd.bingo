<?php

namespace App\Contracts\Telegram;

use App\DTO\Telegram\TelegramProfilePhoto;

interface TelegramProfilePhotoProviderInterface
{
    /**
     * Fetch the member's current Telegram profile photo (largest available size),
     * or null when the user has no profile photo / it could not be retrieved.
     */
    public function fetch(string $externalUserId): ?TelegramProfilePhoto;

    /**
     * Lightweight check — returns true only if a real (non-mocked) profile photo
     * exists for the member. Never downloads the photo bytes.
     */
    public function hasPhoto(string $externalUserId): bool;

    /**
     * Fetch up to $limit of the member's most-recent Telegram profile photos
     * (largest available size of each), ordered most-recent first — the same
     * order the previews are indexed by, so a caller can later re-select photos
     * by index. Returns an empty array when the member has no photos, when they
     * could not be retrieved, or in mock mode.
     *
     * @return list<TelegramProfilePhoto>
     */
    public function fetchMany(string $externalUserId, int $limit = 9): array;
}
