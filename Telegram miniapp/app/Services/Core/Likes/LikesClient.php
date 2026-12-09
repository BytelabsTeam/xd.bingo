<?php

namespace App\Services\Core\Likes;

use App\Contracts\Core\CoreHttpClientInterface;
use App\Contracts\Core\LikesClientInterface;

class LikesClient implements LikesClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function sendLike(string $externalUserId, int $userId): array
    {
        return $this->http->memberRequest('POST', '/api/likes', $externalUserId, [
            'user_id' => $userId,
        ]);
    }
}
