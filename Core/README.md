# Nahsenas Core (`anon-chat-core`)

Full-stack core for **Nahsenas** — multi-channel anonymous/social chat (Bale, Telegram, Web). **Laravel 13** API (PHP 8.3+, MySQL, Redis, Sanctum) plus a **React 19** member and admin Web SPA (Vite, Tailwind CSS v4, i18n).

This README is the entry point for developers. Product rules, architecture, and API contracts live in the documents listed below.

---

## Documentation

Full index: **[docs/README.md](docs/README.md)**

| Document | Audience | What it covers |
|----------|----------|----------------|
| [docs/business/BUSINESS.md](docs/business/BUSINESS.md) | Product, clients, ops | Vision, business rules, member journeys, full API catalog (business view), KPIs, glossary |
| [docs/engineering/SYSTEM_DESIGN.md](docs/engineering/SYSTEM_DESIGN.md) | Engineers | Integration architecture, auth model, data merge, outbound webhooks |
| [docs/platform-integration/PLATFORM_INTEGRATION.md](docs/platform-integration/PLATFORM_INTEGRATION.md) | Platform integrators | How to build Bale/Telegram messenger services against core |
| [docs/platform-integration/CONTRACT.md](docs/platform-integration/CONTRACT.md) | Platform integrators | Integration contract semver, compatibility, headers |
| [docs/platform-integration/RELEASE_NOTES.md](docs/platform-integration/RELEASE_NOTES.md) | Platform integrators | Changelog — when integrators must update |
| [docs/engineering/TECHNICAL.md](docs/engineering/TECHNICAL.md) | Engineers | Architecture, layering, database, services, config, **capacity planning (§28)** |
| [docs/engineering/MONITORING.md](docs/engineering/MONITORING.md) | Engineers | Prometheus metrics, Grafana dashboards, Loki logs, bottleneck playbook |
| [docs/engineering/TESTING.md](docs/engineering/TESTING.md) | Engineers | Test domains, auth patterns, coverage commands |
| [docs/openapi/swagger.yaml](docs/openapi/swagger.yaml) | Integrators | OpenAPI 3.0 — request/response schemas for HTTP endpoints |
| [.env.example](.env.example) | Developers | Environment variable template for bare-metal / host PHP |
| [.env.docker](.env.docker) | Developers | Environment template used by Docker Compose and `make` targets |

---

## Current scope

The v1 core slice includes member APIs, admin APIs, and matching Web UI pages. Bale/Telegram are integrated via **external platform services** (secret + async webhook — see [docs/platform-integration/PLATFORM_INTEGRATION.md](docs/platform-integration/PLATFORM_INTEGRATION.md)). The Web SPA uses **Laravel Reverb** (WebSockets via Laravel Echo) for real-time notifications, chat, inbox, read receipts, reactions, and random-match status; HTTP polling remains as a disconnect fallback.

| Area | API | Web SPA | Notes |
|------|-----|---------|-------|
| Phone OTP auth (`/api/auth/phone/*`) | Done | Login | Debug OTP in `local` only |
| Account (Web dev login / platform link) | Done | Dev seed picker | `POST /api/account/login` Web-only, local/testing |
| Platform integration auth | Done | — | Secret + `X-Acting-External-User-Id`; `PUT /api/account/platform-sync`; `POST /api/account/member-token` (Mini App direct REST) |
| Profile, onboarding, avatar, public profile | Done | `/profile`, `/onboarding` | |
| Verification | Done | `/verification` | |
| Locations (provinces & cities) | Done | Used across forms | |
| Plans (catalog, current snapshot, purchase) | Done | `/plans` | Subscription catalog + BluePay purchase; webhook activates plan |
| Admin plans | Done | `/admin/plans` | Plan / price / entitlement CRUD; grant / revoke |
| Random match queue + chat | Done | `/match`, `/chat` | Free queue join + filters (FeatureGate) |
| Discovery browse | Done | `/discover` | Paginated, all pages free; volume capped by plan quota |
| AI Match daily list | Done | `/ai-match` | Tag-scored daily list; first list rank #1 photo free; unlock is free (FeatureGate) |
| Direct chat requests | Done | `/requests` | `GET /pending` + max 3 outgoing pending |
| Direct chat (instant message) | Done | Discovery profile | `POST /api/direct-chat/messages` |
| Anonymous link (guest + member) | Done | `/l/:slug`, `/anonymous-link` | |
| Referrals | Done | `/referral` | |
| Notifications & preferences | Done | `/notifications` | WebSocket push + poll fallback; read/reaction mutations via WS whispers |
| Safety (block / unblock) | Done | — | |
| Member settings | Done | `/settings` | Includes self-delete + exit survey (contract 6.7.0) |
| Admin panel | Done | `/admin/*` | Economy, members, reports, broadcasts, analytics, account-deletion survey |
| Bale / Telegram | External services | — | [docs/platform-integration/PLATFORM_INTEGRATION.md](docs/platform-integration/PLATFORM_INTEGRATION.md) |

