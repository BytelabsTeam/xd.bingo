<?php

namespace App\Services\MiniApp\AiOnboarding;

use App\Contracts\Core\AiOnboardingClientInterface;
use App\Contracts\Core\ProfilePhotoClientInterface;
use App\Contracts\Telegram\TelegramProfilePhotoProviderInterface;
use App\DTO\Telegram\TelegramProfilePhoto;
use App\Services\MiniApp\Support\MemberResponseMapper;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * Telegram-only AI onboarding helpers (photo import). Base-data + Core JSON
 * onboarding run in the Mini App via WS RPC (contract 5.0.0). Platform must not
 * call retired member HTTP (e.g. GET /ai-onboarding/status) — gallery cap comes
 * from Platform config; Core still enforces the real cap on multipart upload.
 */
class AiOnboardingService
{
    /** Absolute ceiling — matches Core admin validation max for `ai_onboarding_max_photos`. */
    private const ABSOLUTE_MAX_TELEGRAM_PHOTOS = 20;

    public function __construct(
        private readonly AiOnboardingClientInterface $client,
        private readonly TelegramProfilePhotoProviderInterface $photoProvider,
        private readonly MemberResponseMapper $mapper,
        private readonly ProfilePhotoClientInterface $profilePhotos,
    ) {}

    public function uploadPhoto(string $externalUserId, UploadedFile $photo, bool $isPrimary, string $locale): array
    {
        if (! $photo->isValid()) {
            throw new \InvalidArgumentException('فایل تصویر معتبر دریافت نشد.');
        }

        $realPath = $photo->getRealPath();
        $contents = ($realPath !== false && is_readable($realPath))
            ? fopen($realPath, 'r')
            : $photo->getContent();

        return $this->normalizeResponse($this->client->uploadPhoto(
            $externalUserId,
            $contents,
            $photo->getClientOriginalName(),
            $photo->getMimeType(),
            $isPrimary,
            $locale,
        ));
    }

    /**
     * Checks whether a real (non-mocked) Telegram profile photo is available and,
     * when it is, fetches and returns the photo as a base64 `preview_data_url` so
     * the mini-app can render an inline confirmation prompt without a second request.
     * Returns `{available: false}` for mock mode or when no photo exists.
     *
     * Fetches at most Platform `nahsenas.max_profile_photos` (capped at 20) so the
     * Mini App never downloads previews it cannot keep under the gallery cap.
     *
     * Contract 5.28.0: preflight via Core `POST /profile/photos/detect-faces`. Hide
     * clean no-face results; keep soft detector errors (timeout / unavailable) so
     * Confirm can still apply the upload face gate. Hard detect-faces failures
     * fail-open (show all previews). Original Bot API indices are preserved.
     */
    public function checkTelegramPhoto(string $externalUserId, string $locale = 'fa'): array
    {
        $photos = $this->photoProvider->fetchMany(
            $externalUserId,
            $this->resolveTelegramPhotoLimit(),
        );

        if ($photos === []) {
            return ['available' => false, 'photos' => []];
        }

        $photos = $this->filterTelegramPhotosWithFacePreflight($externalUserId, $photos);

        if ($photos === []) {
            return ['available' => false, 'photos' => []];
        }

        // Each preview carries its own index; the same index order is used when the
        // member picks which photos to import, so `importTelegramPhoto()` can map a
        // selection back to the right Telegram photo by re-fetching in the same order.
        $previews = [];
        foreach ($photos as $index => $photo) {
            $previews[] = [
                'index' => $index,
                'preview_data_url' => 'data:'.$photo->mimeType.';base64,'.base64_encode($photo->contents),
            ];
        }

        return [
            'available' => true,
            'photos' => $previews,
        ];
    }

    /**
     * @param  list<TelegramProfilePhoto>  $photos
     * @return array<int, TelegramProfilePhoto> keyed by original Bot API index
     */
    private function filterTelegramPhotosWithFacePreflight(string $externalUserId, array $photos): array
    {
        $files = [];
        foreach ($photos as $index => $photo) {
            $files[] = [
                'contents' => $photo->contents,
                'fileName' => $photo->fileName,
                'mimeType' => $photo->mimeType,
            ];
        }

        try {
            $response = $this->profilePhotos->detectFaces($externalUserId, $files);
        } catch (Throwable) {
            // Fail-open: infrastructure / transport errors must not hide TG photos.
            return $photos;
        }

        $results = $response['results'] ?? null;
        if (! is_array($results)) {
            return $photos;
        }

        /** @var array<int, array<string, mixed>> $byIndex */
        $byIndex = [];
        foreach ($results as $row) {
            if (! is_array($row) || ! array_key_exists('index', $row)) {
                continue;
            }
            $byIndex[(int) $row['index']] = $row;
        }

        $kept = [];
        foreach ($photos as $index => $photo) {
            $result = $byIndex[$index] ?? null;
            if ($result === null) {
                // Missing result row — fail-open for that slot.
                $kept[$index] = $photo;

                continue;
            }

            $faceDetected = (bool) ($result['face_detected'] ?? false);
            $hasSoftError = isset($result['error']) && is_string($result['error']) && $result['error'] !== '';

            // Hide only clean no-face; soft timeout/unavailable stay visible.
            if ($faceDetected || $hasSoftError) {
                $kept[$index] = $photo;
            }
        }

        return $kept;
    }

