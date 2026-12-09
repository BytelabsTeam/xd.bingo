<?php

use App\Enums\Platform;

$llmPresets = [
    'openai' => [
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        'api_key' => env('OPENAI_API_KEY', ''),
        'model' => env('OPENAI_MODEL', 'gpt-4o'),
        'vision_model' => env('OPENAI_VISION_MODEL', 'gpt-4o'),
    ],
    'iranrouter' => [
        'base_url' => env('IRANROUTER_BASE_URL', 'https://iranrouter.net/api/v1'),
        'api_key' => env('IRANROUTER_API_KEY', env('OPENAI_API_KEY', '')),
        'model' => env('IRANROUTER_MODEL', 'deepseek-flash'),
        'vision_model' => env('IRANROUTER_VISION_MODEL', 'openai/gpt-4o'),
    ],
    'deepseek' => [
        'base_url' => env('DEEPSEEK_BASE_URL', 'https://api.deepseek.com'),
        'api_key' => env('DEEPSEEK_API_KEY', env('OPENAI_API_KEY', '')),
        'model' => env('DEEPSEEK_MODEL', 'deepseek-chat'),
        'vision_model' => env('DEEPSEEK_VISION_MODEL', 'deepseek-chat'),
    ],
];

$aiProvider = (string) env('NAHSENAS_AI_PROVIDER', 'log');