---

## Prerequisites

**Docker workflow (recommended)**

- Docker and Docker Compose
- `make`

**Bare-metal workflow (optional)**

- PHP 8.3+, Composer
- MySQL 8
- Redis (queue + cache)
- Node.js + pnpm/npm (frontend assets via Vite)

---

## Local development (Docker)

The stack runs in containers: **nginx** (HTTP), **PHP-FPM**, **Reverb** (WebSockets on port 8080), **queue workers** (one container running `php artisan queue:workers` — dedicated consumers per action queue), **MariaDB**, **Redis**. The app is mounted from the repo; Laravel reads `.env` synced from `.env.docker`. See [docs/engineering/TECHNICAL.md §18](docs/engineering/TECHNICAL.md#18-background-jobs-and-scheduling) for queue names and worker counts.

### First-time setup

```bash
make setup
```

This will:

1. Build images and start services (`docker compose up -d --build`)
2. Copy `.env.docker` → `.env` (`make env-sync`)
3. Ensure storage directories exist and run `migrate:fresh --seed`
4. Install frontend dependencies and run `npm run build`

If `APP_KEY` is empty, generate it after the stack is up:

```bash
make key-generate
```

### Day-to-day commands

| Command | Purpose |
|---------|---------|
| `make up` | Start services |
| `make down` | Stop and remove containers |
| `make logs` | Follow all service logs |
| `make reverb-logs` | Follow Reverb WebSocket server logs |
| `make ps` | List running services |
| `make shell` | Shell in the PHP container |
| `make artisan cmd="…"` | Run Artisan (e.g. `make artisan cmd="route:list"`) |
| `make migrate` | Run migrations |
| `make seed` | Run seeders |
| `make test` | Run the test suite in the PHP container |
| `make npm-install` | Install frontend deps in the PHP container |
| `make npm-build` | Production-build frontend assets |
| `make help` | List all Make targets |
| `make monitoring-urls` | Print Grafana/Prometheus URLs |

**URLs**

- Application (nginx + SPA): **http://localhost:8093**
- Reverb WebSocket: **ws://localhost:8080** (see `REVERB_*` / `VITE_REVERB_*` in [.env.docker](.env.docker))
- API routes: `/api/…` — see [routes/api.php](routes/api.php) and [routes/admin.php](routes/admin.php)
- Health check: `GET /up` (not under `/api`)
- **Monitoring:** Grafana http://localhost:3000, Prometheus http://localhost:9090 — see [docs/engineering/MONITORING.md](docs/engineering/MONITORING.md)

**Member SPA routes** (React Router): `/`, `/discover`, `/ai-match`, `/match`, `/chat`, `/plans`, `/profile`, `/verification`, `/requests`, `/referral`, `/anonymous-link`, `/notifications`, `/settings`, `/login`, `/onboarding`, public anonymous compose at `/l/:slug`.

**Admin SPA routes:** `/admin`, `/admin/members`, `/admin/members/:userId` (Customer 360: Overview / Analytics / …), `/admin/members/analytics` (fleet), `/admin/reports`, `/admin/economy/*`, `/admin/tags`, `/admin/locations`, `/admin/settings`, `/admin/broadcasts`.

In **local** env, the login page can list seeded Web accounts via `GET /api/dev/seed-logins`.

Adjust database or app settings in [.env.docker](.env.docker), then `make env-sync` and restart if needed (`make restart`).

### Frontend hot reload (Docker)

After `make setup`, run Vite inside the PHP container for HMR while nginx serves the API:

```bash
make shell
npm run dev
```

Rebuild production assets after UI changes when not using the dev server:

```bash
make npm-build
```

Theme and i18n conventions: [docs/engineering/TECHNICAL.md §25](docs/engineering/TECHNICAL.md#25-web-spa-and-theming).

### Production deployment

Use `docker-compose.prod.yml` overrides for production tuning (Opcache, FPM pool, MariaDB, Redis memory, queue worker counts, nginx `worker_connections`). See [docs/engineering/TECHNICAL.md §28 — Capacity planning](docs/engineering/TECHNICAL.md#28-capacity-planning) for the current production reference (**4 vCPU / 8 GB**), load-test expectations, disk hygiene (contract **4.2.1**), and the 50k WebSocket scale target.

Canonical deploy (safe image prune runs automatically after `prod-up-build`; never use local `make setup` on the server):

```bash
cd /var/www/anon-chat-core && git pull && set -a && source .env && set +a \
  && make prod-up-build && make prod-setup
```

Optional Reverb scale:

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --scale reverb=4
```

Monitor `core_realtime_broadcast` queue depth — see [docs/engineering/MONITORING.md](docs/engineering/MONITORING.md). Do **not** free disk with `docker volume prune` (can destroy `db_data`).

---

## Local development (host PHP, no Docker)

Use this when you run PHP, MySQL, and Redis directly on your machine.

```bash
composer install
cp .env.example .env
php artisan key:generate
pnpm install   # or npm install
```

Set `DB_*` and `REDIS_*` in `.env` to your local services, then:

```bash
php artisan migrate --seed
npm run build
```

Run the API, queue worker, Reverb, logs, and Vite together:

```bash
composer run dev
```

Or run processes separately:

```bash
php artisan serve
php artisan reverb:start
php artisan queue:work --queue=core_realtime_broadcast,core_matching_random_match_process,core_integration_webhook_dispatch,core_direct_request_expire,core_admin_broadcast_deliver
npm run dev
```

See [docs/engineering/TECHNICAL.md §22](docs/engineering/TECHNICAL.md#22-local-setup-and-operations) for Sanctum and operational notes.

---

## Testing

```bash
php artisan test
npm run test:run    # Vitest — chat lib unit tests (resources/js/**/*.test.ts)
```

See [docs/engineering/TESTING.md](docs/engineering/TESTING.md).

Tests use **PHPUnit** via Laravel’s `php artisan test`. The suite does **not** need MySQL or Redis running: `phpunit.xml` uses **SQLite in-memory**, `CACHE_STORE=array`, `NAHSENAS_READ_MODEL_STORE=array`, and `QUEUE_CONNECTION=sync`.

Migrations in tests load from **`database/schema/sqlite-schema.sql`** (fast schema dump) instead of running every migration file. After you change migrations, regenerate the dump:

```bash
make test-schema   # Docker
# or on the host (after migrate:fresh on a temp sqlite file):
# php artisan schema:dump --database=sqlite
```

`make test` clears Laravel caches first so Docker `.env` / cached config does not override the testing SQLite setup.

### Run all tests

**In Docker** (matches CI-style container environment):

```bash
make test
```

**On the host** (after `composer install`):

```bash
php artisan test
# or
composer test
# or
./vendor/bin/phpunit
```

### Run a subset

```bash
php artisan test --filter=AccountLoginTest
php artisan test tests/Feature/Discovery/DiscoveryListTest.php
php artisan test tests/Feature/Admin
./vendor/bin/phpunit --testsuite=Feature
```

### What is covered today

Domain scenarios are implemented as **Feature** tests (HTTP or service integration). The **Unit** suite only contains Laravel’s placeholder example.

| Test class | Scenario | What it asserts |
|------------|----------|-----------------|
| `AccountLoginTest` | Web dev login | Web `POST /api/account/login`; Bale rejected |
| `AccountLoginTest` | Auth guard | `GET /api/account/me` without token returns 401; integration auth works |
| `Integration/*` | Platform integration | Register, sync, webhooks, platform-sync endpoint |
| `PhoneAuthTest` | Phone OTP | Send/verify/resend codes; register new user; production hides debug OTP |
| `RandomMatchFilterPricingTest` | Queue join | Filters are free (FeatureGate); join still records filter lines |
| `MemberActionPricingTest` | Social action gating | Likes / DM / boost consume plan quotas (`plan.quota_exceeded` / `plan.access_denied`) |
| `RandomMatcherTest` | Matching engine | Pairs compatible queue entries and creates active `chat_sessions` |
| `LocationListTest` | Locations API | Seeded provinces list, cache refresh, cities by `province_id` |
| `ChatFlowTest` | Messaging | Send and list messages in an active session |
| `Discovery/DiscoveryListTest` | Discovery browse | Free pagination, period feed, meta endpoint |
| `ChatRequest/DirectRequestFlowTest` | Direct requests | Send + accept creates active chat session |
| `DirectChat/DirectChatFlowTest` | Direct chat | Instant message opens `DirectChat` session |
| `AnonymousLink/AnonymousLinkGuestAndMemberTest` | Anonymous link | Guest send + member inbox |
| `Referral/ReferralAchievementTest` | Referrals | Apply referral code |
| `Verification/VerificationFlowTest` | Verification | Submit verification flow |
| `Notification/NotificationFeedTest` | Notifications | List feed and mark read |
| `Safety/BlockMemberTest` | Safety | Block and list blocked members |
| `Admin/AdminAuthTest` | Admin auth | Login, access control, `is_admin` on `/account/me` |
| `Admin/AdminEconomyTest` | Admin economy | Revenue report, plan-related admin surfaces |
| `Admin/AdminSettingsTest` | Admin settings | Seeded product defaults |
| `Admin/AdminMemberTest` | Admin members | Search, suspend, restore, suspend ends sessions |
| `Admin/AdminSessionTest` | Admin sessions | Force-end active chat |
| `Admin/AdminAnalyticsTest` | Admin analytics | Overview response shape |
| `Admin/AdminMemberUserAnalyticsTest` | Customer 360 Analytics | Per-member analytics payload + range validation |
| `ExampleTest` | Smoke | `GET /` returns 200 |
| `Unit/ExampleTest` | Scaffold | Placeholder only — not domain coverage |

More detail: [docs/engineering/TESTING.md](docs/engineering/TESTING.md).

---

## Project layout (quick reference)

| Path | Role |
|------|------|
| `app/Http/Controllers/Api/` | Thin HTTP adapters (member + admin) |
| `app/Services/` | Business logic |
| `app/DTO/`, `app/Http/Requests/Api/`, `app/Http/Resources/` | Input/output mapping |
| `database/migrations/`, `database/seeders/` | Schema and seed data |
| `routes/api.php`, `routes/admin.php` | Public and admin API routes |
| `resources/js/` | React SPA — pages, components, API client, i18n, theme |
| `resources/css/app.css` | Tailwind v4 + theme CSS variables |
| `resources/views/app.blade.php` | SPA shell (Vite entry) |
| `tests/Feature/` | Integration / API tests |
| `docker-compose.yml`, `Makefile`, `Dockerfile` | Containerized local stack |

---

## License

Application code follows the project’s license terms. Laravel framework components remain under the [MIT license](https://opensource.org/licenses/MIT).
