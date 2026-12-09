<?php

return [
    'bot_token' => env('BALE_BOT_TOKEN', env('TELEGRAM_BOT_TOKEN')),
    'api_base_url' => env('BALE_API_BASE_URL', env('TELEGRAM_API_BASE_URL', 'https://tapi.bale.ai')),
    'webhook_secret' => env('BALE_WEBHOOK_SECRET', env('TELEGRAM_WEBHOOK_SECRET')),
    'webhook_path' => env('BALE_WEBHOOK_PATH', env('TELEGRAM_WEBHOOK_PATH', '/bale/webhook')),
    'allowed_updates' => array_filter(array_map(
        trim(...),
        explode(',', env('BALE_ALLOWED_UPDATES', env('TELEGRAM_ALLOWED_UPDATES', 'message,callback_query')))
    )),
    'max_webhook_connections' => (int) env('BALE_MAX_WEBHOOK_CONNECTIONS', env('TELEGRAM_MAX_WEBHOOK_CONNECTIONS', 40)),
    'message_max_length' => 4096,
    'callback_data_max_bytes' => 64,
    'miniapp_url' => env('BALE_MINIAPP_URL', env('TELEGRAM_MINIAPP_URL')),
    'mock_profile_photo' => (bool) env('BALE_MOCK_PROFILE_PHOTO', env('TELEGRAM_MOCK_PROFILE_PHOTO', env('VITE_BALE_MOCK', env('VITE_TELEGRAM_MOCK', false)))),

    /** Public @username without @ — used to rebuild broken Core referral share links. */
    'bot_username' => ltrim((string) env('BALE_BOT_USERNAME', env('TELEGRAM_BOT_USERNAME', '')), '@'),
    /** Mini App short name (Bale deep links use ble.ir/<bot>?startapp= and ignore this). */
    'miniapp_short_name' => (string) env('BALE_MINIAPP_SHORT_NAME', env('TELEGRAM_MINIAPP_SHORT_NAME', 'miniapp')),

    /*
     * In-bot product menu preview. Only these Telegram chat ids see the Reply
     * Keyboard feature menu; everyone else keeps the legacy /start (open app +
     * support). Comma-separated — use multiple ids to test with two people.
     * Do not remove this gate until GA.
     */
    'preview_chat_ids' => array_values(array_filter(array_map(
        trim(...),
        explode(',', (string) env('BALE_BOT_PREVIEW_CHAT_IDS', env('TELEGRAM_BOT_PREVIEW_CHAT_IDS', '103063134'))),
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
            explode(',', (string) env('BALE_SUPPORT_ADMIN_CHAT_IDS', env('TELEGRAM_SUPPORT_ADMIN_CHAT_IDS', ''))),
        ), static fn (string $id): bool => $id !== '')),
        /*
         * Map Telegram admin chat id → Core external_user_id for agents (is_support).
         * Used when an admin replies from the bot; the platform acts as that agent.
         *
         * Example: TELEGRAM_SUPPORT_AGENT_MAP=111111:support-agent-1,222222:support-agent-2
         */
        'agent_external_user_ids' => (static function (): array {
            $raw = (string) env('BALE_SUPPORT_AGENT_MAP', env('TELEGRAM_SUPPORT_AGENT_MAP', ''));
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
