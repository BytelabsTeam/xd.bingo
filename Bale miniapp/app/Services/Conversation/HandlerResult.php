<?php

namespace App\Services\Conversation;

readonly class HandlerResult
{
    /**
     * @param  list<array<string, mixed>>  $outboundMessages
     * @param  array<string, mixed>|null  $callbackResponse
     */
    public function __construct(
        public array $outboundMessages = [],
        public bool $answeredCallback = false,
        public ?array $callbackResponse = null,
    ) {}
}
