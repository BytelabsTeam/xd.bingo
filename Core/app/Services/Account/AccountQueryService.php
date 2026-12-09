<?php

namespace App\Services\Account;

use App\Http\Resources\MemberResource;
use App\Models\User;
use App\Support\ReadModelPayloadNormalizer;

class AccountQueryService
{
    public function __construct(
        private readonly AccountMeResponseCache $cache,
    ) {}

    public function getMe(User $user): MemberResource|array
    {
        $cached = $this->cache->get((int) $user->id);
        if ($cached !== null) {
            return $cached;
        }

        $resource = new MemberResource(
            $user->load(['platforms'])
        );
        $payload = $resource->resolve();
        $this->cache->put((int) $user->id, $payload);

        return $resource;
    }

    /** @return array<string, mixed> */
    public function getMePayload(User $user): array
    {
        $result = $this->getMe($user);
        $payload = $result instanceof MemberResource ? $result->resolve() : $result;

        return ReadModelPayloadNormalizer::toPlainArray($payload);
    }
}
