<?php

namespace App\Services\MiniApp\Safety;

use App\Contracts\Core\SafetyClientInterface;
use App\Services\MiniApp\Support\LocalPaginator;
use App\Services\MiniApp\Support\MemberResponseMapper;

class BlockService
{
    public function __construct(
        private readonly SafetyClientInterface $safety,
        private readonly MemberResponseMapper $mapper,
        private readonly LocalPaginator $paginator,
    ) {}

    public function listBlocks(string $externalUserId, int $page, int $perPage): array
    {
        $response = $this->safety->safetyBlocks($externalUserId);
        $extracted = $this->paginator->paginateLocally($response, $page, $perPage);

        return $this->mapper->mapBlockedUsers($extracted['items'], $extracted['pagination']);
    }

    public function blockUser(string $externalUserId, int $userId): array
    {
        $this->safety->safetyBlock($externalUserId, $userId);

        return ['blocked' => true];
    }

    public function unblockUser(string $externalUserId, int $userId): array
    {
        $this->safety->safetyUnblock($externalUserId, $userId);

        return ['unblocked' => true];
    }
}
