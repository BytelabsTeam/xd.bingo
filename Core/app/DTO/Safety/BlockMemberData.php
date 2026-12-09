<?php

namespace App\DTO\Safety;

use App\Enums\BlockScope;

readonly class BlockMemberData
{
    public function __construct(
        public int $blockedUserId,
        public BlockScope $scope = BlockScope::Global,
    ) {}
}
