<?php

return [
    'bot_token' => env('TELEGRAM_BOT_TOKEN'),
    'api_base_url' => env('TELEGRAM_API_BASE_URL', 'https://api.telegram.org'),
    'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    'webhook_path' => env('TELEGRAM_WEBHOOK_PATH', '/telegram/webhook'),
    'allowed_updates' => array_filter(array_map(
        trim(...),
        explode(',', env('TELEGRAM_ALLOWED_UPDATES', 'message,callback_query'))
    )),
    'max_webhook_connections' => (int) env('TELEGRAM_MAX_WEBHOOK_CONNECTIONS', 40),
    'message_max_length' => 4096,
    'callback_data_max_bytes' => 64,
    'miniapp_url' => env('TELEGRAM_MINIAPP_URL'),
    'mock_profile_photo' => (bool) env('TELEGRAM_MOCK_PROFILE_PHOTO', env('VITE_TELEGRAM_MOCK', false)),

    /** Public @username without @ — used to rebuild broken Core referral share links. */
    'bot_username' => ltrim((string) env('TELEGRAM_BOT_USERNAME', ''), '@'),
    /** Telegram Mini App short name from BotFather (Direct Link). */
    'miniapp_short_name' => (string) env('TELEGRAM_MINIAPP_SHORT_NAME', 'miniapp'),

    /*
     * In-bot product menu preview. Only these Telegram chat ids see the Reply
     * Keyboard feature menu; everyone else keeps the legacy /start (open app +
     * support). Comma-separated — use multiple ids to test with two people.
     * Do not remove this gate until GA.
     */
    'preview_chat_ids' => array_values(array_filter(array_map(
        trim(...),
        explode(',', (string) env('TELEGRAM_BOT_PREVIEW_CHAT_IDS', '103063134')),
    ), static fn (string $id): bool => $id !== '')),

    /*
     * Human support desk. Users reach out from the Mini App; their tickets are
     * fanned out to every configured admin chat id (comma-separated). Admins
     * reply straight from the bot chat. No database is involved — ticket state
     * lives in the cache (see App\Services\Support).
     */
    'support' => [
        'admin_chat_ids' => array_values(array_filter(array_map(
            trim(...),
            explode(',', (string) env('TELEGRAM_SUPPORT_ADMIN_CHAT_IDS', '')),
        ), static fn (string $id): bool => $id !== '')),
        /*
         * Map Telegram admin chat id → Core external_user_id for agents (is_support).
         * Used when an admin replies from the bot; the platform acts as that agent.
         *
         * Example: TELEGRAM_SUPPORT_AGENT_MAP=111111:support-agent-1,222222:support-agent-2
         */
        'agent_external_user_ids' => (static function (): array {
            $raw = (string) env('TELEGRAM_SUPPORT_AGENT_MAP', '');
            if ($raw === '') {
                return [];
            }

            $map = [];
            foreach (explode(',', $raw) as $pair) {
                $pair = trim($pair);
                if ($pair === '' || ! str_contains($pair, ':')) {
                    continue;
                }
                [$telegramId, $externalId] = array_map(trim(...), explode(':', $pair, 2));
                if ($telegramId !== '' && $externalId !== '') {
                    $map[$telegramId] = $externalId;
                }
            }

            return $map;
        })(),
    ],
];
