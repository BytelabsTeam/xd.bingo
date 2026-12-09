<?php

namespace App\Contracts\Matching;

use App\Models\RandomMatchQueueEntry;

interface RandomQueueEngineInterface
{
    public function enqueue(RandomMatchQueueEntry $entry): void;

    public function dequeue(int $userId): void;
}
