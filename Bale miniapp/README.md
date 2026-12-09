# Nahsenas Bale Platform

Bale messenger integration for Nahsenas (clone of the Telegram platform) plus its React **Mini App**.

This service does **not** use Docker. It is a plain Laravel 13 app meant for:

- **Local:** `php artisan serve` + `pnpm run dev` (mock Mini App)
- **Iranian cPanel:** upload built files; no SSH / `queue:work` / Redis required

[`anonTelegramPlatform`](../anonTelegramPlatform/) is the source of truth for product logic and Mini App UI. This repo only changes messenger identity (Bale Bot API + Mini App SDK) and hosting.

Core already has first-class `Platform::Bale`. **Do not change Core code.** On Core, set:

```env
NAHSENAS_BALE_INTEGRATION_SECRET=test-bale-secret   # same value as this service
NAHSENAS_BALE_WEBHOOK_URL=http://host.docker.internal:18764/webhook   # local
# production: https://your-bale-host.ir/webhook
```

Local Mini App identifies itself as Bale: `X-Platform: bale`, RPC `platform: "bale"`, `PUT /api/account/active-platform` with `"Bale"`.

## Endpoints

| Route | Purpose |
|-------|---------|
| `POST /webhook` | Inbound webhooks from Nahsenas Core |
| `POST /bale/webhook` | Inbound updates from Bale Bot API (`https://tapi.bale.ai`) |
| `POST /api/auth/bale` | Mint Core member token for the Mini App |
| `/api/miniapp/*` | Bale-only helpers (photos, presence, support, referral share) |
| `GET /internal/setup/migrate?token=` | One-shot migrate (only if `SETUP_TOKEN` is set) |

Product APIs: `{VITE_NAHSENAS_CORE_BASE_URL}/api/*` (Core OpenAPI). Mini App realtime is **Core Reverb**, not this host.

## Hosting notes (cPanel, no Redis, no SSH)

This platform does **not** run its own WebSocket server. Queues default to `sync` (jobs run inside the HTTP request). Cache and sessions use the **database** driver.

Requirements:

- PHP **8.3 or 8.4** (MultiPHP in cPanel)
- Extensions: `curl`, `mbstring`, `pdo_mysql`, `openssl`, `fileinfo`, `tokenizer`, `xml`, `bcmath`; `sockets` recommended (bot product RPC to Core)
- MySQL / MariaDB
- Document root = `public/` (otherwise root `.htaccess` rewrites into `public/`)
- HTTPS on **port 443** (Bale webhooks)

Build on your laptop, then upload:

```bash
composer install --no-dev --optimize-autoloader
# set production VITE_* in .env first
pnpm install --frozen-lockfile
pnpm run build
```

Upload the tree (including `vendor/` and `public/build/`). Put `.env` on the host. Make `storage/` and `bootstrap/cache` writable.

Migrate without SSH — pick one:

1. Import [`database/schema/mysql-schema.sql`](database/schema/mysql-schema.sql) in phpMyAdmin
2. Or set `SETUP_TOKEN`, open `https://your-host/internal/setup/migrate?token=…`, then **unset** `SETUP_TOKEN`

Register the Bale webhook from a machine that can reach `tapi.bale.ai`:

```bash
php artisan bale:set-webhook --url=https://your-host/bale/webhook
```

## Local development

Uses the same Docker MySQL as adsPlatformPanel (`127.0.0.1:3306`, user `admin`). Database name: `anon_bale_platform` (created by `make setup`).

```bash
cp .env.example .env
make setup
make serve          # http://localhost:18764
# optional HMR:
make frontend-dev   # http://localhost:5173
```

`VITE_BALE_MOCK=true` skips the Bale SDK and uses a mock WebApp (same as Telegram local mock). Point `NAHSENAS_*` / `VITE_NAHSENAS_*` at a running Core (`localhost:8093` / Reverb `:8080`).

```bash
make test
# needs PHP pdo_sqlite (php8.4-sqlite3). Feature tests use in-memory SQLite.
pnpm test
```

## Documentation

- [docs/Platform/SYSTEM_DESIGN.md](docs/Platform/SYSTEM_DESIGN.md)
- [docs/Platform/TECHNICAL.md](docs/Platform/TECHNICAL.md)
- [docs/bale-bot-doc.html](docs/bale-bot-doc.html) / [docs/bale-miniapp-doc.html](docs/bale-miniapp-doc.html)
- [docs/Core/](docs/Core/) — upstream Core contracts (read-only copies)

Bale Bot API base: `https://tapi.bale.ai/bot<token>/`. Mini App SDK: `https://tapi.bale.ai/miniapp.js` → `window.Bale.WebApp`. Deep links: `https://ble.ir/<bot>?startapp=`.
