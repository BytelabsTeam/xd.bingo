<?php

namespace App\Listeners;

use App\Services\Presence\UserPresenceService;
use Illuminate\Support\Facades\Log;
use Laravel\Reverb\Events\ConnectionPruned;
use Throwable;

class HandleReverbConnectionPruned
{
    public function __construct(
        private readonly UserPresenceService $presence,
    ) {}

    public function handle(ConnectionPruned $event): void
    {
        try {
            $this->presence->handleSocketDisconnected((string) $event->connection->id());
        } catch (Throwable $e) {
            Log::warning('realtime.connection_pruned.presence_failed', [
                'message' => $e->getMessage(),
            ]);
        }
    }
}
