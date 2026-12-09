<?php

namespace App\DTO\Integration;

use App\Enums\IntegrationDeliveryStatus;

readonly class IntegrationDeliveryResult
{
    public function __construct(
        public IntegrationDeliveryStatus $status,
    ) {}

    public static function delivered(): self
    {
        return new self(IntegrationDeliveryStatus::Delivered);
    }

    public static function queued(): self
    {
        return new self(IntegrationDeliveryStatus::Queued);
    }

    public static function queuedForRetry(): self
    {
        return new self(IntegrationDeliveryStatus::QueuedForRetry);
    }

    public static function skipped(): self
    {
        return new self(IntegrationDeliveryStatus::Skipped);
    }

    public function isQueuedForRetry(): bool
    {
        return $this->status === IntegrationDeliveryStatus::QueuedForRetry;
    }

    public function mergeWorst(self $other): self
    {
        if ($this->status === IntegrationDeliveryStatus::QueuedForRetry
            || $other->status === IntegrationDeliveryStatus::QueuedForRetry) {
            return self::queuedForRetry();
        }

        if ($this->status === IntegrationDeliveryStatus::Delivered
            || $other->status === IntegrationDeliveryStatus::Delivered) {
            return self::delivered();
        }

        if ($this->status === IntegrationDeliveryStatus::Queued
            || $other->status === IntegrationDeliveryStatus::Queued) {
            return self::queued();
        }

        return self::skipped();
    }
}
