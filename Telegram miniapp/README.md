# Nahsenas Telegram Platform

Telegram integration service for Nahsenas, plus its React **Mini App**.

**Contract 6.0.0:** the Mini App mints a Core Sanctum member token (`X-Platform: telegram`),
connects to Core Reverb, and runs **member product over WebSocket RPC**
(`client-member-rpc` with `platform: telegram` + `client-bootstrap-*` + chat whispers including
`client-delete-chat` / Unmatch). Paid DirectChat starts **pending** until the recipient accepts
(`direct_chat_gate` — accept/reject + paid «پیام مستقیم» resend — **5.21.0**). Chat threads open on the
**newest entry window** (trim + `page=1&per_page=20`; older via `before_id` — **5.20.1**). Chat rebind
merges enriched `.ChatMessagePersisted` content (**5.17.0** — no empty stubs). Global block Ends chats
(**5.19.0**); inbox freeze uses `status` / `unmatched`, never denorm `is_active` (**5.19.1**). Break +
Discovery Boost pin to **5.13.0**; Unmatch / `LikesMatched` remain **5.11.0**. **Static tag catalog**
(**6.0.0**): unified Core `tags`+`own_tags`; Mini App uses catalog `id` only (`tag_id === id`, deprecated);
AI cannot invent tags. **Desired / partner-preference tags** (**6.6.0**): dedicated Mini App page via
`GET|PUT /profile/desired-tags`. Bot delivers `LikesMatched`
as three Telegram messages with a chat deep link. Retired member HTTP returns 410 — no REST fallback
(allowlisted multipart / auth / realtime config / location only). This service validates Telegram
`initData`, mints that token, runs Telegram-only helpers (presence, photo import, support hand-off),
and drives the **bot as notifications only**. See [docs/Platform/SYSTEM_DESIGN.md](docs/Platform/SYSTEM_DESIGN.md) and Core
[v5.0.0](docs/Core/platform-integration/releases/v5.0.0.md) / [v5.0.1](docs/Core/platform-integration/releases/v5.0.1.md) /
[v5.1.0](docs/Core/platform-integration/releases/v5.1.0.md) / [v5.4.0](docs/Core/platform-integration/releases/v5.4.0.md) /
[v5.6.0](docs/Core/platform-integration/releases/v5.6.0.md) / [v5.7.0](docs/Core/platform-integration/releases/v5.7.0.md) /
[v5.8.0](docs/Core/platform-integration/releases/v5.8.0.md) / [v5.9.0](docs/Core/platform-integration/releases/v5.9.0.md) /
[v5.10.0](docs/Core/platform-integration/releases/v5.10.0.md) / [v5.11.0](docs/Core/platform-integration/releases/v5.11.0.md) /
[v5.12.0](docs/Core/platform-integration/releases/v5.12.0.md) / [v5.13.0](docs/Core/platform-integration/releases/v5.13.0.md) /
[v5.14.0](docs/Core/platform-integration/releases/v5.14.0.md) / [v5.15.0](docs/Core/platform-integration/releases/v5.15.0.md) /
[v5.16.0](docs/Core/platform-integration/releases/v5.16.0.md) / [v5.17.0](docs/Core/platform-integration/releases/v5.17.0.md) /
[v5.18.0](docs/Core/platform-integration/releases/v5.18.0.md) / [v5.19.0](docs/Core/platform-integration/releases/v5.19.0.md) /
[v5.19.1](docs/Core/platform-integration/releases/v5.19.1.md) / [v5.20.0](docs/Core/platform-integration/releases/v5.20.0.md) /
[v5.20.1](docs/Core/platform-integration/releases/v5.20.1.md) /
[v5.21.0](docs/Core/platform-integration/releases/v5.21.0.md) /
[v5.27.0](docs/Core/platform-integration/releases/v5.27.0.md) /
[v5.29.0](docs/Core/platform-integration/releases/v5.29.0.md) /
[v6.0.0](docs/Core/platform-integration/releases/v6.0.0.md) /
[v6.5.0](docs/Core/platform-integration/releases/v6.5.0.md) /
[v6.6.0](docs/Core/platform-integration/releases/v6.6.0.md).

## Endpoints

| Route | Purpose |
|-------|---------|
| `POST /webhook` | Inbound webhooks from Nahsenas Core |
| `POST /telegram/webhook` | Inbound updates from Telegram Bot API |
| `POST /api/auth/telegram` | Mint Core member token for the Mini App |
| `/api/miniapp/*` | Telegram-only helpers (see [docs/Platform/swagger.yaml](docs/Platform/swagger.yaml)) |

Product APIs: `{VITE_NAHSENAS_CORE_BASE_URL}/api/*` (Core OpenAPI).

## Documentation

- [docs/Platform/SYSTEM_DESIGN.md](docs/Platform/SYSTEM_DESIGN.md) — direct-Core architecture
- [docs/Platform/TECHNICAL.md](docs/Platform/TECHNICAL.md) — platform routes + FE map
- [docs/Platform/REFERRAL.md](docs/Platform/REFERRAL.md) — referral deep links
- [docs/Platform/CHAT_MEDIA.md](docs/Platform/CHAT_MEDIA.md) — chat media (Core `/chat/media*`)
- [docs/Platform/TESTING.md](docs/Platform/TESTING.md) — test coverage
- [docs/Platform/swagger.yaml](docs/Platform/swagger.yaml) — Telegram-only OpenAPI
- [docs/Core/](docs/Core/) — upstream Core contracts (read-only copies)

Integration contract default: **6.6.0** (`NAHSENAS_CONTRACT_VERSION`).

## Local development (Docker)

```bash
cp .env.docker .env
make up-build
make migrate
make test
```

Required Mini App / Core env (browser-reachable Core host):

```env
NAHSENAS_CORE_BASE_URL=http://172.17.0.1:8093
NAHSENAS_CORE_ASSET_URL=http://localhost:8093
NAHSENAS_CONTRACT_VERSION=6.6.0
VITE_NAHSENAS_CORE_BASE_URL=http://localhost:8093
VITE_NAHSENAS_REALTIME_HOST=localhost
VITE_NAHSENAS_REALTIME_PORT=8080
VITE_NAHSENAS_REALTIME_SCHEME=http
VITE_NAHSENAS_REALTIME_AUTH_ENDPOINT=http://localhost:8093/api/broadcasting/auth
NAHSENAS_TELEGRAM_INTEGRATION_SECRET=test-telegram-secret
```

Production: use `VITE_NAHSENAS_REALTIME_PORT=443` (Reverb proxied at `/app` on the Core HTTPS domain). See [`.env.production.example`](.env.production.example).

Telegram platform listens on port **18762**.

### Production deploy

```bash
git fetch origin && git reset --hard origin/main && set -a && source .env && set +a && make prod-up-build && make prod-setup
```

`prod-up-build` auto-runs a **safe** image/build-cache prune (never volumes). Disk hygiene: [docs/Platform/TECHNICAL.md §7](docs/Platform/TECHNICAL.md) and Core [v4.2.1](docs/Core/platform-integration/releases/v4.2.1.md).

## Artisan

```bash
php artisan telegram:set-webhook
php artisan telegram:set-commands
```

## Tests

```bash
make test
# or
docker compose exec php php artisan test
```
