<?php

namespace App\DTO\Settings;

readonly class UpdateMemberPreferencesData
{
    /** @param  array<string, mixed>  $preferences */
    public function __construct(
        public array $preferences,
    ) {}
}
