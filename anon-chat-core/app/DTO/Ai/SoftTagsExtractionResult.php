<?php

namespace App\DTO\Ai;

readonly class SoftTagsExtractionResult
{
    /**
     * @param  list<int>  $tagIds
     */
    public function __construct(
        public array $tagIds = [],
    ) {}
}
