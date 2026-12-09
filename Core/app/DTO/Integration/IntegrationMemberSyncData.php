<?php

namespace App\DTO\Integration;

readonly class IntegrationMemberSyncData
{
    /**
     * @param  array<string, mixed>|null  $profileSnapshot
     * @param  array<string, mixed>|null  $metadata
     */
    public function __construct(
        public ?array $profileSnapshot = null,
        public ?array $metadata = null,
        public ?string $referralCode = null,
    ) {}

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public static function fromArray(?array $payload): ?self
    {
        if ($payload === null || $payload === []) {
            return null;
        }

        $referralCode = isset($payload['referral_code']) && is_string($payload['referral_code'])
            ? $payload['referral_code']
            : null;

        $profileSnapshot = isset($payload['profile_snapshot']) && is_array($payload['profile_snapshot'])
            ? $payload['profile_snapshot']
            : null;

        $metadata = isset($payload['metadata']) && is_array($payload['metadata'])
            ? $payload['metadata']
            : null;

        if ($profileSnapshot === null && $metadata === null && $referralCode === null) {
            return null;
        }

        return new self(
            profileSnapshot: $profileSnapshot,
            metadata: $metadata,
            referralCode: $referralCode,
        );
    }
}
