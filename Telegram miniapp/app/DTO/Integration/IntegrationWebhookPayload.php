<?php

namespace App\DTO\Integration;

use App\Enums\MemberEventType;
use App\Enums\Platform;

readonly class IntegrationWebhookPayload
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public string $eventId,
        public MemberEventType $eventType,
        public Platform $platform,
        public string $externalUserId,
        public string $occurredAt,
        public array $data,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            eventId: (string) ($payload['event_id'] ?? ''),
            eventType: MemberEventType::from((string) ($payload['event_type'] ?? '')),
            platform: Platform::from((string) ($payload['platform'] ?? '')),
            externalUserId: (string) ($payload['external_user_id'] ?? ''),
            occurredAt: (string) ($payload['occurred_at'] ?? ''),
            data: is_array($payload['data'] ?? null) ? $payload['data'] : [],
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'event_id' => $this->eventId,
            'event_type' => $this->eventType->value,
            'platform' => $this->platform->value,
            'external_user_id' => $this->externalUserId,
            'occurred_at' => $this->occurredAt,
            'data' => $this->data,
        ];
    }
}
