<?php

namespace App\Listeners;

use App\Services\Realtime\RealtimeClientEventHandler;
use App\Services\Realtime\ReverbClientEventScope;
use Illuminate\Support\Facades\Log;
use Laravel\Reverb\Events\MessageReceived;
use Throwable;

class HandleReverbClientEvent
{
    public function __construct(
        private readonly RealtimeClientEventHandler $handler,
    ) {}

    public function handle(MessageReceived $event): void
    {
        try {
            ReverbClientEventScope::run(
                fn () => $this->handler->handle($event->connection, $event->message),
            );
        } catch (Throwable $e) {
            Log::warning('realtime.client_event.handler_failed', [
                'connection_id' => $event->connection->id(),
                'message' => $e->getMessage(),
            ]);
        }
    }
}
