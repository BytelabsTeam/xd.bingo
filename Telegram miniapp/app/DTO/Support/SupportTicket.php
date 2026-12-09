<?php

namespace App\DTO\Support;

/**
 * An in-flight support ticket. Persisted only in the cache (no database), so it
 * carries everything needed to (a) route an admin reply back to the user and
 * (b) update every admin's copy of the ticket once it is answered.
 */
readonly class SupportTicket
{
    /**
     * @param  list<array{chat_id: int|string, message_id: int}>  $adminMessages
     */
    public function __construct(
        public string $id,
        public string $userExternalId,
        public string $userName,
        public string $message,
        public string $adminText,
        public array $adminMessages = [],
        public bool $resolved = false,
        public ?string $resolvedBy = null,
        public ?int $sessionId = null,
    ) {}

    /**
     * @param  list<array{chat_id: int|string, message_id: int}>  $adminMessages
     */
    public function withAdminMessages(array $adminMessages): self
    {
        return new self(
            $this->id,
            $this->userExternalId,
            $this->userName,
            $this->message,
            $this->adminText,
            $adminMessages,
            $this->resolved,
            $this->resolvedBy,
            $this->sessionId,
        );
    }

    public function resolvedByAdmin(string $adminName): self
    {
        return new self(
            $this->id,
            $this->userExternalId,
            $this->userName,
            $this->message,
            $this->adminText,
            $this->adminMessages,
            true,
            $adminName,
            $this->sessionId,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'user_external_id' => $this->userExternalId,
            'user_name' => $this->userName,
            'message' => $this->message,
            'admin_text' => $this->adminText,
            'admin_messages' => $this->adminMessages,
            'resolved' => $this->resolved,
            'resolved_by' => $this->resolvedBy,
            'session_id' => $this->sessionId,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) $data['id'],
            userExternalId: (string) $data['user_external_id'],
            userName: (string) $data['user_name'],
            message: (string) $data['message'],
            adminText: (string) $data['admin_text'],
            adminMessages: array_map(
                static fn (array $m): array => [
                    'chat_id' => $m['chat_id'],
                    'message_id' => (int) $m['message_id'],
                ],
                array_values($data['admin_messages'] ?? []),
            ),
            resolved: (bool) ($data['resolved'] ?? false),
            resolvedBy: $data['resolved_by'] ?? null,
            sessionId: isset($data['session_id']) ? (int) $data['session_id'] : null,
        );
    }
}
