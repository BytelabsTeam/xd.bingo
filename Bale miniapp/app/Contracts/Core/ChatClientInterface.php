<?php

namespace App\Contracts\Core;

interface ChatClientInterface
{
    public function chatActive(string $externalUserId): array;

    public function chatSessions(string $externalUserId, int $page = 1, int $perPage = 30): array;

    public function chatSession(string $externalUserId, int $sessionId): array;

    public function sendChatMessage(string $externalUserId, array $payload): array;

    /**
     * Instant direct message — find-or-create a DirectChat session with a target member.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function sendDirectChatMessage(string $externalUserId, array $payload): array;

    public function listChatMessages(string $externalUserId, array $query): array;

    /** Open a view-once / timed media asset (countdown starts). */
    public function openMediaView(string $externalUserId, int $messageId): array;

    /** Close a view-once / timed media asset. */
    public function closeMediaView(string $externalUserId, int $messageId, ?int $elapsedMs = null): array;

    public function markSessionRead(string $externalUserId, int $sessionId, int $lastReadMessageId): array;

    public function pinSession(string $externalUserId, int $sessionId): array;

    public function unpinSession(string $externalUserId, int $sessionId): void;

    public function setMessageReaction(string $externalUserId, int $messageId, string $emoji): array;

    public function removeMessageReaction(string $externalUserId, int $messageId): void;

    public function shareProfile(string $externalUserId, int $sessionId): array;

    public function uploadChatMedia(
        string $externalUserId,
        mixed $fileContents,
        string $fileName,
        ?string $mimeType = null,
        ?string $mediaKind = null,
    ): array;

    /**
     * Resolve a signed media URL for a lean list row (v2.1) that omits inline media_url.
     *
     * @return array{media_url?: string|null, encoded_ref?: string}
     */
    public function resolveChatMediaUrl(string $externalUserId, string $mediaRef): array;

    /**
     * Batch-resolve signed media_url + thumbnail_url for lean list rows (contract 2.12.1).
     *
     * @param  list<string>  $mediaRefs
     * @return array<string, mixed>
     */
    public function resolveChatMediaUrls(string $externalUserId, int $sessionId, array $mediaRefs): array;

    /**
     * AI chat reply suggestion for an active session.
     *
     * @return array<string, mixed>
     */
    public function suggestChatReply(string $externalUserId, int $sessionId): array;

    public function streamChatMedia(string $externalUserId, string $encodedRef): \Illuminate\Http\Client\Response;
}
