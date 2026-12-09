<?php

namespace App\Contracts\Core;

interface MemberRpcClientInterface
{
    /**
     * Invoke a retired member product path over Core WS `client-member-rpc`.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function call(
        string $externalUserId,
        string $method,
        string $path,
        array $params = [],
    ): array;
}
