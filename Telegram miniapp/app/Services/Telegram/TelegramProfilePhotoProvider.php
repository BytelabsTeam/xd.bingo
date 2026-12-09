<?php

namespace App\Services\Telegram;

use App\Contracts\Telegram\TelegramApiClientInterface;
use App\Contracts\Telegram\TelegramProfilePhotoProviderInterface;
use App\DTO\Telegram\TelegramProfilePhoto;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Fetches a Telegram member's current profile photo via the Bot API so it can be
 * imported as the AI onboarding primary photo (see docs/Telegram/Telegram Bot API.html
 * — getUserProfilePhotos / getFile / file download by path).
 */
class TelegramProfilePhotoProvider implements TelegramProfilePhotoProviderInterface
{
    public function __construct(
        private readonly TelegramApiClientInterface $api,
    ) {}

    public function hasPhoto(string $externalUserId): bool
    {
        return $this->largestPhotoFileIds($externalUserId, 1) !== [];
    }

    public function fetch(string $externalUserId): ?TelegramProfilePhoto
    {
        $fileIds = $this->largestPhotoFileIds($externalUserId, 1);
        $fileId = $fileIds[0] ?? null;

        if ($fileId === null) {
            return null;
        }

        $filePath = $this->resolveFilePath($fileId);

        if ($filePath === null) {
            return null;
        }

        return $this->download($filePath);
    }

    public function fetchMany(string $externalUserId, int $limit = 9): array
    {
        $limit = max(1, min($limit, 20)); // Match Core admin max for ai_onboarding_max_photos.

        $photos = [];
        foreach ($this->largestPhotoFileIds($externalUserId, $limit) as $fileId) {
            $filePath = $this->resolveFilePath($fileId);
            if ($filePath === null) {
                continue;
            }

            $photo = $this->download($filePath);
            if ($photo !== null) {
                $photos[] = $photo;
            }
        }

        return $photos;
    }

    /**
     * The largest-size `file_id` of each of the member's most-recent profile photos
     * (most-recent first — Telegram's native order), capped at $limit.
     *
     * @return list<string>
     */
    private function largestPhotoFileIds(string $externalUserId, int $limit): array
    {
        try {
            $result = $this->api->request('getUserProfilePhotos', [
                'user_id' => (int) $externalUserId,
                'limit' => $limit,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Telegram getUserProfilePhotos failed', ['message' => $e->getMessage()]);

            return [];
        }

        $entries = $result['photos'] ?? null;

        if (! is_array($entries) || $entries === []) {
            return [];
        }

        $fileIds = [];
        foreach ($entries as $sizes) {
            if (! is_array($sizes) || $sizes === []) {
                continue;
            }

            // Telegram returns sizes ascending; the last entry is the largest resolution.
            $largest = $sizes[array_key_last($sizes)];
            $fileId = $largest['file_id'] ?? null;

            if (is_string($fileId) && $fileId !== '') {
                $fileIds[] = $fileId;
            }
        }

        return $fileIds;
    }

    private function resolveFilePath(string $fileId): ?string
    {
        try {
            $file = $this->api->request('getFile', ['file_id' => $fileId]);
        } catch (\Throwable $e) {
            Log::warning('Telegram getFile failed', ['message' => $e->getMessage()]);

            return null;
        }

        $filePath = $file['file_path'] ?? null;

        return is_string($filePath) && $filePath !== '' ? $filePath : null;
    }

    private function download(string $filePath): ?TelegramProfilePhoto
    {
        $token = (string) config('telegram.bot_token');
        $baseUrl = rtrim((string) config('telegram.api_base_url'), '/');

        try {
            $response = Http::timeout(15)->get("{$baseUrl}/file/bot{$token}/{$filePath}");
        } catch (\Throwable $e) {
            Log::warning('Telegram file download failed', ['message' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $contentType = $response->header('Content-Type');

        return new TelegramProfilePhoto(
            contents: $response->body(),
            mimeType: is_string($contentType) && $contentType !== '' ? $contentType : 'image/jpeg',
            fileName: basename($filePath),
        );
    }
}
