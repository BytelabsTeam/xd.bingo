<?php

namespace App\Contracts\Webhook;

use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;

interface MemberEventHandlerInterface
{
    public function supports(MemberEventType $eventType): bool;

    public function deliver(IntegrationWebhookPayload $payload): void;
}
