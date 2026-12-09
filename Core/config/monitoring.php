<?php

return [

    'enabled' => (bool) env('MONITORING_ENABLED', false),

    'metrics_path' => env('MONITORING_METRICS_PATH', 'metrics'),

    'metrics_token' => env('MONITORING_METRICS_TOKEN'),

    'allowed_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('MONITORING_METRICS_ALLOWED_IPS', ''))
    ))),

    'db_slow_ms' => (int) env('MONITORING_DB_SLOW_MS', 50),

    'http_slow_ms' => (int) env('MONITORING_HTTP_SLOW_MS', 500),

    'sample_db_queries' => (float) env('MONITORING_SAMPLE_DB_QUERIES', 1.0),

    'queries_per_request_warn' => (int) env('MONITORING_QUERIES_PER_REQUEST_WARN', 50),

    /*
    |--------------------------------------------------------------------------
    | Per-query Prometheus sampling bypass (hot paths)
    |--------------------------------------------------------------------------
    |
    | POST chat send endpoints skip per-query histogram writes during the request
    | (aggregate HTTP metrics still recorded). Reduces Redis overhead on TTFB.
    |
    */
    'skip_per_query_metrics_on_chat_send' => filter_var(
        env('MONITORING_SKIP_PER_QUERY_METRICS_ON_CHAT_SEND', true),
        FILTER_VALIDATE_BOOLEAN,
    ),

    'histogram_buckets' => [
        0.005, 0.01, 0.025, 0.05, 0.1, 0.25, 0.5, 1, 2.5, 5, 10,
    ],

    'duration_histogram_buckets' => [
        0.01, 0.05, 0.1, 0.25, 0.5, 1, 2.5, 5, 10, 30, 60, 120, 300,
    ],

    'db_table_whitelist' => [
        // Core auth & sessions
        'users',
        'user_platforms',
        'personal_access_tokens',
        'sessions',
        'password_reset_tokens',
        'phone_verifications',
        // Chat
        'chat_sessions',
        'chat_messages',
        'chat_message_reactions',
        'member_chat_inbox',
        // Random match
        'random_match_queue_entries',
        'random_match_queue_filters',
        'random_match_filter_types',
        'random_match_filter_prices',
        'member_match_history',
        // Member features
        'member_notifications',
        'member_blocks',
        'user_reports',
        // Geo & settings
        'provinces',
        'cities',
        'product_settings',
        'system_broadcasts',
        // Queue & cache
        'jobs',
        'job_batches',
        'failed_jobs',
        'cache',
        'cache_locks',
        // Future tables (keep to avoid regression when migrations land)
        'direct_chat_requests',
        'anonymous_links',
        'anonymous_link_messages',
        'referrals',
        'member_settings',
        'discovery_list_periods',
        'verification_submissions',
    ],

];
