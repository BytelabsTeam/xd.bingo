<?php

namespace Tests\Concerns;

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

trait InteractsWithChatMessages
{
    protected function chatClientMessageId(?string $id = null): string
    {
        return $id ?? (string) Str::uuid();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function withChatClientMessageId(array $payload, ?string $id = null): array
    {
        if (! isset($payload['client_message_id'])) {
            $payload['client_message_id'] = $this->chatClientMessageId($id);
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    protected function postChatMessage(array $payload, array $headers = []): TestResponse
    {
        return $this->postJson(
            '/api/chat/messages',
            $this->withChatClientMessageId($payload),
            $headers,
        );
    }

    protected function assertChatMessageAccepted(
        TestResponse $response,
        ?string $clientMessageId = null,
        ?int $sessionId = null,
    ): TestResponse {
        $response->assertAccepted();
        $response->assertJsonPath('status', 'accepted');

        if ($clientMessageId !== null) {
            $response->assertJsonPath('client_message_id', $clientMessageId);
        }

        if ($sessionId !== null) {
            $response->assertJsonPath('session_id', $sessionId);
        }

        return $response;
    }
}
