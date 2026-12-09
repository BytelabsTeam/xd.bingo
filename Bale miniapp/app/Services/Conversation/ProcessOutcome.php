<?php

namespace App\Services\Conversation;

/**
 * Result of processing one Telegram update through the orchestrator.
 */
enum ProcessOutcome: string
{
    case Processed = 'processed';
    case Duplicate = 'duplicate';
}
