<?php

namespace App\Services\MiniApp\Profile;

use App\Contracts\Core\ProfilePhotoClientInterface;
use App\Services\MiniApp\Support\MemberResponseMapper;
use Illuminate\Http\UploadedFile;

class ProfilePhotoService
{
    public function __construct(
        private readonly ProfilePhotoClientInterface $profilePhotos,
        private readonly MemberResponseMapper $mapper,
    ) {}

    public function listProfilePhotos(string $externalUserId): array
    {
        $response = $this->profilePhotos->listPhotos($externalUserId);

        return $this->mapper->mapPhotoGalleryResponse($response);
    }

    /**
     * @param  list<UploadedFile>  $photos
     */
    public function uploadProfilePhotos(string $externalUserId, array $photos, bool $isPrimary = false): array
    {
        $files = [];
        foreach ($photos as $photo) {
            if (! $photo->isValid()) {
                throw new \InvalidArgumentException('فایل تصویر معتبر دریافت نشد.');
            }

            $realPath = $photo->getRealPath();
            $contents = ($realPath !== false && is_readable($realPath))
                ? fopen($realPath, 'r')
                : $photo->getContent();

            $files[] = [
                'contents' => $contents,
                'fileName' => $photo->getClientOriginalName() ?: 'photo.jpg',
                'mimeType' => $photo->getMimeType() ?: null,
            ];
        }

        $response = $this->profilePhotos->uploadPhotos($externalUserId, $files, $isPrimary);

        return $this->mapper->mapPhotoGalleryResponse($response);
    }

    /**
     * @param  array{contents: mixed, fileName: string, mimeType?: string|null}  $file
     */
    public function uploadPrimaryProfilePhoto(string $externalUserId, array $file): array
    {
        $response = $this->profilePhotos->uploadPrimaryPhoto($externalUserId, $file);

        return $this->mapper->mapPhotoGalleryResponse($response);
    }

    public function deleteProfilePhoto(string $externalUserId, int $photoId): array
    {
        $response = $this->profilePhotos->deletePhoto($externalUserId, $photoId);

        return $this->mapper->mapPhotoGalleryResponse($response);
    }

    public function setProfilePrimaryPhoto(string $externalUserId, int $photoId): array
    {
        $response = $this->profilePhotos->setPrimaryPhoto($externalUserId, $photoId);

        return $this->mapper->mapPhotoGalleryResponse($response);
    }

    /**
     * @param  list<int>  $order
     */
    public function reorderProfilePhotos(string $externalUserId, array $order): array
    {
        $response = $this->profilePhotos->reorderPhotos($externalUserId, $order);

        return $this->mapper->mapPhotoGalleryResponse($response);
    }
}
