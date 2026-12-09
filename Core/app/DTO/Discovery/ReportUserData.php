<?php

namespace App\DTO\Discovery;

readonly class ReportUserData
{
    public function __construct(
        public int $reportedUserId,
        public ?string $reason = null,
    ) {}
}
