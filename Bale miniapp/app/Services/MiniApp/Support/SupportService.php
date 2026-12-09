<?php

namespace App\Services\MiniApp\Support;

use App\Contracts\Core\SupportClientInterface;

class SupportService
{
    public function __construct(
        private readonly SupportClientInterface $support,
    ) {}

    public function session(string $externalUserId): array
    {
        return $this->support->resolveSession($externalUserId);
    }
}
