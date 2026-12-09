<?php

return [
    'telegram_mock' => (bool) env('VITE_BALE_MOCK', env('VITE_TELEGRAM_MOCK', false)),
    'dev_user_id' => env('MINIAPP_DEV_USER_ID', '123456789'),
    // Unused: MiniAppTokenService stores Core-token → Telegram-user maps forever
    // (matches Core member-token non-expiry). Kept so existing env files do not break.
    'token_ttl_minutes' => (int) env('MINIAPP_TOKEN_TTL_MINUTES', 60 * 24),
    'presence_ttl_seconds' => (int) env('MINIAPP_PRESENCE_TTL_SECONDS', 60),
    // Min interval between /start-like welcomes triggered by Mini App open.
    'session_open_welcome_ttl_seconds' => (int) env('MINIAPP_SESSION_OPEN_WELCOME_TTL_SECONDS', 900),
    'bot_token' => env('BALE_BOT_TOKEN', env('TELEGRAM_BOT_TOKEN', '')),
];
