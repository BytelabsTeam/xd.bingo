<?php

namespace Tests\Concerns;

use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\ConversationState;
use App\Models\TelegramConversation;
use App\Services\Conversation\ConversationOrchestrator;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

trait IntegrationTestHelpers
{
    protected const TELEGRAM_SECRET_HEADER = 'X-Telegram-Bot-Api-Secret-Token';

    protected function fakeHttpDefaults(): void
    {
        Http::fake([
            'https://core.test/*' => Http::response(['id' => 1, 'wallet' => ['balance' => 50]], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function nahsenasWebhookPayload(string $eventType, array $data = [], array $overrides = []): array
    {
        return array_merge([
            'event_id' => '550e8400-e29b-41d4-a716-446655440000',
            'event_type' => $eventType,
            'platform' => 'Telegram',
            'external_user_id' => '12345',
            'occurred_at' => '2026-06-03T12:00:00+00:00',
            'data' => $data,
        ], $overrides);
    }

    /** @param  array<string, mixed>  $payload */
    protected function postTelegramWebhook(array $payload, ?string $secret = 'test-webhook-secret'): TestResponse
    {
        $headers = $secret !== null ? [self::TELEGRAM_SECRET_HEADER => $secret] : [];

        return $this->withHeaders($headers)->postJson('/telegram/webhook', $payload);
    }

    /** @param  array<string, mixed>  $payload */
    protected function postNahsenasWebhook(array $payload): TestResponse
    {
        return $this->postJson('/webhook', $payload);
    }

    protected function assertConversationState(
        string $externalUserId,
        ConversationState $state,
        ?array $contextSubset = null,
    ): TelegramConversation {
        $conversation = TelegramConversation::query()
            ->where('external_user_id', $externalUserId)
            ->first();

        $this->assertNotNull($conversation, "No conversation for {$externalUserId}");
        $this->assertSame($state->value, $conversation->state);

        if ($contextSubset !== null) {
            foreach ($contextSubset as $key => $value) {
                $this->assertSame($value, $conversation->context[$key] ?? null, "Context key {$key}");
            }
        }

        return $conversation;
    }

    /** @param  array<string, mixed>  $context */
    protected function seedConversation(
        string $externalUserId,
        ConversationState $state,
        array $context = [],
        ?int $coreUserId = null,
        ?int $lastUpdateId = null,
    ): TelegramConversation {
        return TelegramConversation::query()->create([
            'external_user_id' => $externalUserId,
            'state' => $state->value,
            'context' => $context,
            'core_user_id' => $coreUserId,
            'last_update_id' => $lastUpdateId,
        ]);
    }

    protected function processUpdate(TelegramUpdateData $update): void
    {
        app(ConversationOrchestrator::class)->process($update);
    }

    protected function telegramCallbackUpdateData(
        int $updateId,
        string $userId,
        string $data,
        string $callbackId = 'cb-1',
    ): TelegramUpdateData {
        return new TelegramUpdateData(
            updateId: $updateId,
            type: 'callback_query',
            externalUserId: $userId,
            text: null,
            callbackQueryId: $callbackId,
            callbackData: $data,
            messageId: 2,
            replyToMessageId: null,
            startPayload: null,
            hasUnsupportedMedia: false,
            raw: [],
            from: ['id' => (int) $userId, 'first_name' => 'Ali'],
            chat: ['id' => (int) $userId, 'type' => 'private'],
        );
    }

    protected function telegramMessageUpdateData(
        int $updateId,
        string $userId,
        ?string $text,
        ?string $startPayload = null,
        bool $hasUnsupportedMedia = false,
        ?int $replyToMessageId = null,
        ?string $photoFileId = null,
        ?string $caption = null,
        ?string $mediaFileId = null,
        ?\App\Enums\MediaKind $mediaKind = null,
    ): TelegramUpdateData {
        return new TelegramUpdateData(
            updateId: $updateId,
            type: 'message',
            externalUserId: $userId,
            text: $text,
            callbackQueryId: null,
            callbackData: null,
            messageId: 1,
            replyToMessageId: $replyToMessageId,
            startPayload: $startPayload,
            hasUnsupportedMedia: $hasUnsupportedMedia,
            raw: [],
            from: ['id' => (int) $userId, 'first_name' => 'Ali', 'language_code' => 'fa', 'username' => 'ali'],
            chat: ['id' => (int) $userId, 'type' => 'private'],
            photoFileId: $photoFileId,
            caption: $caption,
            mediaFileId: $mediaFileId ?? $photoFileId,
            mediaKind: $mediaKind ?? ($photoFileId !== null ? \App\Enums\MediaKind::Image : null),
        );
    }

    protected function assertTelegramApiCalled(string $methodFragment): void
    {
        Http::assertSent(
            fn ($request) => str_contains($request->url(), 'api.telegram.test')
                && str_contains($request->url(), $methodFragment),
        );
    }

    protected function assertCorePathCalled(string $path, ?string $method = null): void
    {
        Http::assertSent(function ($request) use ($path, $method) {
            if (! str_contains($request->url(), $path)) {
                return false;
            }

            return $method === null || $request->method() === $method;
        });
    }

    protected function countHttpCallsTo(string $hostFragment): int
    {
        return collect(Http::recorded())->filter(
            fn ($pair) => str_contains($pair[0]->url(), $hostFragment),
        )->count();
    }
}
