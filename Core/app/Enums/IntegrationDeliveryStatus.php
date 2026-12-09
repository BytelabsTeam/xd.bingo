<?php

namespace App\Enums;

enum IntegrationDeliveryStatus: string
{
    case Delivered = 'delivered';
    case Queued = 'queued';
    case QueuedForRetry = 'queued_for_retry';
    case Skipped = 'skipped';
}