    /**
     * Imports the member's current Telegram profile photo as an onboarding photo,
     * sparing them a manual upload during the photo step. Gracefully degrades to
     * `imported: false` (no nested Core status — FE keeps WS store) when Telegram
     * has no photo to offer — the Mini App should fall back to gallery upload.
     */
    public function importTelegramPhoto(
        string $externalUserId,
        bool $isPrimary,
        string $locale,
        ?array $indices = null,
        array $uploadedFiles = [],
    ): array {
        // Multi-select and/or gallery uploads from the onboarding picker.
        if ($indices !== null || $uploadedFiles !== []) {
            return $this->importMixedPhotos(
                $externalUserId,
                $indices ?? [],
                $uploadedFiles,
                $isPrimary,
                $locale,
            );
        }

        // Legacy single-photo flow (also the local/mock path): import the member's
        // current Telegram profile photo as the primary.
        $photo = $this->photoProvider->fetch($externalUserId);

        if ($photo === null) {
            return ['imported' => false];
        }

        $response = $this->client->uploadPhoto(
            $externalUserId,
            $photo->contents,
            $photo->fileName,
            $photo->mimeType,
            $isPrimary,
            $locale,
        );

        return $this->normalizeResponse(array_merge(['imported' => true], $response));
    }

    /**
     * Imports selected Telegram photos and/or gallery uploads in one batch.
     * Telegram photos (ascending index = most-recent first) precede gallery files
     * so the primary photo stays the first selected Telegram shot when present.
     *
     * @param  list<int>  $indices
     * @param  list<UploadedFile>  $uploadedFiles
     * @return array<string, mixed>
     */
    private function importMixedPhotos(
        string $externalUserId,
        array $indices,
        array $uploadedFiles,
        bool $isPrimary,
        string $locale,
    ): array {
        $photos = $this->photoProvider->fetchMany(
            $externalUserId,
            $this->resolveTelegramPhotoLimit(),
        );

        // Keep the caller's ascending, de-duplicated selection so the first picked
        // photo (lowest index = most recent) is the one Core makes primary.
        $selected = [];
        foreach (array_values(array_unique($indices)) as $index) {
            if (isset($photos[$index])) {
                $selected[$index] = $photos[$index];
            }
        }
        ksort($selected);

        $files = [];
        foreach ($selected as $photo) {
            $files[] = [
                'contents' => $photo->contents,
                'fileName' => $photo->fileName,
                'mimeType' => $photo->mimeType,
            ];
        }

        foreach ($uploadedFiles as $uploadedFile) {
            if (! $uploadedFile instanceof UploadedFile || ! $uploadedFile->isValid()) {
                continue;
            }

            $realPath = $uploadedFile->getRealPath();
            $contents = ($realPath !== false && is_readable($realPath))
                ? fopen($realPath, 'r')
                : $uploadedFile->getContent();

            $files[] = [
                'contents' => $contents,
                'fileName' => $uploadedFile->getClientOriginalName() ?: 'photo.jpg',
                'mimeType' => $uploadedFile->getMimeType() ?: 'image/jpeg',
            ];
        }

        if ($files === []) {
            return ['imported' => false];
        }

        $response = $this->client->uploadPhotos($externalUserId, $files, $isPrimary, $locale);

        return $this->normalizeResponse(array_merge(['imported' => true], $response));
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    private function normalizeResponse(array $response): array
    {
        if (isset($response['status']) && is_array($response['status'])) {
            $response['status'] = $this->normalizeStatus($response['status']);
        }

        return $this->normalizeStatus($response);
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array<string, mixed>
     */
    private function normalizeStatus(array $status): array
    {
        if (! is_array($status['match_preview'] ?? null)) {
            return $status;
        }

        $matchPreview = $status['match_preview'];
        $candidates = $matchPreview['candidates'] ?? [];
        if (! is_array($candidates) || $candidates === []) {
            return $status;
        }

        $matchPreview['candidates'] = array_values(array_map(function ($candidate) {
            if (! is_array($candidate)) {
                return $candidate;
            }

            $candidate['primary_photo_url'] = $this->resolveCandidatePhotoUrl($candidate);

            return $candidate;
        }, $candidates));

        $status['match_preview'] = $matchPreview;

        return $status;
    }

    /**
     * Prefer the user's primary gallery photo; fall back to avatar when Core
     * sends avatar_url without a photos array.
     *
     * @param  array<string, mixed>  $candidate
     */
    private function resolveCandidatePhotoUrl(array $candidate): ?string
    {
        $primary = $this->mapper->resolvePrimaryPhotoUrlFromRecord($candidate);
        if (is_string($primary) && $primary !== '') {
            return $primary;
        }

        return $this->mapper->resolveAvatarUrlFromRecord($candidate);
    }

    /**
     * How many Telegram profile photos to download for the onboarding picker /
     * import — Platform config only (contract 5.0.0: do not call retired status HTTP).
     */
    private function resolveTelegramPhotoLimit(): int
    {
        $fallback = (int) config('nahsenas.max_profile_photos', 6);

        return max(1, min(self::ABSOLUTE_MAX_TELEGRAM_PHOTOS, $fallback));
    }
}
