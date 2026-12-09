<?php

namespace App\Contracts\Core;

interface ProfilePhotoClientInterface
{
    /**
     * @return array<string, mixed> { photos: UserProfilePhoto[] }
     */
    public function listPhotos(string $externalUserId): array;

    /**
     * @param  list<array{contents: mixed, fileName: string, mimeType?: string|null}>  $files
     * @return array<string, mixed> { photos: UserProfilePhoto[] }
     */
    public function uploadPhotos(string $externalUserId, array $files, bool $isPrimary = false): array;

    /**
     * Non-persisting MediaPipe face check (contract 5.28.0).
     *
     * @param  list<array{contents: mixed, fileName: string, mimeType?: string|null}>  $files
     * @return array<string, mixed> { results: list<{index: int, face_detected: bool, error?: string}> }
     */
    public function detectFaces(string $externalUserId, array $files): array;

    /**
     * Create or replace the primary gallery photo (contract 7.3.0).
     *
     * @param  array{contents: mixed, fileName: string, mimeType?: string|null}  $file
     * @return array<string, mixed> { photo, photos, max_photos, primary_face_ready }
     */
    public function uploadPrimaryPhoto(string $externalUserId, array $file): array;

    /**
     * @return array<string, mixed> { photos: UserProfilePhoto[] }
     */
    public function deletePhoto(string $externalUserId, int $photoId): array;

    /**
     * @return array<string, mixed> { photos: UserProfilePhoto[] }
     */
    public function setPrimaryPhoto(string $externalUserId, int $photoId): array;

    /**
     * @param  list<int>  $order
     * @return array<string, mixed> { photos: UserProfilePhoto[] }
     */
    public function reorderPhotos(string $externalUserId, array $order): array;
}
