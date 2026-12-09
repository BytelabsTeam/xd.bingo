<?php

namespace App\DTO\DirectRequest;

readonly class SendDirectRequestData
{
    public function __construct(
        public int $targetUserId,
    ) {}
}