return [
    'ai_match_daily_reminder_enabled' => filter_var(env('NAHSENAS_AI_MATCH_DAILY_REMINDER_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'ai_match_daily_reminder_time' => env('NAHSENAS_AI_MATCH_DAILY_REMINDER_TIME', '09:00'),
    'ai_match_reminder_interval_days' => (int) env('NAHSENAS_AI_MATCH_REMINDER_INTERVAL_DAYS', 3),
    'onboarding_incomplete_reminder_enabled' => filter_var(env('NAHSENAS_ONBOARDING_INCOMPLETE_REMINDER_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    'onboarding_incomplete_reminder_delay_hours' => (int) env('NAHSENAS_ONBOARDING_INCOMPLETE_REMINDER_DELAY_HOURS', 24),
    'onboarding_incomplete_reminder_interval_hours' => (int) env('NAHSENAS_ONBOARDING_INCOMPLETE_REMINDER_INTERVAL_HOURS', 24),
    'onboarding_incomplete_reminder_max_repeats' => (int) env('NAHSENAS_ONBOARDING_INCOMPLETE_REMINDER_MAX_REPEATS', 3),
    'onboarding_incomplete_reminder_message' => env(
        'NAHSENAS_ONBOARDING_INCOMPLETE_REMINDER_MESSAGE',
        "انبوردینگت هنوز تموم نشده ✨\nبیا توی اپ و پروفایلت رو کامل کن تا بتونی با آدما آشنا شی 👇",
    ),
    'onboarding_incomplete_reminder_button_text' => env('NAHSENAS_ONBOARDING_INCOMPLETE_REMINDER_BUTTON_TEXT', 'باز کردن اپ'),
    'ai_match_cooldown_days' => (int) env('NAHSENAS_AI_MATCH_COOLDOWN_DAYS', 7),
    'match_cooldown_days' => (int) env('NAHSENAS_MATCH_COOLDOWN_DAYS', 7),
    'location_cache_ttl' => (int) env('NAHSENAS_LOCATION_CACHE_TTL', 86400),
    'read_model_store' => env('NAHSENAS_READ_MODEL_STORE', 'redis'),
    'sanctum_token_cache_ttl' => (int) env('NAHSENAS_SANCTUM_TOKEN_CACHE_TTL', 60),
    'member_auth_user_cache_ttl' => (int) env('NAHSENAS_MEMBER_AUTH_USER_CACHE_TTL', 60),
    'account_me_cache_ttl' => (int) env('NAHSENAS_ACCOUNT_ME_CACHE_TTL', 30),
    'user_platform_linkage_cache_ttl' => (int) env('NAHSENAS_USER_PLATFORM_LINKAGE_CACHE_TTL', 300),
    'spend_quote_cache_ttl' => (int) env('NAHSENAS_SPEND_QUOTE_CACHE_TTL', 300),
    'profile_own_cache_ttl' => (int) env('NAHSENAS_PROFILE_OWN_CACHE_TTL', 30),
    'profile_public_cache_ttl' => (int) env('NAHSENAS_PROFILE_PUBLIC_CACHE_TTL', 60),
    'blocked_users_cache_ttl' => (int) env('NAHSENAS_BLOCKED_USERS_CACHE_TTL', 60),
    'incoming_requests_cache_ttl' => (int) env('NAHSENAS_INCOMING_REQUESTS_CACHE_TTL', 30),
    'random_match_status_cache_ttl' => (int) env('NAHSENAS_RANDOM_MATCH_STATUS_CACHE_TTL', 10),
    'settings_cache_ttl' => (int) env('NAHSENAS_SETTINGS_CACHE_TTL', 60),
    'realtime_config_cache_ttl' => (int) env('NAHSENAS_REALTIME_CONFIG_CACHE_TTL', 300),

    'deleted_account_display_name' => env('NAHSENAS_DELETED_ACCOUNT_DISPLAY_NAME', 'Deleted account'),

    'chat_send' => [
        'session_context_ttl' => (int) env('NAHSENAS_CHAT_SESSION_CONTEXT_TTL', 300),
        'block_pair_cache_ttl' => (int) env('NAHSENAS_BLOCK_PAIR_CACHE_TTL', 60),
        'client_message_idempotency_ttl' => (int) env('NAHSENAS_CHAT_CLIENT_MSG_IDEMPOTENCY_TTL', 604800),
        'deleted_client_message_tombstone_ttl' => (int) env('NAHSENAS_CHAT_DELETED_CLIENT_MSG_TOMBSTONE_TTL', 604800),
        'deleted_messages_log_ttl' => (int) env('NAHSENAS_CHAT_DELETED_MESSAGES_LOG_TTL', 604800),
        'edited_messages_log_ttl' => (int) env('NAHSENAS_CHAT_EDITED_MESSAGES_LOG_TTL', 604800),
        'pending_edit_ttl' => (int) env('NAHSENAS_CHAT_PENDING_EDIT_TTL', 604800),
        /** Max age of a message that may still be edited (seconds). Default 48h. */
        'edit_window_seconds' => (int) env('NAHSENAS_CHAT_EDIT_WINDOW_SECONDS', 172800),
    ],

    'realtime_bridge_token_ttl_hours' => (int) env('NAHSENAS_REALTIME_BRIDGE_TOKEN_TTL_HOURS', 24),

    /** Contract 5.0.0: member product HTTP returns 410 when true (disabled in phpunit). */
    'member_http_retired' => filter_var(env('NAHSENAS_MEMBER_HTTP_RETIRED', true), FILTER_VALIDATE_BOOLEAN),

    'payment' => [
        // Default gateway used when a payment does not specify one.
        'default' => env('NAHSENAS_PAYMENT_DEFAULT_GATEWAY', 'Blupay'),

        // Minimum chargeable amount enforced for any plan / payment (Rial).
        'min_amount_irr' => (int) env('NAHSENAS_PAYMENT_MIN_AMOUNT_IRR', 100000),

        // Base URL of the Web SPA, used to build the post-payment result page.
        'result_url' => env('NAHSENAS_PAYMENT_RESULT_URL', env('APP_URL').'/plans/payment'),

        'gateways' => [
            'blupay' => [
                'base_url' => env('NAHSENAS_BLUPAY_BASE_URL', 'https://blupal.net/api'),
                'api_key' => env('NAHSENAS_BLUPAY_API_KEY'),
                // Shared secret embedded in the inbound webhook URL path.
                'webhook_token' => env('NAHSENAS_BLUPAY_WEBHOOK_TOKEN'),
            ],

            // Local-only simulator. Mirrors the BluePay webhook contract so the
            // mock checkout exercises the exact same handleWebhook() path. The
            // token has a default so the mock works out of the box in local.
            'mock' => [
                'webhook_token' => env('NAHSENAS_MOCK_WEBHOOK_TOKEN', 'mock-webhook-token'),
            ],
        ],
    ],

    'integration_contract' => [
        'version' => '11.2.0',
        'min_supported' => '1.0.0',
        'realtime_payload_version' => 2,
        'release_notes_path' => 'docs/platform-integration/releases/v11.2.0.md',
    ],

    /*
    | Approximate device geolocation for future Nearby (phase 1: store + status only).
    | Coordinates are quantized before persist; member APIs never return lat/lng.
    */
    'user_geo' => [
        'quantize_decimals' => (int) env('NAHSENAS_USER_GEO_QUANTIZE_DECIMALS', 3),
        'geohash_precision' => (int) env('NAHSENAS_USER_GEO_GEOHASH_PRECISION', 6),
        'rate_limit_seconds' => (int) env('NAHSENAS_USER_GEO_RATE_LIMIT_SECONDS', 60),
        'meaningful_move_km' => (float) env('NAHSENAS_USER_GEO_MEANINGFUL_MOVE_KM', 1.5),
        'stale_days' => (int) env('NAHSENAS_USER_GEO_STALE_DAYS', 7),
    ],

    /*
    | Profile completion (optional post-onboarding enrichment badge — no reward).
    | Bump current_version + add requirements when the badge checklist changes.
    | Then run: profile:invalidate-completion, profile:flush-read-model-caches, profile:backfill-completion.
    */
    'profile_completion' => [
        'current_version' => 2,
        'requirements' => [
            1 => [
                'height' => true,
                'own_tags_min' => 1,
            ],
            2 => [
                'bio' => true,
                'height' => true,
                'more_info' => true,
                'self_tags_per_type' => true,
                'primary_photo' => true,
            ],
        ],
    ],

    'chat_realtime' => [
        'immediate_broadcast' => filter_var(
            env('NAHSENAS_CHAT_REALTIME_IMMEDIATE_BROADCAST', true),
            FILTER_VALIDATE_BOOLEAN,
        ),
    ],

    'chat_message_list_cache_ttl' => (int) env('NAHSENAS_CHAT_MESSAGE_LIST_CACHE_TTL', 10),

    'chat_inbox_list_cache_ttl' => (int) env('NAHSENAS_CHAT_INBOX_LIST_CACHE_TTL', 60),

    'session_channel_auth_cache_ttl' => (int) env('NAHSENAS_SESSION_CHANNEL_AUTH_CACHE_TTL', 300),

    'web_push' => [
        'enabled' => filter_var(env('NAHSENAS_WEB_PUSH_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'vapid_public_key' => env('VAPID_PUBLIC_KEY'),
        'vapid_private_key' => env('VAPID_PRIVATE_KEY'),
        'vapid_subject' => env('VAPID_SUBJECT', 'mailto:ops@example.com'),
    ],

    'integrations' => [
        'bale' => [
            'platform' => Platform::Bale,
            'secret' => env('NAHSENAS_BALE_INTEGRATION_SECRET'),
            'webhook_url' => env('NAHSENAS_BALE_WEBHOOK_URL'),
        ],
        'telegram' => [
            'platform' => Platform::Telegram,
            'secret' => env('NAHSENAS_TELEGRAM_INTEGRATION_SECRET'),
            'webhook_url' => env('NAHSENAS_TELEGRAM_WEBHOOK_URL'),
        ],
        'rubika' => [
            'platform' => Platform::Rubika,
            'secret' => env('NAHSENAS_RUBIKA_INTEGRATION_SECRET'),
            'webhook_url' => env('NAHSENAS_RUBIKA_WEBHOOK_URL'),
        ],
    ],

    'integration_webhook' => [
        // Retries apply only after a synchronous delivery attempt fails (job enqueued as fallback).
        'max_attempts' => (int) env('NAHSENAS_INTEGRATION_WEBHOOK_MAX_ATTEMPTS', 3),
        'backoff_seconds' => [10, 60, 300],
        'timeout_seconds' => (int) env('NAHSENAS_INTEGRATION_WEBHOOK_TIMEOUT', 15),
    ],

    'chat_media' => [
        'max_bytes' => [
            'image' => 52_428_800,
            'voice' => 52_428_800,
            'video' => 52_428_800,
            'document' => 52_428_800,
        ],
        'allowed_mimes' => [
            'image' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
            'voice' => ['audio/ogg', 'audio/opus', 'audio/mpeg', 'audio/mp4', 'audio/webm'],
            'video' => ['video/mp4', 'video/webm', 'video/quicktime'],
            'document' => [
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'text/plain',
                'audio/mpeg',
                'audio/mp4',
            ],
        ],
        'signed_url_expiry_enabled' => filter_var(env('NAHSENAS_CHAT_MEDIA_SIGNED_URL_EXPIRY_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'signed_url_ttl_seconds' => (int) env('NAHSENAS_CHAT_MEDIA_SIGNED_URL_TTL', 3600),
        'timed_view_url_ttl_seconds' => (int) env('NAHSENAS_CHAT_MEDIA_TIMED_VIEW_URL_TTL', 30),
        'timed_countdown_presets' => [3, 5, 10, 30],
        'thumbnail' => [
            'enabled' => filter_var(env('NAHSENAS_CHAT_MEDIA_THUMBNAIL_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'max_width' => (int) env('NAHSENAS_CHAT_MEDIA_THUMBNAIL_MAX_WIDTH', 480),
            'quality' => (int) env('NAHSENAS_CHAT_MEDIA_THUMBNAIL_QUALITY', 82),
        ],
    ],

    'profile_photos' => [
        'max_bytes' => 26_214_400,
    ],

    /*
     * Full-image compression on profile + chat image store (GD). Animated GIF is skipped.
     * Chat thumbnails remain separate (`chat_media.thumbnail`).
     */
    'image_compression' => [
        'enabled' => filter_var(env('NAHSENAS_IMAGE_COMPRESSION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'max_edge' => (int) env('NAHSENAS_IMAGE_COMPRESSION_MAX_EDGE', 2048),
        'quality' => (int) env('NAHSENAS_IMAGE_COMPRESSION_QUALITY', 80),
    ],

    'otp_mock' => false,

    /*
     * Active AI registration provider:
     *   log         → LogAiRegistrationProvider (local mock, no external calls)
     *   openai      → OpenAI-compatible HTTP (api.openai.com by default)
     *   iranrouter  → same client, IranRouter preset (https://iranrouter.net/api/v1)
     *   deepseek    → same client, DeepSeek preset (https://api.deepseek.com)
     */
    'ai_provider' => env('NAHSENAS_AI_PROVIDER', 'log'),

    /*
     * Location verification for onboarding: local catalog first, then Nominatim.
     * Public Nominatim requires a descriptive User-Agent and ≤1 req/s.
     */
    'geocoding' => [
        'enabled' => filter_var(env('NAHSENAS_GEOCODING_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        // Non-production defaults / bootstrap fallbacks. Prefer Admin → AI Onboarding toggles
        // (`location_geocoding_enabled`, `location_geocoding_debug`) over these env vars.
        'debug' => filter_var(env('NAHSENAS_GEOCODING_DEBUG', false), FILTER_VALIDATE_BOOLEAN),
        'cache_ttl_seconds' => (int) env('NAHSENAS_GEOCODING_CACHE_TTL', 604800),
        'nominatim' => [
            'base_url' => env('NAHSENAS_NOMINATIM_BASE_URL', 'https://nominatim.openstreetmap.org'),
            'user_agent' => env('NAHSENAS_NOMINATIM_USER_AGENT', 'NahsenasOnboarding/1.0 (location-verify)'),
            'email' => env('NAHSENAS_NOMINATIM_EMAIL', ''),
            // Keep short: onboarding also calls OpenAI in the same request.
            'timeout_seconds' => (int) env('NAHSENAS_NOMINATIM_TIMEOUT', 3),
            'connect_timeout_seconds' => (int) env('NAHSENAS_NOMINATIM_CONNECT_TIMEOUT', 2),
        ],
    ],

    /*
     * Locales the application ships translations for. Tags are always stored in the
     * canonical locale (Persian); the remaining locales are filled at runtime by
     * the tag-translation job.
     */
    'locales' => ['fa', 'en'],

    'canonical_tag_locale' => 'fa',

    /*
     * OpenAI-compatible LLM presets. Admin Settings → AI (openai_*) override at runtime.
     * When NAHSENAS_AI_PROVIDER is iranrouter/deepseek and admin still has the stock
     * OpenAI base URL, OpenAiCompatibleCredentials applies the matching preset.
     */
    'llm_presets' => $llmPresets,

    // Active preset mirrored as `openai` for backward-compatible config('nahsenas.openai.*') reads.
    'openai' => $llmPresets[$aiProvider] ?? $llmPresets['openai'],

    /**
     * Internal face-detector sidecar (Compose service `face-detector`).
     * YuNet + photographic heuristics; not OpenAI Vision / MediaPipe BlazeFace.
     */
    'face_detector' => [
        'url' => env('FACE_DETECTOR_URL', 'http://face-detector:8081'),
        'timeout_ms' => (int) env('FACE_DETECTOR_TIMEOUT_MS', 1000),
    ],

    'queues' => [
        'async_connection' => env('NAHSENAS_QUEUE_ASYNC_CONNECTION', 'redis'),
        'workers' => [
            'core_realtime_broadcast' => (int) env('NAHSENAS_QUEUE_WORKERS_REALTIME_BROADCAST', 2),
            'core_chat_cold_side_effects' => (int) env('NAHSENAS_QUEUE_WORKERS_CHAT_COLD_SIDE_EFFECTS', 1),
            'core_matching_random_match_process' => (int) env('NAHSENAS_QUEUE_WORKERS_MATCHING_RANDOM_MATCH_PROCESS', 2),
            'core_matching_truth_or_dare_process' => (int) env('NAHSENAS_QUEUE_WORKERS_MATCHING_TRUTH_OR_DARE_PROCESS', 1),
            'core_matching_quiz_battle_process' => (int) env('NAHSENAS_QUEUE_WORKERS_MATCHING_QUIZ_BATTLE_PROCESS', 1),
            'core_integration_webhook_dispatch' => (int) env('NAHSENAS_QUEUE_WORKERS_INTEGRATION_WEBHOOK_DISPATCH', 2),
            'core_direct_request_expire' => (int) env('NAHSENAS_QUEUE_WORKERS_DIRECT_REQUEST_EXPIRE', 1),
            'core_admin_broadcast_deliver' => (int) env('NAHSENAS_QUEUE_WORKERS_ADMIN_BROADCAST_DELIVER', 1),
            'core_ai_match_daily_reminder' => (int) env('NAHSENAS_QUEUE_WORKERS_AI_MATCH_DAILY_REMINDER', 1),
            'core_onboarding_incomplete_reminder' => (int) env('NAHSENAS_QUEUE_WORKERS_ONBOARDING_INCOMPLETE_REMINDER', 1),
            'core_onboarding_tag_extraction' => (int) env('NAHSENAS_QUEUE_WORKERS_ONBOARDING_TAG_EXTRACTION', 1),
            'core_onboarding_profile_text_synthesis' => (int) env('NAHSENAS_QUEUE_WORKERS_ONBOARDING_PROFILE_TEXT_SYNTHESIS', 1),
            'core_admin_onboarding_batch' => (int) env('NAHSENAS_QUEUE_WORKERS_ADMIN_ONBOARDING_BATCH', 1),
            'core_admin_face_detection_scan' => (int) env('NAHSENAS_QUEUE_WORKERS_ADMIN_FACE_DETECTION_SCAN', 1),
            'core_cli_profile_completion' => (int) env('NAHSENAS_QUEUE_WORKERS_CLI_PROFILE_COMPLETION', 1),
        ],
        'worker_options' => [
            'core_realtime_broadcast' => ['sleep' => 1],
            'core_chat_cold_side_effects' => ['sleep' => 1],
            'core_matching_random_match_process' => ['sleep' => 1],
            'core_matching_truth_or_dare_process' => ['sleep' => 1],
            'core_matching_quiz_battle_process' => ['sleep' => 1],
            'core_integration_webhook_dispatch' => ['sleep' => 1],
            'core_direct_request_expire' => ['sleep' => 1],
            'core_admin_broadcast_deliver' => ['sleep' => 1],
            'core_ai_match_daily_reminder' => ['sleep' => 1],
            'core_onboarding_incomplete_reminder' => ['sleep' => 1],
            'core_onboarding_tag_extraction' => ['sleep' => 1, 'timeout' => 120],
            'core_onboarding_profile_text_synthesis' => ['sleep' => 1],
            'core_admin_onboarding_batch' => ['sleep' => 1],
            'core_admin_face_detection_scan' => ['sleep' => 1, 'timeout' => 180],
            'core_cli_profile_completion' => ['sleep' => 1],
        ],
    ],
];
