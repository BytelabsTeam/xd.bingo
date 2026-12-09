<?php

namespace App\DTO\Chat;

readonly class ShareProfileData
{
    public function __construct(
        public int $sessionId,
    ) {}
}
