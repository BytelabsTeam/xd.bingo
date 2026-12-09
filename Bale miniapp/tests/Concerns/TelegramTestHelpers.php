<?php

namespace Tests\Concerns;

trait TelegramTestHelpers
{
    /** @return array<string, mixed> */
    protected function telegramMessageUpdate(int $updateId, string $userId, string $text): array
    {
        return [
            'update_id' => $updateId,
            'message' => [
                'message_id' => 1,
                'from' => [
                    'id' => (int) $userId,
                    'first_name' => 'Ali',
                    'language_code' => 'fa',
                ],
                'chat' => [
                    'id' => (int) $userId,
                    'type' => 'private',
                ],
                'text' => $text,
            ],
        ];
    }

    /** @return array<string, mixed> */
    protected function telegramCallbackUpdate(int $updateId, string $userId, string $data): array
    {
        return [
            'update_id' => $updateId,
            'callback_query' => [
                'id' => 'cb-1',
                'from' => [
                    'id' => (int) $userId,
                    'first_name' => 'Ali',
                ],
                'message' => [
                    'message_id' => 2,
                    'chat' => [
                        'id' => (int) $userId,
                        'type' => 'private',
                    ],
                ],
                'data' => $data,
            ],
        ];
    }

    /** @return array<string, mixed> */
    protected function telegramPhotoUpdate(int $updateId, string $userId): array
    {
        return [
            'update_id' => $updateId,
            'message' => [
                'message_id' => 1,
                'from' => ['id' => (int) $userId, 'first_name' => 'Ali'],
                'chat' => ['id' => (int) $userId, 'type' => 'private'],
                'photo' => [['file_id' => 'photo-file-id', 'width' => 100, 'height' => 100]],
            ],
        ];
    }

    /** @return array<string, mixed> */
    protected function telegramGroupMessageUpdate(int $updateId, string $userId): array
    {
        return [
            'update_id' => $updateId,
            'message' => [
                'message_id' => 1,
                'from' => ['id' => (int) $userId],
                'chat' => ['id' => -100123, 'type' => 'supergroup'],
                'text' => 'hello group',
            ],
        ];
    }

    /** @return array<string, mixed> */
    protected function telegramChannelPostUpdate(int $updateId): array
    {
        return [
            'update_id' => $updateId,
            'channel_post' => [
                'message_id' => 1,
                'chat' => ['id' => -100999, 'type' => 'channel'],
                'text' => 'channel news',
            ],
        ];
    }

    /** @return array<string, mixed> */
    protected function telegramEditedMessageUpdate(int $updateId, string $userId): array
    {
        return [
            'update_id' => $updateId,
            'edited_message' => [
                'message_id' => 1,
                'from' => ['id' => (int) $userId],
                'chat' => ['id' => (int) $userId, 'type' => 'private'],
                'text' => 'edited text',
            ],
        ];
    }

    /** @return array<string, mixed> */
    protected function telegramInlineQueryUpdate(int $updateId, string $userId): array
    {
        return [
            'update_id' => $updateId,
            'inline_query' => [
                'id' => 'iq-1',
                'from' => ['id' => (int) $userId, 'first_name' => 'Ali'],
                'query' => 'search',
                'offset' => '',
            ],
        ];
    }

    /** @return array<string, mixed> */
    protected function telegramMyChatMemberUpdate(int $updateId, string $userId): array
    {
        return [
            'update_id' => $updateId,
            'my_chat_member' => [
                'chat' => ['id' => (int) $userId, 'type' => 'private'],
                'from' => ['id' => (int) $userId],
                'date' => 1717416000,
                'old_chat_member' => ['user' => ['id' => 1], 'status' => 'member'],
                'new_chat_member' => ['user' => ['id' => 1], 'status' => 'kicked'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    protected function telegramCallbackInGroupUpdate(int $updateId, string $userId): array
    {
        return [
            'update_id' => $updateId,
            'callback_query' => [
                'id' => 'cb-group',
                'from' => ['id' => (int) $userId],
                'message' => [
                    'message_id' => 2,
                    'chat' => ['id' => -100123, 'type' => 'supergroup'],
                ],
                'data' => 'nav:menu',
            ],
        ];
    }

    /** @return array<string, mixed> */
    protected function telegramMessageWithoutFromUpdate(int $updateId): array
    {
        return [
            'update_id' => $updateId,
            'message' => [
                'message_id' => 1,
                'chat' => ['id' => 12345, 'type' => 'private'],
                'text' => 'no from field',
            ],
        ];
    }
}
