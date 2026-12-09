<?php

namespace App\DTO\Conversation;

readonly class ConversationContext
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public array $data = [],
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function with(string $key, mixed $value): self
    {
        $data = $this->data;
        $data[$key] = $value;

        return new self($data);
    }

    public function without(string $key): self
    {
        $data = $this->data;
        unset($data[$key]);

        return new self($data);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->data;
    }

    public static function fromArray(?array $data): self
    {
        return new self($data ?? []);
    }
}
