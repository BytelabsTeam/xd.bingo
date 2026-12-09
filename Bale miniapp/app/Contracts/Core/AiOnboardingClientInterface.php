<?php

namespace App\Contracts\Core;

/**
 * Platform→Core onboarding surface after contract 5.0.0: multipart photo upload only.
 * JSON onboarding (status/start/messages/…) runs in the Mini App via WS client-member-rpc.
 */
interface AiOnboardingClientInterface
{
    /**
     * @return array<string, mixed> { photo: UserProfilePhoto, status: AiOnboardingStatus }
     */
    public function uploadPhoto(
        string $externalUserId,
        mixed $fileContents,
        string $fileName,
        ?string $mimeType,
        bool $isPrimary,
        string $locale,
    ): array;

    /**
     * Upload several photos in a single request via the `photos[]` multipart field
     * (PLATFORM_INTEGRATION.md §2.1). The first accepted photo becomes primary when
     * $isPrimary is true.
     *
     * @param  list<array{contents: mixed, fileName: string, mimeType?: string|null}>  $files
     * @return array<string, mixed> { photos: UserProfilePhoto[], rejected: array, status: AiOnboardingStatus }
     */
    public function uploadPhotos(
        string $externalUserId,
        array $files,
        bool $isPrimary,
        string $locale,
    ): array;
}
