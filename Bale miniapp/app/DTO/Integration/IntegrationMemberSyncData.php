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

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $payload = [];

        if ($this->profileSnapshot !== null) {
            $payload['profile_snapshot'] = $this->profileSnapshot;
        }

        if ($this->metadata !== null) {
            $payload['metadata'] = $this->metadata;
        }

        if ($this->referralCode !== null && $this->referralCode !== '') {
            $payload['referral_code'] = $this->referralCode;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $from
     */
    public static function fromTelegramUser(array $from, ?string $referralCode = null): self
    {
        $metadata = [];

        if (! empty($from['username'])) {
            $metadata['telegram_username'] = '@'.$from['username'];
        }

        if (! empty($from['language_code'])) {
            $metadata['language_code'] = $from['language_code'];
        }

        // display_name is intentionally omitted from profile_snapshot so Core
        // starts AI onboarding at base_data_display_name and lets the user
        // confirm or correct their name — rather than silently pre-filling it.
        return new self(
            profileSnapshot: null,
            metadata: $metadata !== [] ? $metadata : null,
            referralCode: $referralCode,
        );
    }
}
