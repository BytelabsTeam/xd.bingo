<?php

namespace App\DTO\Ai;

readonly class DesiredAppearanceExtractionResult
{
    /**
     * @param  array<string, int|list<int>|null>  $byGroup
     */
    public function __construct(
        public array $byGroup = [],
    ) {}
}
