<?php

namespace App\Services\Telegram;

use App\Contracts\Telegram\TelegramProfilePhotoProviderInterface;
use App\DTO\Telegram\TelegramProfilePhoto;

/**
 * Local/dev stand-in for {@see TelegramProfilePhotoProvider} so the AI onboarding
 * "import Telegram photo" flow can be exercised end-to-end (including the Core
 * multipart upload) without a real bot token or a real Telegram user.
 *
 * Bound instead of the real provider when `telegram.mock_profile_photo` is true
 * (see AppServiceProvider). Never bound in production.
 */
class FakeTelegramProfilePhotoProvider implements TelegramProfilePhotoProviderInterface
{
    /** 1x1 transparent PNG — deterministic placeholder, no network calls involved. */
    private const STUB_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk'
        .'+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    /**
     * Always false — in mock/local mode we never auto-suggest the Telegram photo;
     * the frontend falls through to the manual "send me your photo" button instead,
     * which then calls the import endpoint (handled by fetch() above).
     */
    public function hasPhoto(string $_externalUserId): bool
    {
        return false;
    }

    public function fetch(string $externalUserId): ?TelegramProfilePhoto
    {
        return new TelegramProfilePhoto(
            contents: base64_decode(self::STUB_PNG_BASE64),
            mimeType: 'image/png',
            fileName: "telegram-mock-{$externalUserId}.png",
        );
    }

    /**
     * Always empty in mock mode — same rationale as {@see hasPhoto()}: local dev
     * never surfaces the Telegram multi-photo picker (there are no real photos and
     * we must not hit Telegram). The frontend falls through to the manual upload
     * flow, which still exercises `fetch()` via the single-photo import endpoint.
     */
    public function fetchMany(string $_externalUserId, int $_limit = 9): array
    {
        return [];
    }
}
