<?php

namespace App\DTO\Ai;

readonly class ProfileTextSynthesisResult
{
    public function __construct(
        public ?string $text = null,
    ) {}
}
