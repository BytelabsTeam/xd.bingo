<?php

namespace App\Services\MiniApp\Chat;

use App\Contracts\Core\ChatClientInterface;
use App\Services\MiniApp\Support\MemberResponseMapper;
use App\Services\MiniApp\Support\SafelyResolves;

class ChatSessionService
{
    use SafelyResolves;

    public function __construct(
        private readonly ChatClientInterface $chat,
        private readonly MemberResponseMapper $mapper,
    ) {}

    public function chatSessions(string $externalUserId, int $page, int $perPage): array
    {
        $response = $this->safe(
            fn () => $this->chat->chatSessions($externalUserId, $page, $perPage),
            ['data' => []],
        );
        $extracted = $this->mapper->extractPaginatedList($response);

        return $this->mapper->mapChatSessionList($extracted['items'], $extracted['pagination']);
    }

    public function pinChatSession(string $externalUserId, int $sessionId): array
    {
        $response = $this->chat->pinSession($externalUserId, $sessionId);

        return [
            'session' => $this->mapper->mapChatSession($response),
        ];
    }

    public function unpinChatSession(string $externalUserId, int $sessionId): array
    {
        $this->chat->unpinSession($externalUserId, $sessionId);

        return ['unpinned' => true];
    }
}
