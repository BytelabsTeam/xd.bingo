<?php

return [
    'core_base_url' => env('NAHSENAS_CORE_BASE_URL', 'http://localhost:8093'),

    /*
     * Browser-facing Core origin for the Mini App (REST allowlist + realtime auth).
     * Injected at runtime via window.__MINIAPP_CONFIG__ so a local `pnpm run build`
     * (which bakes localhost into Vite) still works on cPanel after .env is set.
     * Prefer VITE_NAHSENAS_CORE_BASE_URL, then public asset URL, then S2S base URL.
     */
    'browser_core_base_url' => rtrim((string) env(
        'VITE_NAHSENAS_CORE_BASE_URL',
        env('NAHSENAS_CORE_ASSET_URL', env('NAHSENAS_CORE_BASE_URL', 'http://localhost:8093')),
    ), '/'),

    /*
     * Public-facing base URL for Core assets (media, avatars, etc.).
     * Core embeds its own internal host in signed media URLs (e.g. 172.17.0.1:8093).
     * Set this to the publicly reachable origin of Core so the browser can load them.
     * Leave null to pass Core's URLs through unchanged.
     *
     * Example: https://core.yourdomain.com  or  https://yourserver.com:8093
     */
    'core_asset_url' => env('NAHSENAS_CORE_ASSET_URL'),

    'integration_secret' => env('NAHSENAS_BALE_INTEGRATION_SECRET', env('NAHSENAS_TELEGRAM_INTEGRATION_SECRET')),
    'contract_version' => env('NAHSENAS_CONTRACT_VERSION', '8.0.0'),
    'webhook_path' => env('NAHSENAS_WEBHOOK_PATH', '/webhook'),
    'http_timeout' => (int) env('NAHSENAS_HTTP_TIMEOUT', 30),

    /*
     * Optional outbound proxy for server → Core (S2S HTTP + WebSocket member RPC).
     * SOCKS takes precedence when both are set.
     *
     * Examples:
     *   NAHSENAS_CORE_SOCKS_PROXY=socks5h://127.0.0.1:1080
     *   NAHSENAS_CORE_HTTP_PROXY=http://user:pass@127.0.0.1:8080
     * Scheme optional: host:port → socks5h:// or http:// respectively.
     */
    'core_socks_proxy' => env('NAHSENAS_CORE_SOCKS_PROXY'),
    'core_http_proxy' => env('NAHSENAS_CORE_HTTP_PROXY'),

    /*
     * Fallback max when Core has not yet returned `max_photos` (e.g. bootstrap
     * before gallery fetch). Also used by Platform telegram-check/import for
     * Bot API download caps (contract 5.0.0: BFF must not call retired status HTTP).
     * Prefer Core's `ai_onboarding_max_photos` from Mini App WS status when shown
     * in the FE — Core still enforces the real cap on multipart upload.
     */
    'max_profile_photos' => (int) env('NAHSENAS_MAX_PROFILE_PHOTOS', 6),
];