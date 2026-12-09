<?php

namespace App\Services\Core\AiOnboarding;

use App\Contracts\Core\AiOnboardingClientInterface;
use App\Contracts\Core\CoreHttpClientInterface;
use App\Support\AiOnboardingLocale;

/**
 * Allowlisted multipart uploads only (contract 5.0.0). Retired JSON paths are WS RPC in the Mini App.
 */
class AiOnboardingClient implements AiOnboardingClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function uploadPhoto(
        string $externalUserId,
        mixed $fileContents,
        string $fileName,
        ?string $mimeType,
        bool $isPrimary,
        string $locale,
    ): array {
        return $this->http->memberMultipartRequest(
            'POST',
            '/api/ai-onboarding/photos',
            $externalUserId,
            'photo',
            $fileContents,
            $fileName,
            $isPrimary ? ['is_primary' => '1'] : [],
            $this->languageHeader($locale),
            $mimeType,
        );
    }

    public function uploadPhotos(
        string $externalUserId,
        array $files,
        bool $isPrimary,
        string $locale,
    ): array {
        return $this->http->memberMultipartFilesRequest(
            'POST',
            '/api/ai-onboarding/photos',
            $externalUserId,
            'photos[]',
            $files,
            $isPrimary ? ['is_primary' => '1'] : [],
            $this->languageHeader($locale),
        );
    }

    /** @return array<string, string> */
    private function languageHeader(string $locale): array
    {
        return ['Accept-Language' => AiOnboardingLocale::normalize($locale)];
    }
}
