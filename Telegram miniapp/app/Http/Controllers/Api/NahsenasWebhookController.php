<?php

namespace App\Http\Controllers\Api;

use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\Platform;
use App\Http\Controllers\Controller;
use App\Jobs\DeliverTelegramNotificationJob;
use App\Services\Webhook\WebhookEventStore;
use App\Services\Webhook\WebhookLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;
use ValueError;

class NahsenasWebhookController extends Controller
{
    public function __invoke(Request $request, WebhookEventStore $events, WebhookLogger $logger): JsonResponse
    {
        try {
            $payload = IntegrationWebhookPayload::fromArray($request->all());
        } catch (ValueError $exception) {
            $logger->warning('invalid_payload', [
                'reason' => $exception->getMessage(),
                'keys' => array_keys($request->all()),
            ]);

            return response()->json(['status' => 'invalid'], 422);
        } catch (Throwable $exception) {
            $logger->error('payload_parse_failed', $exception, [
                'keys' => array_keys($request->all()),
            ]);

            throw $exception;
        }

        $logger->received($payload->eventId, $payload->eventType->value, $payload->externalUserId);

        if (! $this->hasRequiredEnvelopeFields($payload)) {
            $logger->warning('invalid_payload', [
                'reason' => 'missing_required_fields',
                'event_id' => $payload->eventId,
                'external_user_id' => $payload->externalUserId,
                'occurred_at' => $payload->occurredAt,
            ]);

            return response()->json(['status' => 'invalid'], 422);
        }

        if ($payload->platform !== Platform::Telegram) {
            $logger->info('ignored_platform', [
                'event_id' => $payload->eventId,
                'platform' => $payload->platform->value,
            ]);

            return response()->json(['status' => 'ignored']);
        }

        if (! $events->recordIfNew($payload->eventId, $payload->eventType->value, $payload->externalUserId)) {
            $logger->info('duplicate', [
                'event_id' => $payload->eventId,
                'event_type' => $payload->eventType->value,
            ]);

            return response()->json(['status' => 'duplicate']);
        }

        try {
            DeliverTelegramNotificationJob::dispatchSync($payload->toArray());
        } catch (Throwable $exception) {
            $events->forget($payload->eventId);

            $logger->error('delivery_failed', $exception, [
                'event_id' => $payload->eventId,
                'event_type' => $payload->eventType->value,
                'external_user_id' => $payload->externalUserId,
            ]);

            return response()->json(['status' => 'error'], 500);
        }

        $logger->info('accepted', [
            'event_id' => $payload->eventId,
            'event_type' => $payload->eventType->value,
            'external_user_id' => $payload->externalUserId,
        ]);

        return response()->json(['status' => 'accepted']);
    }

    private function hasRequiredEnvelopeFields(IntegrationWebhookPayload $payload): bool
    {
        return $payload->eventId !== ''
            && $payload->externalUserId !== ''
            && $payload->occurredAt !== '';
    }
}
