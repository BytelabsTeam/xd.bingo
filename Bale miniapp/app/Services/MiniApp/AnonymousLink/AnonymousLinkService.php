<?php

namespace App\Services\MiniApp\AnonymousLink;

use App\Contracts\Core\AnonymousLinkClientInterface;
use App\Contracts\Core\ChatClientInterface;
use App\DTO\AnonymousLink\AnonymousLinkMessagePayload;
use Illuminate\Http\UploadedFile;

/**
 * Drives Core's anonymous-link contract (PLATFORM_INTEGRATION.md §16 / Appendix G)
 * on behalf of the Telegram Mini App.
 */
class AnonymousLinkService
{
    public function __construct(
        private readonly AnonymousLinkClientInterface $client,
        private readonly ChatClientInterface $chat,
    ) {}

    public function resolve(string $slug): array
    {
        return $this->client->anonymousLinkResolve($slug);
    }

    public function send(string $slug, AnonymousLinkMessagePayload $message, ?string $externalUserId = null): array
    {
        return $this->client->anonymousLinkSend(
            array_merge(['slug' => $slug], $message->toArray()),
            $externalUserId,
        );
    }

    public function myLink(string $externalUserId): array
    {
        return $this->client->anonymousLinkMyLink($externalUserId);
    }

    public function inbox(string $externalUserId): array
    {
        return $this->client->anonymousLinkInbox($externalUserId);
    }

    public function outbox(string $externalUserId): array
    {
        return $this->client->anonymousLinkOutbox($externalUserId);
    }

    public function thread(string $externalUserId, int $threadId): array
    {
        return $this->client->anonymousLinkThread($externalUserId, $threadId);
    }

    public function viewMessage(string $externalUserId, int $messageId): array
    {
        return $this->client->anonymousLinkViewMessage($externalUserId, $messageId);
    }

    public function like(string $externalUserId, int $messageId): array
    {
        return $this->client->anonymousLinkLike($externalUserId, $messageId);
    }

    public function reply(string $externalUserId, int $threadId, AnonymousLinkMessagePayload $message): array
    {
        return $this->client->anonymousLinkReply($externalUserId, $threadId, $message->toArray());
    }

    public function listBlocks(string $externalUserId): array
    {
        return $this->client->anonymousLinkBlocks($externalUserId);
    }

    public function block(string $externalUserId, string $senderKey): array
    {
        return $this->client->anonymousLinkBlock($externalUserId, $senderKey);
    }

    public function unblock(string $externalUserId, string $senderKey): void
    {
        $this->client->anonymousLinkUnblock($externalUserId, $senderKey);
    }

    public function uploadMedia(
        string $externalUserId,
        UploadedFile $file,
        ?string $mediaKind = null,
    ): array {
        if (! $file->isValid()) {
            throw new \InvalidArgumentException('فایل مدیا معتبر دریافت نشد.');
        }

        $realPath = $file->getRealPath();
        $contents = ($realPath !== false && is_readable($realPath))
            ? fopen($realPath, 'r')
            : $file->getContent();

        return $this->chat->uploadChatMedia(
            $externalUserId,
            $contents,
            $file->getClientOriginalName(),
            $file->getMimeType(),
            $mediaKind,
        );
    }
}
