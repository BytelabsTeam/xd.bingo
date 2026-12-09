<?php

return [
    /*
    | The Mini App connects DIRECTLY to Core's Reverb WebSocket using
    | GET /api/realtime/config + the Sanctum member token (contract 2.14.0).
    | Prefer VITE_NAHSENAS_REALTIME_* in the Mini App build for browser overrides.
    | These NAHSENAS_REALTIME_* keys remain for any server-side tooling.
    |
    | Local dev example:
    |   VITE_NAHSENAS_REALTIME_HOST=localhost
    |   VITE_NAHSENAS_REALTIME_PORT=8080
    |   VITE_NAHSENAS_REALTIME_SCHEME=http
    |   VITE_NAHSENAS_REALTIME_AUTH_ENDPOINT=http://localhost:8093/api/broadcasting/auth
    |
    | Production (Reverb proxied at /app on Core HTTPS domain):
    |   VITE_NAHSENAS_REALTIME_HOST=core.example.com
    |   VITE_NAHSENAS_REALTIME_PORT=443
    |   VITE_NAHSENAS_REALTIME_SCHEME=https
    |   VITE_NAHSENAS_REALTIME_AUTH_ENDPOINT=https://core.example.com/api/broadcasting/auth
    |
    */

    'host' => env('NAHSENAS_REALTIME_HOST'),
    'port' => env('NAHSENAS_REALTIME_PORT'),
    'scheme' => env('NAHSENAS_REALTIME_SCHEME'),
    'key' => env('NAHSENAS_REALTIME_KEY'),
    'auth_endpoint' => env('NAHSENAS_REALTIME_AUTH_ENDPOINT'),
];
