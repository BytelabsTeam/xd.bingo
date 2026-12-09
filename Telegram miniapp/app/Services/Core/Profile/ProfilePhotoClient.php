<?php

namespace App\Services\Core\Profile;

use App\Contracts\Core\CoreHttpClientInterface;
use App\Contracts\Core\ProfilePhotoClientInterface;

class ProfilePhotoClient implements ProfilePhotoClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function listPhotos(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/profile/photos', $externalUserId);
    }

    public function uploadPhotos(string $externalUserId, array $files, bool $isPrimary = false): array
    {
        return $this->http->memberMultipartFilesRequest(
            'POST',
            '/api/profile/photos',
            $externalUserId,
            'photos[]',
            $files,
            $isPrimary ? ['is_primary' => '1'] : [],
        );
    }

    public function detectFaces(string $externalUserId, array $files): array
    {
        return $this->http->memberMultipartFilesRequest(
            'POST',
            '/api/profile/photos/detect-faces',
            $externalUserId,
            'photos[]',
            $files,
        );
    }

    public function uploadPrimaryPhoto(string $externalUserId, array $file): array
    {
        return $this->http->memberMultipartRequest(
            'POST',
            '/api/profile/photos/primary',
            $externalUserId,
            'photo',
            $file['contents'],
            $file['fileName'],
            [],
            [],
            $file['mimeType'] ?? null,
        );
    }

    public function deletePhoto(string $externalUserId, int $photoId): array
    {
        return $this->http->memberRequest(
            'DELETE',
            "/api/profile/photos/{$photoId}",
            $externalUserId,
        );
    }

    public function setPrimaryPhoto(string $externalUserId, int $photoId): array
    {
        return $this->http->memberRequest(
            'POST',
            "/api/profile/photos/{$photoId}/primary",
            $externalUserId,
        );
    }

    public function reorderPhotos(string $externalUserId, array $order): array
    {
        return $this->http->memberRequest(
            'PUT',
            '/api/profile/photos/reorder',
            $externalUserId,
            ['order' => array_values($order)],
        );
    }
}
