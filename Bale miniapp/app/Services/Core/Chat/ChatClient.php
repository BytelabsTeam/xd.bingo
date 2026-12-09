<?php

namespace App\Services\Core\Chat;

use App\Contracts\Core\ChatClientInterface;
use App\Contracts\Core\CoreHttpClientInterface;
use App\Exceptions\CoreApiException;
use App\Services\Core\Transport\CoreProxy;
use App\Support\NahsenasCoreUrl;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class ChatClient implements ChatClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function chatActive(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/chat/active', $externalUserId);
    }

    public function chatSessions(string $externalUserId, int $page = 1, int $perPage = 30): array
    {
        return $this->http->memberRequest('GET', '/api/chat/sessions', $externalUserId, query: [
            'page' => $page,
            'per_page' => $perPage,
        ]);
    }

    public function chatSession(string $externalUserId, int $sessionId): array
    {
        return $this->http->memberRequest('GET', "/api/chat/sessions/{$sessionId}", $externalUserId);
    }

    public function sendChatMessage(string $externalUserId, array $payload): array
    {
        return $this->http->memberRequest('POST', '/api/chat/messages', $externalUserId, $payload);
    }

    public function sendDirectChatMessage(string $externalUserId, array $payload): array
    {
        return $this->http->memberRequest('POST', '/api/direct-chat/messages', $externalUserId, $payload);
    }

    public function listChatMessages(string $externalUserId, array $query): array
    {
        return $this->http->memberRequest('GET', '/api/chat/messages', $externalUserId, query: $query);
    }

    public function openMediaView(string $externalUserId, int $messageId): array
    {
        return $this->http->memberRequest(
            'POST',
            "/api/chat/messages/{$messageId}/media-view/open",
            $externalUserId,
        );
    }

    public function closeMediaView(string $externalUserId, int $messageId, ?int $elapsedMs = null): array
    {
        return $this->http->memberRequest(
            'POST',
            "/api/chat/messages/{$messageId}/media-view/close",
            $externalUserId,
            $elapsedMs !== null ? ['elapsed_ms' => $elapsedMs] : null,
        );
    }

    public function markSessionRead(string $externalUserId, int $sessionId, int $lastReadMessageId): array
    {
        return $this->http->memberRequest('POST', "/api/chat/sessions/{$sessionId}/read", $externalUserId, [
            'last_read_message_id' => $lastReadMessageId,
        ]);
    }

    public function pinSession(string $externalUserId, int $sessionId): array
    {
        return $this->http->memberRequest('POST', "/api/chat/sessions/{$sessionId}/pin", $externalUserId);
    }

    public function unpinSession(string $externalUserId, int $sessionId): void
    {
        $this->http->memberRequest('DELETE', "/api/chat/sessions/{$sessionId}/pin", $externalUserId);
    }

    public function setMessageReaction(string $externalUserId, int $messageId, string $emoji): array
    {
        return $this->http->memberRequest('PUT', "/api/chat/messages/{$messageId}/reactions", $externalUserId, [
            'emoji' => $emoji,
        ]);
    }

    public function removeMessageReaction(string $externalUserId, int $messageId): void
    {
        $this->http->memberRequest('DELETE', "/api/chat/messages/{$messageId}/reactions", $externalUserId);
    }

    public function shareProfile(string $externalUserId, int $sessionId): array
    {
        return $this->http->memberRequest('POST', '/api/chat/share-profile', $externalUserId, [
            'session_id' => $sessionId,
        ]);
    }

    public function uploadChatMedia(
        string $externalUserId,
        mixed $fileContents,
        string $fileName,
        ?string $mimeType = null,
        ?string $mediaKind = null,
    ): array {
        $fields = [];

        if ($mediaKind !== null && $mediaKind !== '') {
            $fields['media_kind'] = $mediaKind;
        }

        return $this->http->memberMultipartRequest(
            'POST',
            '/api/chat/media',
            $externalUserId,
            'file',
            $fileContents,
            $fileName,
            $fields,
            [],
            $mimeType,
        );
    }

    public function resolveChatMediaUrl(string $externalUserId, string $mediaRef): array
    {
        $encodedRef = $this->encodeMediaRef($mediaRef);

        $response = $this->mediaClient($externalUserId)
            ->withoutRedirecting()
            ->get("/api/chat/media/{$encodedRef}");

        if ($response->status() >= 300 && $response->status() < 400) {
            $location = $response->header('Location');

            return $location !== null && $location !== ''
                ? ['media_url' => $location]
                : ['encoded_ref' => $encodedRef];
        }

        if ($response->successful()) {
            return ['encoded_ref' => $encodedRef];
        }

        $message = 'Could not resolve chat media URL';

        throw new CoreApiException($message, $response->status());
    }

    public function resolveChatMediaUrls(string $externalUserId, int $sessionId, array $mediaRefs): array
    {
        return $this->http->memberRequest('POST', '/api/chat/media/urls', $externalUserId, [
            'session_id' => $sessionId,
            'media_refs' => array_values($mediaRefs),
        ]);
    }

    public function suggestChatReply(string $externalUserId, int $sessionId): array
    {
        return $this->http->memberRequest(
            'POST',
            "/api/chat/sessions/{$sessionId}/ai/suggest-reply",
            $externalUserId,
        );
    }

    public function streamChatMedia(string $externalUserId, string $encodedRef): Response
    {
        return $this->mediaClient($externalUserId)
            ->withOptions(['stream' => true])
            ->get("/api/chat/media/{$encodedRef}");
    }

    private function encodeMediaRef(string $mediaRef): string
    {
        return rtrim(strtr(base64_encode($mediaRef), '+/', '-_'), '=');
    }

    private function mediaClient(string $externalUserId): PendingRequest
    {
        $headers = [
            'Accept' => '*/*',
        ];

        $secret = config('nahsenas.integration_secret');

        if ($secret) {
            $headers['Authorization'] = 'Bearer '.$secret;
        }

        $headers['X-Acting-External-User-Id'] = $externalUserId;

        $contractVersion = config('nahsenas.contract_version');

        if ($contractVersion) {
            $headers['X-Contract-Version'] = (string) $contractVersion;
        }

        return CoreProxy::apply(
            Http::baseUrl(NahsenasCoreUrl::s2sBaseUrl())
                ->timeout((int) config('nahsenas.http_timeout', 30))
                ->withHeaders($headers)
        );
    }
}
