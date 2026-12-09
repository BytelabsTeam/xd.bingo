<?php

namespace App\Support;

use App\Services\MiniApp\Support\MemberResponseMapper;

class ProfileSummaryFormatter
{
    public function __construct(
        private readonly MemberResponseMapper $mapper,
    ) {}

    /**
     * @param  array<string, mixed>  $profile
     */
    public function format(array $profile, ?int $fallbackUserId = null): string
    {
        return $this->mapper->formatTelegramPublicSummary($profile, $fallbackUserId);
    }
}
