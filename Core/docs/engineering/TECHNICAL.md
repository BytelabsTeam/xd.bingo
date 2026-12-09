# Nahsenas Core — Technical Documentation

| | |
|---|---|
| **Project** | `anon-chat-core` |
| **Product** | Nahsenas — multi-channel social chat (Bale / Telegram / Web) |
| **Stack** | PHP 8.3+, Laravel 13, MySQL 8, Redis, Laravel Sanctum |
| **Spec** | [BUSINESS.md](../business/BUSINESS.md) (product & business rules) |
| **System design** | [SYSTEM_DESIGN.md](SYSTEM_DESIGN.md) |
| **Platform integrators** | [PLATFORM_INTEGRATION.md](../platform-integration/PLATFORM_INTEGRATION.md) |
| **Testing** | [TESTING.md](TESTING.md) |
| **Monitoring** | [MONITORING.md](MONITORING.md) |
| **API contract** | [swagger.yaml](../openapi/swagger.yaml) (OpenAPI 3.0) |

---

## Table of contents

1. [Executive summary](#1-executive-summary)
2. [Scope and non-goals](#2-scope-and-non-goals)
3. [Technology stack](#3-technology-stack)
4. [Architecture overview](#4-architecture-overview)
5. [Project structure](#5-project-structure)
6. [Layering and design rules](#6-layering-and-design-rules)
7. [Authentication](#7-authentication)
8. [Database design](#8-database-design)
9. [Domain vocabulary (enums)](#9-domain-vocabulary-enums)
10. [HTTP API reference](#10-http-api-reference)
11. [Application services](#11-application-services)
12. [DTOs, Form Requests, and Resources](#12-dtos-form-requests-and-resources)
13. [Platform integration contracts](#13-platform-integration-contracts)
14. [Random match system](#14-random-match-system)
15. [Wallet and coin economy](#15-wallet-and-coin-economy)
16. [Chat sessions and messaging](#16-chat-sessions-and-messaging)
17. [Locations (countries, provinces & cities)](#17-locations-countries-provinces--cities)
18. [Background jobs and scheduling](#18-background-jobs-and-scheduling)
19. [Read models and caching](#19-read-models-and-caching)
20. [Configuration](#20-configuration)
21. [Error handling](#21-error-handling)
22. [Local setup and operations](#22-local-setup-and-operations)
23. [Testing](#23-testing)
24. [Extension points](#24-extension-points)
25. [Web SPA and theming](#25-web-spa-and-theming)
26. [Monitoring and observability](#26-monitoring-and-observability)
27. [Real-time (Laravel Reverb)](#27-real-time-laravel-reverb)

---

## 1. Executive summary

**Nahsenas Core** is the single backend API for the Nahsenas product. All client applications (Bale bot/mini-app, Telegram bot/mini-app, Web) are thin UIs: they call this API for every member action. Business logic lives in **service classes**; HTTP controllers are thin adapters.

This repository implements the **v1 core** slice of the product:

- Account login and platform linkage (Sanctum tokens)
- Member profile and global locations (countries → provinces → cities)
- Wallet (balance, ledger, spend quotes)
- Random match queue with **billable filters** (age, province, city)
- 1:1 chat for random-match sessions
- **Platform integration** — Bale/Telegram via external services (secret + async webhook); no in-repo messenger clients
- **Real-time Web** — Laravel Reverb + Echo for notifications, chat, inbox, read receipts, reactions, match status

Data is stored in **MySQL** (source of truth). **Redis** (or array cache in tests) backs queue metadata, Reverb scaling, and small read models for hot paths.

---

## 2. Scope and non-goals

### Implemented in this codebase

| Area | Status |
|------|--------|
| `Account.*` (login, logout, me, active platform, link platform) | Done |
| `Profile.*` (get, update) | Done |
| `Location.*` (provinces, cities) | Done |
| `Wallet.*` (balance, transactions, coin rate, spend quote) | Done |
| `Wallet` coin purchase + dynamic coin plans (BluePay gateway) | Done |
| `RandomMatch.*` (join, leave, status, reveal) | Done |
| `Chat.*` (active, end, messages) for random match | Done |
| Admin panel, discovery browse, direct requests, anonymous link, referrals | Done (member Web SPA + APIs) |
| WebSockets / Reverb realtime to Web SPA | Done ([§27](#27-real-time-laravel-reverb)) |
| Web Push (PWA background notifications) | Done when `NAHSENAS_WEB_PUSH_ENABLED=true` |
| Bale / Telegram integration | **External services** ([PLATFORM_INTEGRATION.md](../platform-integration/PLATFORM_INTEGRATION.md)) |

### Product document

Full business rules, future features, and KPIs are in [BUSINESS.md](../business/BUSINESS.md). This document describes **how the current code implements** those rules where applicable.

---

## 3. Technology stack

| Component | Choice | Notes |
|-----------|--------|-------|
| Runtime | PHP ^8.3 | `readonly` classes, backed enums |
| Framework | Laravel ^13.8 | `bootstrap/app.php` routing, no `RouteServiceProvider` |
| Database | **MySQL 8** | InnoDB, `utf8mb4_unicode_ci` |
| Auth | **Laravel Sanctum** | Personal access tokens on `User` |
| Queue | Redis (recommended) or database | `QUEUE_CONNECTION` |
| Cache / read models | Redis (prod) / array (tests) | `NAHSENAS_READ_MODEL_STORE` |
| API docs | OpenAPI 3 | [swagger.yaml](../openapi/swagger.yaml) |
| Web SPA | React 19, Vite, Tailwind CSS v4 | `resources/js/`, `resources/css/app.css` — see [§25](#25-web-spa-and-theming) |

**Composer packages (runtime):** `laravel/framework`, `laravel/sanctum`, `laravel/tinker`.

---

## 4. Architecture overview

### Request flow

```mermaid
flowchart LR
  Client[Bale / Telegram / Web] --> API[HTTP API /api/*]
  API --> FR[Form Requests]
  API --> Ctrl[Controllers]
  Ctrl --> DTO[DTOs]
  DTO --> Svc[Services]
  Svc --> DB[(MySQL)]
  Svc --> Cache[(Redis / Cache)]
  Svc --> Jobs[Queue Jobs]
  Svc --> Res[API Resources]
  Res --> Client
  Svc --> IntDisp[IntegrationEventDispatcher]
  IntDisp --> Webhook[Outbound webhooks]
```

### Principles

1. **Services own business logic** — no validation or auth inside services (except when auth *is* the use case). Controllers pass an authenticated `User` and validated input.
2. **Form Requests** validate HTTP input only.
3. **DTOs** carry typed input into services (decoupled from HTTP).
4. **API Resources** shape JSON output (services return Resources where applicable).
5. **Contracts** for internal abstractions (message delivery channel, queue engine); platform messengers are **external**.
6. **Polymorphism via PHP enums** — canonical business types from BUSINESS.md §3.

---

## 5. Project structure

```
anon-chat-core/
├── app/
│   ├── Contracts/          # Interfaces (Messaging, Matching, Safety, …)
│   ├── DTO/                # Value objects for service inputs
│   ├── Enums/              # Business type enums
│   ├── Exceptions/         # BusinessRuleException, InsufficientBalanceException
│   ├── Http/
│   │   ├── Controllers/Api/
│   │   ├── Requests/Api/   # Form validation
│   │   └── Resources/      # JSON response shaping
│   ├── Jobs/               # Async: matcher; integration webhook retries on failure
│   ├── Models/             # Eloquent models
│   ├── Providers/          # DI bindings (mocks → contracts)
│   └── Services/           # Application / domain services
├── bootstrap/app.php       # Routes, exception rendering
├── config/nahsenas.php       # Product-specific config
├── database/
│   ├── data/iran_provinces.json
│   ├── migrations/
│   └── seeders/
├── routes/api.php
├── tests/Feature/
├── BUSINESS.md             # Product specification
├── swagger.yaml            # OpenAPI spec
└── TECHNICAL.md            # This file
```

---

## 6. Layering and design rules

### Controllers (`app/Http/Controllers/Api`)

- Resolve `User` from `auth:sanctum` where required.
- Run **Form Request** validation.
- Map validated data to **DTOs** (when used).
- Call one service method.
- Return `response()->json($resource)` or status codes.

**No** business rules in controllers.

### Form Requests (`app/Http/Requests/Api`)

| Class | Purpose |
|-------|---------|
| `AccountLoginRequest` | Platform + external user id |
| `SetActivePlatformRequest` | Platform enum |
| `LinkPlatformRequest` | Link another channel |
| `ProfileUpdateRequest` | Profile fields |
| `RandomMatchJoinRequest` | Match preference + filters |
| `RandomMatchRevealRequest` | Session id |
| `WalletSpendQuoteRequest` | Spend reason + filter context |
| `ChatSendMessageRequest` | Session + message payload |
| `ChatEndRequest` | Session id |

### Services (`app/Services`)

Organized by bounded context:

| Namespace | Classes |
|-----------|---------|
| `Account` | `PlatformAccountService`, `AccountQueryService` |
| `Profile` | `ProfileService`, `ProfilePhotoService` (multi-photo gallery: onboarding + post-onboarding `/profile/photos*`), `PublicProfileService` |
| `Location` | `LocationService` |
| `Wallet` | `WalletService`, `WalletQueryService` |
| `Payment` | `PaymentService`, `CoinPlanService`, `PaymentGatewayManager`, `Gateways\BluePayGateway` |
| `Matching` | `RandomMatchService`, `RandomMatchPricingService`, `RandomMatcher`, `RedisRandomQueueEngine`, `MatchScoreService`, `TagMatchService` (delegates overlap math to `MatchScoreService`) |
| `Ai` | `AiOnboardingService`, `OpenAiRegistrationProvider`, `LogAiRegistrationProvider`, `CityResolutionService` |
| `FaceDetection` | `FaceDetectorClient` (MediaPipe sidecar HTTP client for sync profile/avatar face gate + admin gallery re-scan) |
| `Tags` | `TagService`, `TagAssignmentService`, `TagResolutionService` (catalog `tag_id` + specific name) |
| `DirectRequest` | `DirectRequestService` |
| `DirectChat` | `DirectChatService` |
| `Chat` | `ChatService`, `DirectMessageSessionResolver` |
| `Account` | `IntegrationMemberSyncService`, `PlatformAccountService`, `AccountQueryService` |
| `Integration` | `IntegrationConfig`, `IntegrationEventDispatcher`, `IntegrationWebhookClient` |
| `Messaging` | `IntegrationMessageDeliveryChannel` |
| `ReadModels` | `RedisReadModelStore` |

### Dependency injection (`app/Providers/AppServiceProvider.php`)

| Contract | Implementation (v1) |
|----------|---------------------|
| `AiRegistrationProviderInterface` | `OpenAiRegistrationProvider` or `LogAiRegistrationProvider` (`nahsenas.ai_provider`; default `log`) |
| `MessageDeliveryChannelInterface` | `IntegrationMessageDeliveryChannel` |
| `RandomQueueEngineInterface` | `RedisRandomQueueEngine` |
| `PaymentGatewayInterface` | Resolved by `PaymentGatewayManager` from a config-driven registry (`BluePayGateway`; default `nahsenas.payment.default`) |

Platform messengers are **not** bound in core — see [PLATFORM_INTEGRATION.md](../platform-integration/PLATFORM_INTEGRATION.md).

---

## 7. Authentication

### Web (Sanctum)

1. `POST /api/auth/phone/*` — OTP verify; register requires `display_name`, `gender`, `birth_date` (`YYYY-MM-DD`, past, after `1925-01-01`, **at least 16 years old** — contract **6.8.0**).
2. Web `/login` chat: OTP → name → birth date → gender → register → AI onboarding in the same thread.
3. Sanctum token on protected routes.
4. `POST /api/account/logout` revokes token.

### Platform integration (no Sanctum for bots)

1. `Authorization: Bearer {platform_secret}` — maps to Bale or Telegram in `config/nahsenas.php`.
2. `X-Acting-External-User-Id` (or `X-Acting-User-Id`) — member acted upon.
3. Optional JSON `member_sync` — register/sync per [SYSTEM_DESIGN.md](SYSTEM_DESIGN.md).
4. Middleware `auth.member` accepts **either** Sanctum **or** integration credentials.

`PUT /api/account/platform-sync` — integration-only explicit sync.

`POST /api/account/member-token` — integration-only mint of **full** Sanctum member token for Mini App direct Core REST (same `api` token as Web OTP; no expiry; re-mint does not revoke prior tokens). Mini App clients send `X-Platform` on member requests (middleware `request.platform`).

`POST /api/realtime/token` — integration-only mint of scoped **realtime bridge** Sanctum token for Mini App WebSocket clients (`realtime:connect` ability; **no expiry** — `expires_at` is `null`, contract **5.0.0**). Re-mint revokes prior bridge tokens. Bridge tokens pass `member.api` scope checks for `GET /api/realtime/config` and `POST /api/broadcasting/auth` only. Member product work uses WS `client-member-rpc` (and chat whispers), not REST.

`POST /api/account/login` — **Web only**, `local`/`testing` environments (dev seed picker).

### Protected routes

Member routes use `auth.member` + `account.active` except public auth, locations, guest anonymous send, and `PUT /api/account/platform-sync` (uses `auth.integration`).

### Member identity

- **`users`** — canonical sparse profile (nullable fields).
- **`user_platforms`** — per-platform snapshot + `platform_metadata` (not exposed in profile APIs v1).

---

## 8. Database design

### Engine and conventions

- **MySQL 8**, normalized schema.
- Primary keys: `BIGINT` auto-increment on most tables; `wallets.user_id` is PK/FK.
- Status/type columns: `VARCHAR(32)` in DB, cast to **PHP enums** in models.
- Immutable ledger: `coin_transactions` (no updates/deletes in application code).

### Entity relationship (core tables)

```mermaid
erDiagram
  provinces ||--o{ cities : contains
  provinces ||--o{ users : profile_province
  cities ||--o{ users : profile_city
  users ||--o| wallets : has
  users ||--o{ user_platforms : links
  users ||--o{ coin_transactions : ledger
  users ||--o{ random_match_queue_entries : queue
  users ||--o{ chat_sessions : member
  chat_sessions ||--o{ chat_messages : messages
  random_match_filter_types ||--o{ random_match_filter_prices : prices
  member_search_filter_types ||--o{ member_search_filter_prices : prices
  random_match_queue_entries ||--o{ random_match_queue_filters : audit
  users ||--o{ member_match_history : rematch_avoidance
```

### Table reference

| Table | Role |
|-------|------|
| `users` | Display name, gender, birth_date, province_id, city_id, bio, avatar, verification, active_platform, referral_code, onboarding, `is_beta`, `is_support` |
| `user_geos` | One row per user: quantized device lat/lng, geohash, accuracy_m, recorded_at, is_active, source (contract 11.2.0; never exposed as coordinates on APIs) |
| `user_platforms` | Unique (platform, external_user_id) → user_id |
| `countries` / `provinces` / `cities` | Global geography; Iran seeded from `database/data/iran_provinces.json`; others auto-created at AI onboarding |
| `plans` | Catalog templates (`free`/`pro`/`plus`/`ultra`); `is_free_tier` is the no-subscription fallback |
| `plan_prices` | IRR list prices per plan × duration (`1_month` / `6_months` / `1_year`) plus discount |
| `plan_entitlements` | Per-plan access (`denied`/`binary`/`quota`/`unlimited`) and quota limit/period |
| `member_subscriptions` | Account-wide current/scheduled/expired/canceled rows (`source` purchase/admin/reward) |
| `plan_quota_usages` | Unique used counters per user × feature × period key |
| `random_match_filter_types` | Catalog: MatchPreference, AgeRange, Province, City |
| `random_match_filter_prices` | Historical filter price rows (filters are free under contract 7.0.0) |
| `random_match_queue_entries` | Active search state + filter snapshot |
| `random_match_queue_filters` | Audit line items per join (coins charged) |
| `member_match_history` | Pairs matched_at for cooldown |
| `ai_match_list_entries` | Daily AI Match list rows per viewer (period_date, rank, photo_visible, unlock, active_chat_backfill). Unlocked rows (`unlocked_at`) drive one-way `ai_match_cooldown_days` exclusion on later periods. |
| `chat_sessions` | 1:1 sessions (product_line, status, reveal flags) |
| `chat_messages` | Session messages |
| `personal_access_tokens` | Sanctum tokens |
| `product_settings` | Admin-configurable product keys (init wallet, discovery, matching weights, `own_tags_max_per_user`, etc.) |
| `user_reports` | Moderation reports. `DiscoveryService::reportUser` keeps **one `Open` row per (reporter, reported_user)** — a repeat submission raises `discovery.already_reported` until an admin sets `Reviewed` / `Dismissed`. No unique index; the rule lives in the service layer (contract **5.18.0**) |
| `system_broadcasts` | Admin broadcast messages |

### Migrations (order)

1. `0001_01_01_000000_create_users_table.php` — users + sessions
2. `2019_12_14_000001_create_personal_access_tokens_table.php` — Sanctum
3. `2024_01_01_000010_create_provinces_table.php`
4. `2024_01_01_000020_create_cities_table.php` — FK users → provinces/cities
5. `2024_01_01_000030_create_domain_tables.php` — platforms, wallet, queue, chat, etc.
6. `2024_01_01_000040_create_admin_support_tables.php` — admin fields, product_settings, reports, broadcasts
7. Laravel default: `cache`, `jobs`

### Seeders

| Seeder | Content |
|--------|---------|
| `IranLocationsSeeder` | Iran country + 31 provinces + full city catalog |
| `RandomMatchPricingSeeder` | Filter types; default costs: Age 5, Province 8, City 12 coins |
| `CoinRateSeeder` | Default 10,000 IRR/coin |
| `ProductSettingsSeeder` | Default product settings (init wallet, matching weights, etc.) |
| `AdminUserSeeder` | Default admin user from env |
| `DemoMatchUsersSeeder` | **local only** — 6 tagged match-preview archetypes with primary photos |
| `DemoMembersSeeder` | **local only** — ~72 diverse members (statuses, tags, photos, activity, onboarding sessions) for admin/analytics; Web logins via `seed-web-{n}` / password `12345678` |
| `TruthOrDareQuestionsSeeder` | **local only** — sample ToD questions |

Run: `php artisan migrate --seed`

### Feature flags

| Piece | Location |
|-------|----------|
| Settings keys | `features_enabled`, `games_enabled` in `product_settings` |
| Cache | `ProductSettingsService` → `Cache::rememberForever('product_settings:all')` |
| Gate | `App\Services\Features\FeatureGateService` |
| Beta bypass | `users.is_beta` |
| Admin API | `GET/PUT /admin/features`, `GET/PUT /admin/games/flags`, `GET/PUT /admin/beta-users` |
| Member error | `503` + `code: feature.disabled` + `params.feature` |

Enums: `ProductFeature`, `ProductGame`. Defaults all enabled. Matchers skip pairing when neither user is beta and the relevant flag is off.

### Support chat (contract 2.11.0)

| Item | Detail |
|------|--------|
| Product line | `ChatProductLine::Support` — one session per member (`member_one_id`), `member_two_id` null |
| Participants | Dedicated agents (`users.is_support && !is_admin`) **plus all `is_admin` users** (implicit; no sync flag required) |
| Member API | `GET /api/support/session`, `POST /api/support/messages` |
| Agent API | `GET /api/support/sessions` + existing `/api/chat/*` |
| Sender masking | Members see `sender_id: null` on all support-side messages (agents and admins) |
| Notifications | `SupportUserMessageReceived` (all participants), `SupportAgentActivity` (peer participants), `ChatMessageReceived` (member, masked) |
| Inbox fan-out | `member_chat_inbox` rows for member + all support participants per session; after upgrade run `php artisan chat:inbox-backfill` |

---

## 9. Domain vocabulary (enums)

All live under `app/Enums/` and mirror [BUSINESS.md](../business/BUSINESS.md) §3.

| Enum | Values (summary) |
|------|------------------|
| `Platform` | Bale, Telegram, Web |
| `Gender` | Male, Female, Other |
| `VerificationStatus` | Unverified, Verified |
| `MatchPreference` | Anyone, MaleOnly, FemaleOnly |
| `ChatProductLine` | AnonymousLink, RandomMatch, DirectRequest, DirectChat |
| `ChatSessionStatus` | Searching, Active, Ended |
| `MessageContentType` | Text, Media, System |
| `CoinTransactionType` | Purchase, Spend, ReferralReward, SignupBonus, AdminGrant, … |
| `CoinSpendReason` | RevealRandomMatchProfile, DiscoveryListNextPage, DiscoveryBoost, RandomMatchQueueFilters, RandomMatchQueueJoin, ChatRequestToMember, ChatRequestToVerifiedMember, DirectMessageToMember, DirectMessageToVerifiedMember, MemberSearch, … |
| `RandomMatchFilterType` | MatchPreference, AgeRange, Province, City, TagPreference |
| `RandomMatchQueueStatus` | Searching, Left, Matched |
| `ProfileVisibility` | Anonymous, Revealed |

---

## 10. HTTP API reference

**Base path:** `/api`  
**Full OpenAPI spec:** [swagger.yaml](../openapi/swagger.yaml)

### Summary by resource

| Prefix | Method | Path | Auth | Business action |
|--------|--------|------|------|-----------------|
| account | POST | `/account/login` | No | Account.Login |
| account | POST | `/account/logout` | Yes | Account.Logout |
| account | GET | `/account/me` | Yes | Account.GetMe |
| account | PUT | `/account/active-platform` | Yes | Account.SetActivePlatform |
| account | POST | `/account/link-platform` | Yes | Account.LinkPlatform |
| location | GET | `/location/provinces` | No | Location.ListProvinces |
| location | GET | `/location/cities?province_id=` | No | Location.ListCities |
| profile | GET | `/profile` | Yes | Profile.Get (own profile — includes `photos` and `tags` `{self, desired}`) |
| profile | PUT | `/profile` | Yes | Profile.Update (scalar/text fields only — not photos) |
| profile | POST | `/profile/avatar` | Yes | Profile.UploadAvatar (single avatar, multipart) |
| profile | GET | `/profile/photos` | Yes | ProfilePhoto.Index (post-onboarding gallery, ordered → `{ photos }`) |
| profile | POST | `/profile/photos` | Yes | ProfilePhoto.Store secondaries only (no face gate; contract 7.3.0) |
| profile | POST | `/profile/photos/primary` | Yes | ProfilePhoto.StorePrimary create/replace primary (face gate when on) |
| profile | POST | `/profile/photos/detect-faces` | Yes | ProfilePhoto.DetectFaces (multipart `photos[]` 1..30; no persist; soft timeout/unavailable; contract 5.28.0) |
| profile | PUT | `/profile/photos/reorder` | Yes | ProfilePhoto.Reorder (`order` full permutation; `profile.photo_order_invalid`) |
| profile | DELETE | `/profile/photos/{photo}` | Yes | ProfilePhoto.Destroy (owner-scoped; auto-promotes primary) |
| profile | POST | `/profile/photos/{photo}/primary` | Yes | ProfilePhoto.SetPrimary (requires face when gate on; syncs `avatar_path`) |
| profile | DELETE | `/profile/photos/{photo}` | Yes | ProfilePhoto.Destroy secondary only (`profile.primary_photo_not_deletable`) |
| profile | GET | `/profile/{user}` | Yes | Profile.GetPublic (another member's card — includes `tags.self` and ordered `photos`; Discovery context always — no AI Match lock) |
| ai-onboarding | POST | `/ai-onboarding/start` | Yes | AiOnboarding.Start |
| ai-onboarding | POST | `/ai-onboarding/restart` | Yes | AiOnboarding.Restart |
| ai-onboarding | POST | `/ai-onboarding/messages` | Yes | AiOnboarding.SendMessage |
| ai-onboarding | GET | `/ai-onboarding/status` | Yes | AiOnboarding.GetStatus |
| ai-onboarding | POST | `/ai-onboarding/complete` | Yes | AiOnboarding.Complete |
| ai-onboarding | POST | `/ai-onboarding/match-feedback` | Yes | AiOnboarding.MatchFeedback |
| ai-onboarding | POST | `/ai-onboarding/photos` | Yes | AiOnboarding.UploadPhoto |
| ai-onboarding | DELETE | `/ai-onboarding/photos/{photo}` | Yes | AiOnboarding.DeletePhoto |
| ai-onboarding | POST | `/ai-onboarding/photos/{photo}/primary` | Yes | AiOnboarding.SetPrimaryPhoto (optional `Accept-Language: fa\|en`) |
| ai-onboarding | POST | `/ai-onboarding/photos/skip` | Yes | Always `onboarding.photo_not_skippable` (contract 7.3.0) |
| profile | POST | `/profile/complete-onboarding` | Yes | Profile.CompleteOnboarding (alias) |
| geo | GET | `/geo/me` | Yes | Geo.Me — status only (`has_geo` / `is_active` / `stale` / `source`; no lat/lng; contract 11.2.0; RPC) |
| geo | PUT | `/geo/me` | Yes | Geo.Upsert — quantized lat/lng + geohash; soft rate-limit |
| geo | DELETE | `/geo/me` | Yes | Geo.Clear — revoke / null coordinates |
| plans | GET | `/plans` | Yes | Plan.Catalog (purchasable paid plans + computed IRR) |
| plans | GET | `/plans/me` | Yes | Plan.Me (`subscription` / `entitlements` / `remaining_quotas`) |
| plans | POST | `/plans/purchase/initiate` | Yes | Plan.InitiatePurchase `{plan_price_id}` |
| plans | GET | `/plans/purchase/{payment}` | Yes | Plan.PurchaseStatus |
| plans | POST | `/plans/purchase/{payment}/cancel` | Yes | Plan.CancelPurchase |
| payments | POST | `/payments/webhook/blupay/{token}` | No (secret token) | Payments.BluePayWebhook (server-to-server) |
| payments | POST | `/payments/webhook/mock/{token}` | No (secret token) | Payments.MockWebhook (local-only, mirrors BluePay) |
| payments | GET | `/payments/mock/{payment}` | No | Payments.MockCheckoutPage (local-only checkout page) |
| admin | GET | `/admin/economy/coin-plans` | Admin | Admin.Economy.ListCoinPlans |
| admin | POST | `/admin/economy/coin-plans` | Admin | Admin.Economy.CreateCoinPlan |
| admin | PUT | `/admin/economy/coin-plans/{coinPlan}` | Admin | Admin.Economy.UpdateCoinPlan |
| admin | DELETE | `/admin/economy/coin-plans/{coinPlan}` | Admin | Admin.Economy.DeleteCoinPlan |
| random-match | POST | `/random-match/join` | Yes | RandomMatch.JoinQueue |
| random-match | POST | `/random-match/leave` | Yes | RandomMatch.LeaveQueue |
| random-match | GET | `/random-match/status` | Yes | RandomMatch.GetStatus |
| random-match | POST | `/random-match/reveal` | Yes | RandomMatch.RevealPartnerProfile |
| ai-match | GET | `/ai-match/meta` | Yes | AiMatch.GetMeta |
| ai-match | GET | `/ai-match/list` | Yes | AiMatch.GetList — **202** while generating (poll until **200**); Redis-cached **200** until period expiry |
| ai-match | GET | `/ai-match/profile/{user}` | Yes | AiMatch.GetProfile |
| ai-match | POST | `/ai-match/unlock` | Yes | AiMatch.UnlockProfile (clears list Redis cache) |
| direct-chat | POST | `/direct-chat/messages` | Yes | DirectChat.SendMessage |
| direct-chat | POST | `/direct-chat/sessions/{session}/accept` | Yes | DirectChat.Accept |
| direct-chat | POST | `/direct-chat/sessions/{session}/reject` | Yes | DirectChat.Reject |
| chat | GET | `/chat/active` | Yes | Chat.GetActive |
| chat | GET | `/chat/sessions` | Yes | Chat.ListSessions |
| chat | GET | `/chat/sessions/{session}` | Yes | Chat.GetSession |
| chat | POST | `/chat/sessions/{session}/pin` | Yes | Chat.PinSession |
| chat | DELETE | `/chat/sessions/{session}/pin` | Yes | Chat.UnpinSession |
| chat | POST | `/chat/sessions/{session}/mute` | Yes | Chat.MuteSession |
| chat | DELETE | `/chat/sessions/{session}/mute` | Yes | Chat.UnmuteSession |
| chat | GET | `/chat/messages` | Yes | Chat.ListMessages |
| chat | POST | `/chat/messages` | Yes | Chat.SendMessage |
| realtime | POST | `/realtime/token` | I + acting user | Realtime.MintBridgeToken (Mini App scoped WS token) |
| account | POST | `/account/member-token` | I + acting user | Account.MintMemberToken (Mini App full Sanctum token for direct REST) |
| realtime | GET | `/realtime/config` | Yes | Realtime.GetConfig (Reverb connection metadata; full Sanctum or bridge token) |
| broadcasting | POST | `/broadcasting/auth` | Yes | Realtime.AuthorizeChannel (Echo private channel auth; full Sanctum or bridge token) |

**`Chat.ListMessages` query:** `session_id` (required), `per_page`, `page` (default initial/history, newest first, paginated). For lightweight polling use `after_id` (messages with `id` greater than value, ascending). For older history use `before_id` (messages with `id` less than value, newest-first batch). `after_id` and `before_id` are mutually exclusive.

### Admin API (`/api/admin/*`)

**Auth:** `POST /api/admin/auth/otp/send` + `POST /api/admin/auth/otp/verify` with platform `external_user_id` for a user where `is_admin=true`. OTP is delivered via webhook `AdminLoginOtp` to that platform link. Same Sanctum bearer token as members. All other admin routes require `auth:sanctum` + `admin` middleware. Email/password admin login was removed in contract **6.1.0**.

| Prefix | Method | Path | Business action |
|--------|--------|------|-----------------|
| admin | POST | `/admin/auth/otp/send` | Send admin login OTP to platform chat id |
| admin | POST | `/admin/auth/otp/verify` | Verify OTP → Sanctum token |
| admin | GET/POST/DELETE | `/admin/admins` | List / grant / revoke admin users |
| admin | GET/PUT | `/admin/settings` | Product settings (onboarding, referral, discovery, matching, integration, chat, ai). Onboarding group exposes `ai_onboarding_fixed_questions`, `ai_onboarding_min_tags_per_type`, `ai_onboarding_max_photos`, `ai_onboarding_photo_skippable`, `ai_onboarding_photo_analysis_enabled` (default `true`; MediaPipe face-gate kill-switch — when `false`, uploads skip face detection). Chat group exposes `chat_media_signed_url_expiry_enabled`, `chat_media_signed_url_ttl_hours`, `direct_request_max_pending_outgoing` (default 3), `direct_request_ttl_hours` (default 48). Discovery settings: exhausted cooldown minutes, impression window days, quota-period interval, active window, max list size, page size, boost duration hours. |
| admin | GET/POST | `/admin/ai-onboarding/steps` | List or create onboarding steps (kind, prompts, hardcoded messages, extraction config) |
| admin | POST | `/admin/ai-onboarding/steps/reorder` | Bulk reorder by id list |
| admin | GET/PUT/DELETE | `/admin/ai-onboarding/steps/{step}` | Read/edit/delete a single step |
| admin | POST | `/admin/ai-onboarding/steps/{step}/reset` | Reset a step's prompts/config to baked-in defaults |
| admin | POST | `/admin/ai-onboarding/reset-all` | Drop + reseed all steps to defaults |
| admin | GET/PUT | `/admin/ai-onboarding/system-prompts` | Read/edit the 6 LLM system prompts (`location`, `extract_self_soft`, `extract_desired_appearance`, `extract_desired_soft`, `profile_text_self_analysis`, `profile_text_desired_analysis`) with `{{placeholders}}` |
| admin | GET | `/admin/onboarding-gaps` | List members with incomplete onboarding, missing Self+Desired tags, or incomplete collectable tag categories (excludes admins) |
| admin | GET | `/admin/onboarding-gaps/{user}` | Onboarding-gaps detail: photos, transcript, tags, profile texts |
| admin | GET | `/admin/face-detection/members` | Paginated non-admin members with gallery photos (contract **5.30.0**) |
| admin | POST | `/admin/face-detection/scan` | Start async gallery face scan (`core_admin_face_detection_scan`); `409` if another scan is running |
| admin | POST | `/admin/face-detection/scan-avatars` | Start async orphan `avatar_path` scan (same queue/lock; contract **5.30.1**) |
| admin | GET | `/admin/face-detection/scan/{operationId}` | Poll scan progress + `invalid_photos` when completed (`scan_kind`: gallery\|avatar) |
| admin | POST | `/admin/face-detection/purge` | Hard-delete selected gallery photos (DB + `public` disk); syncs primary / `avatar_path` / `has_face_in_profile` |
| admin | POST | `/admin/face-detection/purge-avatars` | Clear orphan `avatar_path` (+ local file if unreferenced); restore gallery primary when present |
| admin | POST | `/admin/face-detection/confirm-faces` | Human override: mark gallery `face_detected=true` |
| admin | POST | `/admin/face-detection/confirm-avatar-faces` | Human override: promote orphan avatar into gallery with `face_detected=true` |
| admin | GET | `/admin/ai-onboarding/defaults` | Built-in default step + prompt definitions, including `placeholder_guide` metadata for the admin template editor |
| admin | POST | `/admin/ai-onboarding/preview` | Render a prompt with sample values without touching any session |
| admin | GET | `/admin/plans` | List plans + prices + entitlements |
| admin | PUT | `/admin/plans/{plan}` | Update plan (name, active, sort) |
| admin | PUT | `/admin/plans/{plan}/prices` | Upsert duration price |
| admin | PUT | `/admin/plans/{plan}/entitlements` | Upsert feature entitlement |
| admin | GET | `/admin/plans/members/{user}` | Member subscription snapshot |
| admin | POST | `/admin/plans/members/{user}/grant` | Admin grant subscription |
| admin | POST | `/admin/plans/members/{user}/revoke` | Admin revoke subscription |
| admin | GET | `/admin/economy/revenue-report` | Revenue aggregates by duration |
| admin | GET | `/admin/members` | Search members |
| admin | GET | `/admin/members/{user}` | Member identity (Customer 360 shell — light; no photos/tags/onboarding transcript) |
| admin | GET | `/admin/members/{user}/overview` | Overview tab: photos, tags, onboarding transcript, funnel, compact engagement |
| admin | GET | `/admin/members/{user}/analytics` | Analytics tab: per-member feature usage + behavior charts (`range=7d\|30d\|90d\|all`, contract 5.24.0) |
| admin | GET | `/admin/members/{user}/insights` | Deprecated aggregator of all Customer 360 insight sections |
| admin | GET | `/admin/members/{user}/insights/{section}` | Per-tab aggregates (`engagement`, `economy`, `referrals`, `matching`, `trust`) |
| admin | GET | `/admin/members/{user}/likes` | Paginated likes (`side=sent\|received\|matched`) + `summary` counts |
| admin | GET | `/admin/members/{user}/sessions` | Paginated session inbox rows (metadata only) |
| admin | GET | `/admin/members/{user}/sessions/{session}/messages` | Read-only transcript (soft-deleted included; admin timed-media URLs unrestricted) |
| admin | GET | `/admin/members/{user}/transactions` | Paginated wallet ledger |
| admin | GET | `/admin/members/{user}/reports` | Paginated reports (`side=filed\|received`) |
| admin | POST | `/admin/members/{user}/suspend` | Suspend account |
| admin | POST | `/admin/members/{user}/ban` | Ban account |
| admin | POST | `/admin/members/{user}/restore` | Restore account |
| admin | POST | `/admin/members/{user}/restart-onboarding-tags` | Admin.Member.RestartOnboardingTags |
| admin | POST | `/admin/members/{user}/allow-onboarding-tag-restart` | Admin.Member.AllowOnboardingTagRestart |
| admin | POST | `/admin/members/{user}/force-reonboarding` | Admin.Member.ForceReonboarding |
| admin | POST | `/admin/members/{user}/delete` | Permanently delete account (irreversible; preserves chat history for partners and financial ledger) |
| admin | GET/POST/PUT/DELETE | `/admin/account-deletion/questions*` | Dynamic exit-survey CRUD + reorder (contract 6.7.0) |
| admin | GET | `/admin/account-deletion/analytics` | Self-delete survey aggregates from answer snapshots |
| member | GET | `/account/deletion-survey` | Active exit survey + confirmation phrase |
| member | POST | `/account/delete` | Member self soft-delete after survey + `حذف` |
| admin | GET | `/admin/reports` | List user reports |
| admin | GET | `/admin/analytics/overview` | KPI overview |
| admin | GET | `/admin/analytics/members` | Member analytics snapshot (cached 15m, `v3`, contract 5.3.0) |
| admin | POST | `/admin/analytics/members/refresh` | Bust cache and rebuild member analytics (`v3`) |
| admin | GET | `/admin/analytics/members/leaderboard` | Engagement leaderboard top 50 (`range=today\|last_7d\|last_30d\|all`, cached 5m, contract 5.25.0) |
| admin | POST | `/admin/analytics/members/leaderboard/refresh` | Bust + rebuild leaderboard for the requested range |
| admin | GET/POST | `/admin/broadcasts` | List / create broadcasts |

Member routes (except login) also use `account.active` middleware — suspended/banned/deleted users receive `403` (`account.suspended`, `account.banned`, `account.deleted`).

### Customer 360 (admin member detail)

`GET /admin/members/{user}` returns a **light** `AdminMemberDetailResource`:

- **`member`** — identity fields (phone masked, wallet balance, location, referral, etc.) **without** `photos`, `tags`, or `tag_coverage`
- **`platforms`**, **`account_status`**, **`active_session`**
- **`onboarding` is omitted** — load via overview

`GET /admin/members/{user}/overview` returns:

- **`member`** — profile fields plus `avatar_url`, `photos` (`AdminUserProfilePhotoResource` with admin-only `ai_analysis` — `appearance_tags` normalized to string names), `tags` grouped as `{ self, desired, behavior }` with pivot `source` (`AiOnboarding`, `AiOnboardingCrossTopic`, `PhotoAnalysis`, `BehaviorSynthesis`), `tag_coverage` matrix (`is_complete`, `gaps`), and device geo flags (**contract 11.2.0**): `has_geo` + `geo: { is_active, updated_at, source, stale } | null` (never lat/lng).
- **`onboarding`** — `AdminMemberOnboardingResource`: latest `ai_onboarding_sessions` row (full `messages` transcript including image uploads, `missing_requirements`, `conversation_phase`), plus `sessions_summary` (`total`, `abandoned_count`, `started_at`).
- **`funnel` / `funnel_states`** — lifecycle timestamps and step states
- **`engagement`** — compact counts (`total_sessions`, `active_sessions`, `messages_sent`, `messages_received`)

`GET /admin/members/{user}/insights/{section}` returns only the requested section (`engagement`, `economy`, `referrals`, `matching` includes `discovery`, `trust`). The monolithic `GET .../insights` remains as a deprecated full aggregator.

**Analytics tab (contract 5.24.0):** `GET /admin/members/{user}/analytics?range=7d|30d|90d|all` (default `30d`) returns a single JSON payload for the Customer 360 **Analytics** tab — per-member health, derived persona, **feature-usage matrix**, activity series (daily / hourly / DOW×hour), social funnel, time-to-value, chat/economy behavior summaries, chat-request status bars, trust snapshot, and engagement tier. Built by [`AdminMemberUserAnalyticsService`](../../app/Services/Admin/AdminMemberUserAnalyticsService.php) from domain tables + `coin_transactions` + `user_activity_events` (no fleet scan). Cached ~60s as `admin:member_user_analytics:{userId}:{range}` (invalidated with other member insights caches). UI: `Member360AnalyticsTab` on `/admin/members/{id}` (tab order: Overview → **Analytics** → Interaction → …). Distinct from fleet Member analytics at `/admin/members/analytics`.

**Interaction tab:** `GET /admin/members/{user}/likes?side=sent|received|matched` lists `member_likes` with counterparty, unlock kind (`paid` / `free_match`), match timestamps, and optional `chat_session_id`, plus top-level `summary` counts. Read-only session transcript remains via `GET .../sessions` and `GET .../sessions/{session}/messages`. The former admin `.../chat-requests` list is removed (member chat-request APIs unchanged).

`GET /admin/members/{user}/insights` lifecycle funnel keys (also on `/overview`):

| Key | Source |
|-----|--------|
| `ai_onboarding_started` | First `ai_onboarding_sessions.created_at` |
| `onboarding_completed` | Completed session `updated_at`, else user `onboarding_completed` timestamp heuristics |
| `onboarding_abandoned` | Latest `Abandoned` session when `onboarding_completed` is false |
| `verification_rejected` | `users.verification_rejected_at` |

Parallel **`funnel_states`** maps each step to `completed`, `pending`, `abandoned`, or `rejected` for admin UI styling.

### Account deletion (admin + member self-delete)

**Admin:** `POST /admin/members/{user}/delete` with required `reason` (max 500 chars, stored on `users.deletion_reason` with `deleted_at` and `deleted_by_id`). **Irreversible** — no restore path.

**Member self-delete (contract 6.7.0):**

| Method | Path | Notes |
|--------|------|-------|
| GET | `/account/deletion-survey` | Active questions (`sort_order`) + `confirmation_phrase` (`حذف`) |
| POST | `/account/delete` | `{ confirmation, answers[] }` → survey snapshots then same anonymization pipeline |

Tables: `account_deletion_questions`, `account_deletion_question_options`, `account_deletion_events`, `account_deletion_answers` (prompt/option **snapshots** at submit).

Admin survey CRUD/analytics: `/admin/account-deletion/questions*`, `/admin/account-deletion/analytics`.

Services: `AccountDeletionSurveyService`, `AdminAccountDeletionQuestionService`, `AdminAccountDeletionAnalyticsService`, shared `MemberAccountDeletionService::delete($member, $reason, $deletedBy)`.

**Guards:** `is_admin` accounts cannot be deleted (admin or self).

**Preserved (MySQL):** anonymized `users` stub, `wallets`, `coin_transactions`, `payments`, `chat_sessions`, `chat_messages`, `user_reports`, deletion survey events/answers.

**Removed:** member's `member_chat_inbox` rows, `user_platforms`, profile photos, tags, AI onboarding sessions, push subscriptions, notifications, match/TOD queue entries, blocks, match history, Sanctum tokens, and user-scoped Redis keys (`user:{id}:recent_session`, `wallet:balance:{id}`, inbox/message caches, discovery/AI-match caches).

**Partner experience:** partners keep inbox rows and message history; `partner_display_name` becomes the configured deleted label (`nahsenas.deleted_account_display_name`); active sessions are ended; new sends return `chat.partner_deleted` (`403`).

---

## 11. Application services

### `PlatformAccountService`

- **login** — resolves platform client → `initializeMemberFromPlatform` → Sanctum token → `AccountLoginResource`.
- **setActivePlatform** — requires existing `user_platforms` row.
- **linkPlatform** — `updateOrCreate` on (platform, external_user_id).

### `AccountQueryService`

- **getMe** — `MemberResource` with wallet + platforms loaded; Redis cache `account:me:{userId}` returns a resolved array on hit, `MemberResource` on miss.
- **getMePayload** — always returns a plain array; use in aggregators that still compose full member JSON instead of calling `getMe()->resolve()`. (`MiniappBootstrapService` no longer uses this — contract 3.0.0 slim bootstrap builds profile from User columns only.)

### `ProfileService`

- **get** / **update** — province/city FK consistency; locks `gender` and `birth_date` when `Verified`. Optional more-info fields (`job`, `education`, `field_of_study`, `exercise`, `drinking`, `smoking`) persist via `UserMoreInfo` (`updateOrCreate`); exposed as nested `more_info` on Profile / PublicProfile / Admin (contract **7.2.0**).
- **moreInfoOptions** — FA catalog for platforms (`GET /profile/more-info/options`).

### `LocationService`

- Lists provinces/cities ordered by `sort_order`; caches via Laravel `Cache` (keys `locations:provinces`, `locations:cities:{id}`).

### `WalletService`

- **getBalance** — reads wallet; optional read-model cache.
- **spend** / **grant** — `DB::transaction` + `lockForUpdate` on wallet row; appends `coin_transactions`; updates cache.
- Throws `InsufficientBalanceException` when spend exceeds balance.

### `WalletQueryService`

- Balance, paginated transactions, current coin rate, **spendQuote** (delegates to pricing or config for reveal). Gender-priced quotes for `LikeSend` / `UnlockLike` / `UnlockProfileView` / first-session `DirectMessageToMember` / `DirectMessageToVerifiedMember` (sender gender × target verification).

### `LikeService`

- **like** / **unlock** / **receivedList** / **meta** — feature-gated (`ProductFeature::Likes`). Send charges by liker gender; unlock by unlocker gender. Mutual like free-unlocks both rows, resolve-or-creates `DirectChat` with `metadata.matched_via_like`, posts `MatchedViaLike` system message (Jalali `{date}` from admin templates), and dispatches `LikesMatched` (not `LikedYou`) to the receiver of the second like. One-way likes dispatch `LikedYou`. Received list Redis cache `likes:received:{viewerId}` invalidated on like/unlock/match/block.
- **receivedCount** — visible received-list length (same rules as `receivedList` / `meta.received_visible_count`); returns `0` when likes is off (used by `MiniappBootstrapService` as `likes.received_count`, never throws `feature.disabled`).

### `ProfileViewService`

- **record** / **unlock** / **receivedList** / **meta** — feature-gated (`ProductFeature::ProfileViews`). Explicit `POST /profile-views` upserts unique `(viewer_id, viewed_id)`; first insert emits `ProfileViewed` (anonymous preview); revisit only bumps `last_viewed_at`. Unlock charges by unlocker gender (`UnlockProfileView`); **no** free unlock via DirectChat. Received list Redis cache `profile_views:received:{viewerId}` invalidated on record/unlock/block.
- **receivedCount** — visible received-list length; returns `0` when feature is off (bootstrap `profile_views.received_count`).

### `UnmatchService`

- **unmatch** — participant-only; rejects Support. Global-blocks partner; Ends every shared non-Support session with `metadata.unmatched_at` / `unmatched_by`; soft-deletes actor inbox rows (`ChatSessionDeleteService`); posts `Unmatched` system message for the partner on the triggering session. `DirectMessageSessionResolver` refuses to reactivate unmatched DirectChats (`chat.unmatched`).

### `RandomMatchPricingService`

- **quoteForJoin** — sums active prices for billable filters (AgeRange, Province, City). MatchPreference is free.

### `RandomMatchService`

- **joinQueue** — base join spend (`RandomMatchQueueJoin`, if configured) + filter spend (`RandomMatchQueueFilters`, if total > 0) → create queue entry + filter audit rows → enqueue → `ProcessRandomQueueJob`. Omitting every filter field stores `match_preference` as null and requires profile gender.
- **leaveQueue** — mark Left, dequeue.
- **status** — `RandomMatchStatusResource` (state: none | searching | matched).
- **revealPartnerProfile** — spend `RevealRandomMatchProfile` → set partner reveal flag on session.

### `RandomMatcher`

Server-side pairing (invoked by job):

1. Load all `Searching` queue entries ordered by `joined_at`.
2. For each unmatched user, find compatible partner (default opposite gender when no filters, else gender preference, age, province/city filters, no recent rematch, no active session).
3. Score candidates (wait time, proximity boost, verification, profile completeness).
4. Create `Active` `RandomMatch` session, history row, update read models, dispatch `MatchFound` webhooks synchronously via `IntegrationEventDispatcher`.

**Cooldown:** `member_match_history` within `nahsenas.match_cooldown_days` (default 7).

### `DirectRequestService`

- **send** — rejects self (`chat_request.self`, int-normalized ID compare); per-target duplicate guard; max outgoing `Pending`/`Waiting` cap (`direct_request_max_pending_outgoing`, default 3); TTL from `direct_request_ttl_hours`; may charge sender via `MemberActionPricingService::chatRequestCoins`; dispatches `ChatRequestReceived`. DB CHECK `chat_sessions_initiator_ne_recipient` prevents `initiator_id = recipient_id` rows.
- **listPending** — incoming `Pending` only; outgoing `Pending` + `Waiting`; returns `limits` (`max_outgoing_pending`, `outgoing_pending_count`, `can_send`).
- **listIncoming** / **listOutgoing** — full inbox and history lists.
- **accept** / **reject** / **cancel** — state transitions; **accept** may charge recipient via `resolveChatRequestAcceptCharge` (gender exemption from `chat_request_accept_gender_exempt`); opens unified DM via `DirectMessageSessionResolver` with `chargeDirectMessage: false`; **expireDueRequests** (scheduled).

### `DirectMessageSessionResolver` / `DirectChatService` / `DirectChatGateService`

- **resolveOrCreateSession** — one persistent `DirectChat` per canonical pair (`direct_chat_pair_key` unique index); reactivates legacy `Ended` rows on access unless gate was `rejected` (`direct_chat.declined`); optional `$chargeDirectMessage` (default true; false when opening from chat-request accept / like / game convert). Charged creates stamp `metadata.direct_chat_gate` `pending`; free creates / grandfathered → `accepted`. First-session and pending follow-up charges use sender gender × target verification (`direct_message_to_*_coins_by_gender`).
- **sendMessage** — validate target (not self, not blocked); resolve DM session; charge pending follow-ups; delegate to `ChatService::sendMessage` with `allowPendingDirectChatInitiator` so outbound pipeline allows initiator pending sends.
- **DirectChatGateService** — accept/reject (recipient-only); posts `system_event: DirectChatAccepted` without `matched_via_like`; `resolveGate` reads DB metadata (avoids stale session context cache); `ChatSessionResource.direct_chat_gate` UI flags. Endpoints: `POST /direct-chat/sessions/{id}/accept|reject`.
- **ChatOutboundPipeline** — blocks normal composer / WS / `POST /chat/messages` while pending (`direct_chat.awaiting_acceptance`) unless initiator bypass flag.

### `ChatService`

- **getActive** — Redis `recent_session` read-through, inbox fallback by `last_message_at`.
- **listMessages** / **sendMessage** — participant check; global block guard on send; referral qualification on send when invited; sync webhook delivery via `ChatMessageDeliveryService`.

### `SafetyService`

- **block** (`BlockScope.Global`) — persist `member_blocks` row; write-through block-pair cache `true`; leave random-match queue for both members; End all shared non-Support sessions (`metadata.blocked_at` / `blocked_by`); post `Blocked` system message for the partner (skip already Ended / unmatched — contract **5.19.0**).
- **blockedUserIdsFor** — bidirectional global block ids for discovery exclusion and runtime list filtering.

### `DiscoveryService`

- **Feed (contract 8.0.0 / 9.0.0 / 11.0.1)** — first GET builds one **organic** ranked id list (`discovery:feed:{viewer}:{filterHash}`), default cap **200** (`discovery_max_list_size`), page size **50**. Later pages `array_slice` that feed. Stays until `POST /discovery/exhausted`. Page 1 merges a **live PaidBoost overlay** (not frozen in Redis). No wallet spend, unlock keys, `load_in_order`, or global period segment in the feed key.
- **Filters (contract 6.10.0)** — free `age_min`/`age_max` (16–80, both-or-neither) + optional `province_id`. Stored in `member_preferences.discovery_filters` via `PUT /discovery/filters`. List query overrides for that request. Hard SQL via `DiscoveryRankingEngine::applyDiscoveryFilters`; exclude null `birth_date` when age set. Feed/rendered Redis keys include filter fingerprint. Filter writes skip cache invalidation while the viewer is exhausted.
- **Per-user exhausted (contract 8.0.0 / 9.0.0)** — `POST /discovery/exhausted` sets `discovery:exhausted:{viewer}` (TTL = `discovery_exhausted_cooldown_minutes`, default **1440**) and clears viewer feed/rendered. `getListPage` / `getMeta` check first; return empty + `exhausted: true` until TTL miss. Idempotent (does not extend TTL).
- **Seen (contract 8.0.0)** — `POST /discovery/seen` appends `discovery_impressions` (`viewer_user_id`, `candidate_user_id`, `created_at`). No `profile_views` write, no current-feed mutation, no auto-exhausted. Self → `discovery.cannot_seen_self`.
- **Ranking** — `DiscoveryRankingEngine`: eligibility (onboarded, Active, non-admin, not hidden, not break, opposite gender, not self/block/pending DM) plus `received_count` join, primary+face `leftJoinSub`, and Discovery impression counts over `discovery_impression_window_days`. Order: newcomers (`received_count = 0`) → fewer impressions → `last_active_at DESC` → `users.id`. Viewer-seen ids hard-excluded; underfill least-recently-seen **only when the unseen pool is empty**. **No city/province ORDER.** Covering index `users_discovery_feed_idx`. No likes-today COUNT, chat EXISTS, tag score, blended PHP scoring, or `prev_feed`.
- **PaidBoost** — Live page-1 overlay (contract **11.0.1**): SQL `boost_expires_at > now`, ordered by `boost_expires_at DESC`, all eligible (no appear % / max-per-page). Same primary+face + hard exclusions; **does not** hard-exclude viewer-seen. Filtered: same hard filters. Not stored in the frozen organic Redis feed.
- **getListPage** — exhausted gate → runtime block/break filter; re-enriches `has_chat`, `chat_session_id`, `presence`, `liked` on cache hit. `charged` always false. Active: `expires_at` null. AI Match candidates are **included**. Response includes `exhausted` + `filters`.
- **getMeta** — `next_page_coins` 0, `ranking_profile_name` null, `max_unlocked_page` = ceil(feed size / page size) (0 when exhausted). Active: `expires_at` null, `refresh_in_seconds` 0. Exhausted: remaining TTL.
- **Boost** — `DiscoveryBoostService` unchanged (`POST /discovery/boost`).
- **`DiscoveryPeriod`** — kept only for plan-quota wall-clock keys in `QuotaUsageService` (`discovery_refresh_interval_minutes`, default **1440**). Not the browse-feed clock.

The admin discovery-rules engine (`discovery_rules`, blended/taste/slate, `/admin/discovery/rules`) was removed.

### `PublicProfileService` / `PublicProfileResource`

- Feature-gated (`ProductFeature::MemberSearch`). Requires ≥1 filter; always charges `member_search_base_coins` plus billable filter lines from `member_search_filter_*` (Tag = unit × count).
- `GET /member-search/meta` includes full tag catalog (`tags[]`, localized) for building `tag_ids` filters — not limited to the viewer’s onboarding tags.
- Query eligibility: active, onboarded, not admin, not hidden, non-empty `display_name`, `gender` + `birth_date` set, `last_active_at` within `member_search_active_within_days`, excludes viewer + blocks. Incomplete / `#id`-style profiles that never finished entering the app are excluded. Optional filters: gender, age, location, Self tags (AND), presence online, verified. Under-filled lists are **not** padded with inactive (>N days) members.
- Non-empty results stored in Redis `member_search:list:{viewerId}` for `member_search_result_ttl_minutes`; `results` reads cache only; new `run` overwrites. Empty results are not cached; optional `Refund` when `member_search_refund_on_empty`.
- Cards: `PublicProfileResource` + `PublicProfileContext::MemberSearch`.

### AI onboarding customization

The onboarding flow is data-driven via `ai_onboarding_steps` (admin-editable) instead of hardcoded constants. Key pieces:

- **`OnboardingStepDefaults`** — single source of truth for the baked-in step list: `base_data` ×3 → `location` → `startConversionAfterLocation` → `looking_for` → `self_appearance` (`own_tag_appearance`) → `self_tags_life_values` → `desired_tags_appearance` → `desired_tags_preferences` → `photo` → `match_preview` → `behavior_synthesis` → `confirm` (3 static tag questions via `prompts.ask`), plus the LLM system-prompt templates. Used by the seeder/migration and as the fallback when an admin overlay is empty. **`single_question_only` is code-owned** (defaults PHP only; not stored on `ai_onboarding_steps`).
- **`OnboardingStepRegistry`** — cached merge of code defaults + DB overlays. Methods: `snapshotForSession()` / `resolveStepsFor()`, `findByKey()`, `prompt()`. Falls back to `OnboardingStepDefaults` when the DB has no rows (fresh test setup).
- **Session snapshot** — `ai_onboarding_sessions.steps_snapshot` may be populated on `start` (legacy). Live sessions typically resolve from merged defaults+DB so prompt/title edits apply immediately.
- **`OnboardingPhaseResolver`** — iterates the resolved step list in order and returns the first unsatisfied step. New step kinds map cleanly: `tag_collection` keys map to phase tokens (e.g. `self_tags_life_values`); `hardcoded_message` steps use a `hardcoded:<key>` token that the orchestrator routes to `HardcodedMessagePhaseHandler`. Match preview is satisfied only when `match_feedback.completed === true`.
- **`OnboardingMatchPreviewCoordinator`** — prepares `session.match_feedback`, surfaces top-N diversified random candidates via `OnboardingMatchPreviewCandidateSelector` (city slot when possible + inverse-frequency impression demotion), collects feedback via `POST /ai-onboarding/match-feedback`. Like/dislike is stored only (optional `reason`); Desired tags are **not** mutated on feedback. Completes only after every shown candidate is rated (single-question mode ignored for this step).
- **`OnboardingCollectableTagExtractionCoordinator`** — after tag-collection steps + match preview, `queueIfNeeded` dispatches [`ExtractOnboardingCollectableTagsJob`](../../app/Jobs/ExtractOnboardingCollectableTagsJob.php) on `core_onboarding_tag_extraction` and **does not wait**. The job runs three catalog-select calls (`extractSelfSoftTags`, `extractDesiredAppearanceTags`, `extractDesiredSoftTags`) with **per-step Q&A**. Both Desired extracts receive rich **match-preview evidence** (verdict, reason, each candidate's Self appearance + soft tags) so the LLM chooses under caps — no wholesale copy. Only active catalog `tag_id`s / appearance `by_group` ids are assigned. Then profile-text is queued. Metadata: `ai_onboarding_sessions.collectable_tag_extraction`.
- **`OnboardingTagExtractEvidenceBuilder`** — compact `{id,name,type}` soft catalog; Appearance groups filtered to the **opposite** of member gender (`Gender::oppositeForPartnerAppearance`; Other/null → all groups).
- **`OnboardingChoiceOptions`** — resolves localized `AiOnboardingStatus.choice_options` from live/snapshot `tag_collection` `extraction_config.choice_options` (`{ id, fa, en }` → `{ id, label }`), with fallback to `OnboardingStepDefaults::defaultTagBlockChoiceOptions()`.
- **`OnboardingTagPromptResolver`** — resolves static tag-block questions from step `prompts.ask` with fallback to `OnboardingStepDefaults::defaultTagBlockAskPrompts()`.
- **`MatchScoreService`** — reusable 1–100 tag overlap scoring between two users (primary: seeker Desired ∩ candidate Self; reciprocal blend). Used by AI Match (`topCandidatesForAiMatch`, hard city → province → remote buckets) and RandomMatch (via `TagMatchService`). Onboarding match preview uses `OnboardingMatchPreviewCandidateSelector` instead (no tags).
- **`OnboardingMatchPreviewCandidateSelector`** — random eligible samples for match preview: opposite gender, completed + face primary, Active non-admin, age 16–80; prefers one same-city slot; global fill; 7-day impression inverse-frequency weighting; records `onboarding_match_preview_impressions`.
- **`HardcodedMessagePhaseHandler`** — for admin-defined `hardcoded_message` steps. Sends each `hardcoded_messages` entry in order, records the user's answer. Tag extraction for configured steps runs in batch at onboarding end. Progress is tracked in `ai_onboarding_sessions.hardcoded_progress`.
- **`OnboardingSystemPromptResolver`** — loads the 6 global system prompts (`location`, `extract_self_soft`, `extract_desired_appearance`, `extract_desired_soft`, `profile_text_self_analysis`, `profile_text_desired_analysis`) from `product_settings` (`ai_system_prompt_*` keys). Falls back to `OnboardingStepDefaults::defaultSystemPrompt()` and renders `{{placeholders}}`. Location is **extract-only** (`locale`, `user_country`, `iran_provinces_hint`, `location_catalog`, `iran_cities_catalog`) via `resolveLocation()` → `LocationResolutionResult` — no user-facing `reply`. Tag extract prompts are catalog-select JSON (`tag_ids` / `by_group`). Profile-text prompts use `{{display_name}}`, `{{gender}}`, `{{self_tags_list}}` / `{{desired_tags_list}}`, etc. `OpenAiRegistrationProvider` and any other provider implementation goes through this resolver instead of embedding the prompts inline.
- **Location UX** — `LocationPhaseHandler` calls `resolveLocation()` then applies deterministic copy: `locationRetry` / `locationInvalid` / `confirmationMessage` (yes/no). LLM never authors the member-visible line.
- **Per-step config** — `title` (fa/en admin label), `prompts` (fa/en) hold fixed copy for base data, location, photo, match preview, confirm, and **`prompts.ask`** on `tag_collection` steps. `extraction_config.choice_options` on `tag_collection` steps holds multi-select reply chips. Match preview `extraction_config.candidate_count` (default 3) controls how many sample profiles are shown. **Single-question advance** is defined in code defaults per step key (not an admin column): tag blocks advance after any non-empty answer; location keeps yes/no confirmation; **match preview** always requires every candidate rated. Progress is tracked in `hardcoded_progress[stepKey].answered`.
- **Tag i18n** — canonical Persian `tags.name`; `tags.translations` JSON (`{ "en": "…" }`, no `fa` duplicate) filled async by `TranslateTagJob` on admin/seeder create; `TagResource` exposes `localized_name` resolved from `Accept-Language`.
- **Cross-topic tags** — when a trait is captured under a different tag type than the active question, `TagResolutionService` stores it under the correct type with `TagSource::AiOnboardingCrossTopic` (Customer 360 metric). Unknown names never create rows.
- **Own tags** — same static catalog as matching (`tags`). Member-facing `own_tags` (contract **6.5.0+**) are **all collectable Self** assignments (any `TagSource`), including AI onboarding defaults, each with pivot `source`. Desired and Behavior stay off Profile/PublicProfile/Discovery. `PUT /profile` `own_tag_ids` **authoritatively** replaces collectable Self and stamps every kept id as `UserOwn` (omitted AI Self is deleted). Onboarding Appearance step uses `syncAppearanceForUser` (Appearance Self only) so Soft AI Self survives. Member-facing JSON (contract **4.0.0+**, **6.0.0** id space): full `OwnTag` on own `GET/PUT /profile`; slim `OwnTagPublic` (`id`, `name`, `category`, `tag_id`, `source`) with **`tag_id === id`**. **Appearance groups (contract 5.27.0+):** table `own_tag_groups`; `tags.group_id` links options. `GET /own-tags` returns nested `groups` plus flat `data` (active only; `source` null). `PUT /profile` validates required groups (`profile.own_tags_group_invalid`). **No global selection cap**. Optional `users.height` (cm) is profile-only. Admin `POST /admin/own-tags/bulk` upserts by `(type, name_normalized)` and accepts optional `group_slug`.
- **Desired / partner-preference tags (contract 6.6.0+)** — dedicated member APIs `GET/PUT /profile/desired-tags` (`desired_own_tag_ids` authoritative replace → `UserOwn`; empty clears). Catalog `GET /own-tags?assignment=desired` rewrites Appearance groups to optional multi-select (`min=0`, `max=option count`) and returns `partner_gender` (opposite of member gender). Validation uses partner-gender visibility (`profile.desired_tags_*`). Tag restart (`clearOnboardingDerivedTags`) also deletes all Desired pivots (including `UserOwn`) while keeping Self `UserOwn`. Matching scorers already read Desired from `tag_user`.
- **Admin Tags catalog (contract 6.0.0)** — Admin SPA `/admin/tags` has **All tags** + **Own tags** tabs over the **same** table. All tags CRUD (`AdminTagCatalogService`): list with Self/Desired counts + `is_active`, create, rename (type immutable), delete when unused, merge duplicates (reassign `tag_user` only). Own tab reuses `/api/admin/own-tags*`; `/admin/own-tags` redirects to `?tab=own`. Inactive rows (promoted AI-only) appear on All, not on member `GET /own-tags`.
- **Admin Locations catalog (contract 11.1.0)** — Admin SPA `/admin/locations` (Cities + Provinces). See [§17](#17-locations-countries-provinces--cities).
- **Device geo (contract 11.2.0)** — table `user_geos` (one row per user): quantized lat/lng, geohash, `accuracy_m`, `recorded_at`, `is_active`, `source`. Member APIs `GET/PUT/DELETE geo/me` via `client-member-rpc` only ([`UserGeoService`](../../app/Services/Geo/UserGeoService.php)). Soft rate-limit 60s unless move &gt; ~1.5 km. `stale` when `updated_at` older than 7 days. No Nearby/distance on Discovery yet. Separate from `province_id`/`city_id`.
- Status also exposes top-level `self_text` / `desired_text` (contract 4.0.0+) alongside `profile_text_synthesis_pending`.
- **Own tags starter dataset** — `database/data/own-tags/*.json` (one file per collectable `TagType` category + merged `all.json`) is a curated Persian catalog aimed at Iranian Gen Z daters. Appearance rows include `group_slug`. Loaded automatically by [`OwnTagsSeeder`](../../database/seeders/OwnTagsSeeder.php) on `db:seed` (also callable alone). See `database/data/own-tags/README.md`. Covered by `tests/Feature/Profile/OwnTagsStarterPackDatasetTest.php` and `OwnTagsSeederTest`.
- **`OnboardingPromptCopy`** — thin adapter that consults the registry first, then defaults. Existing call sites (`copy->askDisplayName($locale)`, `copy->photoIntro($locale)`, etc.) keep their old shape; the lookup now respects admin overrides.
- **Admin surface** — `AdminAiOnboardingService` + `AdminAiOnboardingController` expose CRUD + reorder + reset + preview + system prompts under `/api/admin/ai-onboarding/*`. The React admin page lives at `/admin/ai-onboarding`.
- **Behavior synthesis step** — after collectable gates and match preview, `OnboardingBehaviorSynthesisCoordinator::drainIfNeeded()` **queues** catalog tag extract (no HTTP LLM wait), optionally queues profile-text if extract already finished, then `finalizeIfReady()` appends the `confirm.celebrate` prompt and marks onboarding complete. Fail-soft on provider errors in the background jobs. Status responses expose `profile_text_synthesis_pending` while profile-text synthesis is queued but not yet finished; catalog tags may land after `onboarding_completed`.
- **Admin onboarding gaps** — `/admin/onboarding-gaps` lists non-admin members with incomplete onboarding, zero Self+Desired tags, or incomplete collectable tag categories. Detail page shows photos, onboarding transcript, tags, and profile texts. Batch retag / profile-text backfill are triggered via user-channel client events `client-admin-onboarding-retag` / `client-admin-profile-text-backfill` (`user_ids: []` = all eligible); completion is pushed as `.AdminBatchCompleted` on `private-user.{adminId}`.
- **Admin face detection** — `/admin/face-detection` (contracts **5.30.0** / **5.30.1**) lists members with gallery photos, runs `AdminFaceDetectionScanJob` / `AdminFaceDetectionAvatarScanJob` on `core_admin_face_detection_scan` with HTTP-polled progress, and hard-purges admin-confirmed no-face gallery photos or clears orphan `avatar_path` values. Distinct from CLI `profile:backfill-face-detection` (flag sync only; no purge UI).

---

## 12. DTOs, Form Requests, and Resources

### Why all three?

| Layer | Type | Responsibility |
|-------|------|----------------|
| HTTP in | **Form Request** | Validation, HTTP field names |
| Application in | **DTO** | Typed service input, reusable from jobs/quotes |
| HTTP out | **API Resource** | Stable JSON shape |

### DTOs (`app/DTO`)

| Class | Used by |
|-------|---------|
| `RandomMatchJoinData` | `RandomMatchController`, `RandomMatchService`, `WalletQueryService` |
| `MessagePayload` | `ChatController`, `ChatService` |
| `IntegrationMemberSyncData` | Integration register/sync (`member_sync` body) |
| `IntegrationWebhookPayload` | Outbound webhook POST body |

### Example mapping (join queue)

```
RandomMatchJoinRequest (validate HTTP)
  → Controller builds RandomMatchJoinData
    → RandomMatchService::joinQueue($user, $data)
      → returns RandomMatchJoinResultResource
```

---

## 13. Integration layer

Inbound and outbound contracts are documented in [PLATFORM_INTEGRATION.md](../platform-integration/PLATFORM_INTEGRATION.md) and [SYSTEM_DESIGN.md](SYSTEM_DESIGN.md).

| Component | Role |
|-----------|------|
| `IntegrationMemberSyncService` | Register/sync `user_platforms`, merge into `users` on first register only |
| `AuthenticateMember` | Sanctum or integration secret |
| `AssignRequestPlatform` | Resolves `X-Platform` for Sanctum clients (default Web) |
| `IntegrationEventDispatcher` | Fan-out events; chat → `active_platform`; queue webhook POST |
| `MemberRealtimeBroadcaster` | Reverb broadcasts to user/session private channels |
| `DispatchIntegrationWebhookJob` | Async webhook delivery + retries; backoff ×3 |

**Removed:** in-repo `PlatformClientInterface`, mock clients, `PollPlatformUpdatesJob`.

---

## 14. Random match system

### Filters

| Filter | Queue columns | Billable (default) | Matcher |
|--------|---------------|--------------------|---------|
| *(none)* | all filter columns null | No | Opposite gender only; profile `gender` required at join |
| Gender preference | `match_preference` | No | Mutual `MatchPreference` satisfaction |
| Age range | `age_min`, `age_max` | Yes (5 coins) | Partner age within range; profile must have `birth_date` |
| Province | `filter_province_id` | Yes (8 coins) | Partner `users.province_id` must match |
| City | `filter_city_id` | Yes (12 coins) | Partner `users.city_id` must match; requires province filter in API |

Filter snapshot on queue entry is **independent** of profile location (user can search another province without changing profile).

### Join sequence

```mermaid
sequenceDiagram
  participant C as Client
  participant API as API
  participant RMS as RandomMatchService
  participant W as WalletService
  participant Q as QueueEngine
  participant J as ProcessRandomQueueJob

  C->>API: POST /random-match/join
  API->>RMS: joinQueue(user, dto)
  RMS->>RMS: quote filters
  RMS->>W: spend (if total > 0)
  RMS->>RMS: insert queue_entry + filters
  RMS->>Q: enqueue
  RMS->>J: dispatch
  J->>RMS: RandomMatcher.process()
```

### Status states (API)

| `state` | Meaning |
|-------|---------|
| `none` | Not in queue, no active random session |
| `searching` | Row in queue with status Searching |
| `matched` | Active chat session exists |

### Reveal

- Free (FeatureGate only). Out-of-matrix features have no plan quota.
- Sets `member_one_revealed` or `member_two_revealed` on session for the viewer’s partner.

---

## 15. Subscription plans

Contract **7.0.0** replaced the coin wallet with one account-wide plan. Free is the absence of an active subscription (admin-editable `is_free_tier` template). Paid plans: Pro / Plus / Ultra. Durations: `1_month` (30d), `6_months` (180d), `1_year` (365d).

### Access matrix

`PlanGateService` + `QuotaUsageService` gate features in the matrix. Errors: `plan.access_denied` **403**, `plan.quota_exceeded` **429**. Quota limit `0` is denied (403). Features outside the matrix (AI Match, Random Match, Reveal, Chat Request, Anonymous Link) stay FeatureGate-only and are **free**. Member Search is removed.

| Feature | Typical access |
|---------|----------------|
| Discovery profiles | quota (global `discovery_max_list_size` is an upper bound) |
| Discovery boost days | quota on paid; denied on Free |
| Like send / unlock, profile-view unlock, DM, tag-pair, chat AI, ToD, Quiz Battle | plan entitlement (denied / quota / unlimited); seed matrix contract **9.0.0** |

### Lifecycle rewards

Configurable **plan-days** on the reward plan (`signup_bonus_plan_days`, `verification_reward_plan_days`, `quiz_battle_winner_reward_plan_days`). Profile completion does **not** grant plan days (contract **11.0.0**; `profile_completed` is an optional badge only). `SubscriptionRewardService` extends the current paid sub or grants a reward subscription; extend accumulates `meta.days`.

**Referral milestones (contract 10.0.0):** `ReferralMilestoneService` counts post-cutoff `Rewarded` invites and activates Pro/Plus/Ultra via `SubscriptionActivationService::applyPaidPlan` with `SubscriptionSource::Referral` (5 / 10 / 20, once each, `1_month`). Jump grants only the highest plan; lower milestones are claimed with `granted=false`. Events: `ReferralQualified` (progress) + `ReferralMilestoneReached` (plan grant).

### Purchase (payment gateway)

- **Contract:** `App\Contracts\Payment\PaymentGatewayInterface` (`createInvoice`, `verify`, `identifier`).
- **Drivers:** `BluePayGateway` and `FakePaymentGateway` (local-only). Default from `nahsenas.payment.default` (`Mock` in local, `Blupay` in production).
- **Catalog:** `GET /plans` returns priced `plan_prices` (IRR + discount). Initiate: `POST /plans/purchase/initiate` `{plan_price_id}` (throttled `payment-initiate`, 10/min).
- **Activation:** webhook `confirmFromGateway()` re-verifies then `SubscriptionActivationService`. Upgrade (higher `sort_order`) is immediate — remainder discarded. Downgrade is scheduled until current `ends_at`. One active plan per account. Manual renew.
- **Return redirect:** unauthenticated `/plans?invoice_id=...` (`PaymentReturnController`; `/wallet` remains an SPA fallback). Platform purchases with `return_url` 302 to that URL. Activation is webhook-driven; poll `GET /plans/purchase/{id}`.
- **Cancel:** `POST /plans/purchase/{id}/cancel` for pending intents.
- **Revenue:** `AdminEconomyService::revenueReport()` — `payments.count` / `total_irr` and `by_duration`.

Config keys: `nahsenas.payment.default`, `nahsenas.payment.min_amount_irr`, `nahsenas.payment.gateways.blupay.{base_url,api_key,webhook_token}`, `nahsenas.payment.gateways.mock.webhook_token` (envs `NAHSENAS_PAYMENT_*`, `NAHSENAS_BLUPAY_*`, `NAHSENAS_MOCK_WEBHOOK_TOKEN`). Set the BluePay dashboard webhook URL to `https://<core-host>/api/payments/webhook/blupay/<webhook_token>`.

## 16. Chat sessions and messaging

### Session model

- **Messenger model:** members may hold unlimited concurrent threads; no member-initiated session end.
- `DirectChat`: one persistent session per canonical pair (`direct_chat_pair_key` unique index).
- `RandomMatch` / `AnonymousLink`: non-unique; multiple sessions per pair allowed.
- `product_line` = `RandomMatch` | `DirectRequest` | `DirectChat` | `AnonymousLink`.
- Partner visibility: `Anonymous` until reveal flag set on session (random match); `DirectChat` always revealed; anonymous-link inbox rules in `ChatPartnerVisibilityResolver`.
- **Recent session:** Redis key `user:{id}:recent_session` (7d TTL), written on inbox upsert and after member chat send persist; `GET /chat/active` read-through with inbox fallback by `last_message_at`. Warm: `php artisan chat:warm-recent-session-cache`.

### Inbox read model (`member_chat_inbox`)

- Denormalized per `(user_id, session_id)` for fast `Chat.ListSessions` without sorting on `chat_messages`.
- Updated by `ChatInboxService::upsertForSession()` from chat send (non-hot paths), anonymous send/reply, random match, direct accept, direct chat send, share profile, reveal (visibility refresh). **Chat send** uses `ChatInboxService::syncInboxForNewMessage()` — single SQL upsert with conditional `unread_count` inside the same DB transaction as message insert (contract 2.12.0).
- **Session context cache:** Redis `chat:session:ctx:{id}` (TTL `NAHSENAS_CHAT_SESSION_CONTEXT_TTL`, default 300s) — `ChatService::requireSession()` read-through; invalidated when `last_message_at` is updated on send.
- **Block pair cache:** Redis `block:global:{min}:{max}` (TTL `NAHSENAS_BLOCK_PAIR_CACHE_TTL`, default 60s) — `SafetyService::isBlocked()` read-through; invalidated on block/unblock.
- Backfill: `php artisan chat:inbox-backfill`.
- Read/reaction denorm (per viewer row): `last_read_message_id`, `unread_count`, `partner_last_read_message_id`, `last_message_reactions_summary` (JSON, top 3 emoji groups on `last_message_id` only).

### Read receipts

- `ChatMessageReadService::markRead()` — participant-only; cursor must belong to session and be `<=` latest message id; idempotent (cursor never moves backward).
- On send: `ChatInboxService` increments `unread_count` for non-senders once per message.
- On read: viewer `unread_count → 0`; partner `partner_last_read_message_id` advanced for “seen” on sender’s last message in inbox.
- **Web SPA:** `.ChatReadReceiptUpdated` on `private-session.{id}` patches the full in-memory message list via [`chat-realtime-patches.ts`](resources/js/lib/chat-realtime-patches.ts) (viewer-aware `read_state` on own messages, `is_read` on partner messages), not only the incremental live cache.

### Reactions

- Table `chat_message_reactions` — unique `(message_id, user_id)`; emoji from `ChatReactionEmoji` enum.
- `ChatMessageReactionService` — PUT replaces emoji, DELETE removes; not allowed on `System` messages.
- `ChatReactionSummaryBuilder` writes inbox summary when reacted message equals row `last_message_id`. WS hot path uses `buildForMessageDetailAfterPendingAction` so `.ChatReactionUpdated` carries post-action counts before async persist.
- **Web SPA:** `.ChatReactionUpdated` broadcast includes `actor_user_id`, `action` (`set` \| `remove`), optional `emoji`, and count summary; clients derive per-viewer `reacted` locally. [`useChatReactions`](../../resources/js/hooks/useChatReactions.ts) calls [`buildOptimisticReactionMessage`](../../resources/js/lib/chat-realtime-patches.ts) before whispering.

### Messages

- Stored in `chat_messages` with `content_type` Text | Media | System; optional `reply_to_message_id` (same session, non-System parent) or `reply_to_client_message_id` on the send hot path (resolved on persist via Redis idempotency).
- Media messages use `media_ref` (private `local` disk under `chat_media/`), `media_kind` (`Image` | `Voice` | `Video` | `Document`), optional `body` caption.
- Inbox `last_message_preview` for media prefers the caption when set; otherwise falls back to a kind label (`Photo`, `Voice`, etc.).
- Upload: `POST /api/chat/media` (`ChatMediaService`); max **50 MiB** per kind (contract 4.2.0+). Image uploads are GD-compressed on store (max edge 2048, quality ~80; animated GIF skipped) then also store a GD-generated thumbnail under `chat_media/thumbs/{uuid}.webp` (config `nahsenas.chat_media.thumbnail`). Upload response may include `thumbnail_ref` / `thumbnail_url`. Serve via signed URL on `GET /api/chat/media/{encodedRef}`; webhook and `ChatMessageResource` expose `media_url`. Normal media signed URL expiry is admin-configurable (`chat_media_signed_url_expiry_enabled`, `chat_media_signed_url_ttl_hours`); when disabled, URLs use `expires=0` (signature-only).
- Profile / onboarding photos: max **25 MiB** per file; same image compression on store (`nahsenas.image_compression`).
- **`POST /api/chat/media/urls`** — batch mint signed `media_url` + `thumbnail_url` for up to 50 refs in a session (respects `media_state` for timed/view-once). List/poll clients use this when lean rows omit inline URLs.
- **sendMessage (2.13.0)** — hot path validates session/block and broadcasts ephemeral WS; **WS** runs [`ChatOutboundPipeline::finalizeWsAcceptance`](../../app/Services/Chat/ChatOutboundPipeline.php) inline (message insert TX, `.ChatMessagePersisted`, [`ChatMessagePostPersistSideEffects`](../../app/Services/Chat/ChatMessagePostPersistSideEffects.php)); **REST** returns **202** and enqueues [`PersistChatMessageJob`](../../app/Jobs/PersistChatMessageJob.php). Message insert uses `SELECT … FOR UPDATE` on the session row with `DatabaseDeadlockRetry`. Inbox sync runs after `.ChatMessagePersisted`, not in the message insert transaction. Webhook HTTP delivery remains async via `IntegrationEventDispatcher`.
- `ChatMessageResource` includes `reactions`, `read_state` (own), `is_read` (incoming) on **send** and reaction mutation responses.
- **`GET /chat/messages`** returns lean **`ChatMessageListResource`** rows (no signed `media_url`; batch-loaded reactions). Full media URLs remain on `POST /chat/messages` (201) and reaction endpoints. Page-1 list responses may be cached in Redis (`NAHSENAS_CHAT_MESSAGE_LIST_CACHE_TTL`, default 10s).
- Delivery is synchronous on the happy path; `DispatchIntegrationWebhookJob` handles retries after failure.

### Web SPA client cache (IndexedDB)

The member Web SPA persists chat data locally via Dexie ([`chat-message-store.ts`](../../resources/js/lib/chat-message-store.ts)):

| Table | Purpose |
|-------|---------|
| `messages` | Per-thread history + optimistic rows |
| `sessions` | Inbox metadata cache |
| `syncCursors` | `oldestLoadedId` / `newestKnownId` per session |
| `outbox` | Durable pending/failed sends keyed by `client_message_id` |

[`useMessagePolling`](../../resources/js/hooks/useMessagePolling.ts) hydrates from IndexedDB before a one-shot entry/reconnect fetch (`GET /api/chat/messages?page=1&per_page=20` → [`syncEntryWindow`](../../resources/js/lib/chat-message-store.ts)), then relies on WS for live updates; scroll-up history uses `before_id`. Chat commands (send/read/reaction/delete/media-view) are WS-only — outbox replay on reconnect. On entry sync, deleted-message fetch runs in parallel and must not hold “Updating…”. [`useChatMediaUrlHydration`](../../resources/js/hooks/useChatMediaUrlHydration.ts) batch-calls `POST /api/chat/media/urls` for image rows missing signed URLs and merges `media_url` / `thumbnail_url` into local state (inline bubbles prefer thumbnails; last 15 images load eagerly). [`useChatOutboxReplay`](../../resources/js/hooks/useChatOutboxReplay.ts) replays outbox rows when WS reconnects. Threads are virtualized in [`ChatMessageList.tsx`](../../resources/js/components/chat/ChatMessageList.tsx) via `@tanstack/react-virtual`. Chat header shows Telegram-style status (`Connecting…` / `Updating…` / empty when synced).

> `seen_at` / `liked_at` on `chat_messages` remain **anonymous-link only**; general chat uses the tables above.

### Get active quirk

If no session: `GET /chat/active` may return `{ "session": null }` instead of a bare resource — clients should handle both empty resource and wrapper.

### Web SPA routes

| Path | Page |
|------|------|
| `/chat` | Inbox hub (no auto-open thread) |
| `/chat/random` | Random queue |
| `/chat/:sessionId` | Thread |
| `/likes` | Received likes inbox (BottomNav) |
| `/plans` | Plan catalog + purchase (Profile menu / BottomNav; gateway return `?invoice_id=`) |
| `/plans/payment/:paymentId` | Payment status poll |
| `/games` | Games hub (BottomNav); Quiz Battle in-progress pinned; queue entry for Quiz Battle / ToD |
| `/games/quiz-battle/queue` | Quiz Battle opponent-gender queue |
| `/games/quiz-battle/:gameSessionId` | Dedicated Quiz Battle session UI (chat drawer uses same chat session WS) |

**Chat thread UX:** outbound send (text/media/voice) always scrolls the viewport to the latest message. Composer controls and the scroll-to-bottom FAB use fixed physical layout (attach left, send/FAB right) in both LTR and RTL locales; message rows keep the existing LTR grid alignment from `app.css`.
| `/match` | Redirect → `/chat/random` |

---

## 17. Locations (countries, provinces & cities)

- **`countries`** table; Iran seeded; other countries auto-created during AI onboarding.
- **31 Iran provinces** + full city catalog seeded with slug and sort order (linked to Iran country).
- Public endpoints (no auth) for dropdowns in profile and filter UI. `GET /location/provinces` accepts optional `country_id`.
- Cached 24h by default (`NAHSENAS_LOCATION_CACHE_TTL`).
- **Admin Locations catalog (contract 11.1.0)** — Admin SPA `/admin/locations` with **Cities** + **Provinces** tabs. Cities CRUD (`AdminCityCatalogService`): list with `user_count` + `is_ai_created` (`sort_order=999`), create under existing province, rename / lat-lon / sort_order, hard delete (nulls `users.city_id`). Provinces CRUD (`AdminProvinceCatalogService`): list with `city_count` + `user_count`, create under existing country, rename / sort_order, hard delete (cascades cities). Helper selects: `/api/admin/location-options/countries|provinces`. Every mutation calls `LocationService::forgetAll()`. No country admin CRUD; no merge. Duplicate names → `admin.city_duplicate_name` / `admin.province_duplicate_name`.

Discovery location ranking uses `users.province_id` / `city_id` (city-first buckets in the default profile and admin rules).

---

## 18. Background jobs and scheduling

Each job is routed to a dedicated **action queue** named `core_{domain}_{sub_entity}_{action}` (see [`App\Enums\ActionQueue`](app/Enums/ActionQueue.php)). This is separate from the **random match waiting list** (`random_queue:searching` read model).

| Job | Trigger | Action queue | Default workers (prod) |
|-----|---------|--------------|------------------------|
| `PersistChatMessageJob` | REST chat send accept (WS runs inline) | `core_chat_cold_side_effects` | 8 |
| `ProcessChatMessageColdSideEffectsJob` | Legacy/delegates to post-persist service; not enqueued on member send happy path | `core_chat_cold_side_effects` | 8 |
| `PublishChatMessageRealtimeJob` | System/server-generated messages only | `core_realtime_broadcast` | 32 |
| `ProcessRandomQueueJob` | After join queue | `core_matching_random_match_process` | 10 |
| `DispatchIntegrationWebhookJob` | After any outbound event | `core_integration_webhook_dispatch` | 12 |
| `ExpireDirectRequestsJob` | Scheduler every 5 min | `core_direct_request_expire` | 2 |
| `DispatchAiMatchDailyRemindersJob` | Scheduler every minute | `core_ai_match_daily_reminder` | 1 |
| `SendAiMatchDailyReminderChunkJob` | From daily reminder coordinator | `core_ai_match_daily_reminder` | (shared) |
| `GenerateAiMatchListJob` | From `GET /ai-match/list` when list missing | `core_ai_match_daily_reminder` | (shared) |
| `DispatchOnboardingIncompleteRemindersJob` | Scheduler every minute | `core_onboarding_incomplete_reminder` | 1 |
| `SendOnboardingIncompleteReminderChunkJob` | From incomplete-onboarding coordinator | `core_onboarding_incomplete_reminder` | (shared) |
| `DispatchNeverChattedRebuildJob` | Scheduler every minute (runs at 05:00 Asia/Tehran) | `core_direct_request_expire` | (shared) |
| `DeliverSystemBroadcastJob` | Admin broadcast create | `core_admin_broadcast_deliver` | 2 |
| `AdminFaceDetectionScanJob` | Admin gallery face-detection scan (5.30.0) | `core_admin_face_detection_scan` | 1 |
| `AdminFaceDetectionAvatarScanJob` | Admin orphan avatar_path scan (5.30.1) | `core_admin_face_detection_scan` | 1 |
| `ExtractOnboardingCollectableTagsJob` | End of AI onboarding (after questions + match preview) | `core_onboarding_tag_extraction` | 1 |
| `SynthesizeOnboardingProfileTextJob` | After catalog tag extract (`extracted_at`) | `core_onboarding_profile_text_synthesis` | 1 |

Chat send (contract **2.13.0**) accepts on the hot path (WS whisper or REST **202**), broadcasts ephemeral `.ChatMessageReceived` / `.ChatMessageSent` (`id` may be `null`; `client_message_id` required). **WS whisper** runs [`ChatOutboundPipeline::finalizeWsAcceptance`](../../app/Services/Chat/ChatOutboundPipeline.php) inline in [`RealtimeClientEventHandler`](../../app/Services/Realtime/RealtimeClientEventHandler.php): persist via [`ChatOutboundPersistService`](../../app/Services/Chat/ChatOutboundPersistService.php), `.ChatMessagePersisted`, then [`ChatMessagePostPersistSideEffects`](../../app/Services/Chat/ChatMessagePostPersistSideEffects.php) (inbox sync, inbox WS, webhook enqueue). **REST** enqueues [`PersistChatMessageJob`](../../app/Jobs/PersistChatMessageJob.php) on `core_chat_cold_side_effects` (same persist + post-persist when the job runs). Reply targets may use `reply_to_client_message_id`; persist resolves via [`ChatClientMessageIdempotencyStore`](../../app/Services/Chat/ChatClientMessageIdempotencyStore.php) and retries (queue) when the parent is still pending. Web SPA and Mini App integrators show outbound **sent** on accept, render inbound ephemeral before persist, **merge** `GET /api/chat/messages` into local cache (IndexedDB / platform store), rebind on `.ChatMessagePersisted`, and tail-merge while WS is connected — see [PLATFORM_INTEGRATION.md §13.2](../platform-integration/PLATFORM_INTEGRATION.md#132-ws-first-mini-app-integration-contract-2130). [`PublishChatMessageRealtimeJob`](../../app/Jobs/PublishChatMessageRealtimeJob.php) remains for system/server-generated messages. Other realtime events use queued `ShouldBroadcast` on `core_realtime_broadcast` (see [§27](#27-real-time-laravel-reverb)).

All outbound integration events enqueue [`DispatchIntegrationWebhookJob`](app/Jobs/DispatchIntegrationWebhookJob.php) via [`IntegrationEventDispatcher`](app/Services/Integration/IntegrationEventDispatcher.php).

### Queue workers

**Docker / production** — the `queue` service runs:

```bash
php artisan queue:workers
```

This starts `NAHSENAS_QUEUE_WORKERS_*` processes per queue (see `config/nahsenas.php` → `queues.workers`). Per-queue `--sleep` is configured in `queues.worker_options` (`core_realtime_broadcast` uses `sleep=0`).

**Local host (single listener)** — consume all action queues in priority order:

```bash
php artisan queue:work --queue=core_realtime_broadcast,core_matching_random_match_process,core_matching_truth_or_dare_process,core_matching_quiz_battle_process,core_integration_webhook_dispatch,core_direct_request_expire,core_admin_broadcast_deliver,core_onboarding_tag_extraction,core_onboarding_profile_text_synthesis
```

Use **Redis** for `QUEUE_CONNECTION` in production.

**Deploy transition:** if any jobs remain on the legacy `default` queue after deploy, drain once with `php artisan queue:work --queue=default --stop-when-empty`.

### Artisan

| Command | Schedule | Purpose |
|---------|----------|---------|
| `admin:warm-member-analytics` | every 15 minutes | Rebuilds `admin:member_analytics:v4` cache snapshot for the admin Member analytics page |
| `admin:warm-member-leaderboard` | every 5 minutes | Rebuilds `admin:member_leaderboard:v1:{range}` for all ranges (`today`, `last_7d`, `last_30d`, `all`) |
| `chat:rebuild-never-chatted` | manual (also via `DispatchNeverChattedRebuildJob` at 05:00 Tehran) | Rebuild Redis SET `chat:never_chatted` for discovery/public-profile `has_chat` |
| `chat:inbox-backfill` | manual | Rebuild `member_chat_inbox` from sessions |
| `chat:warm-recent-session-cache` | manual | Warm Redis recent_session keys |
| `profile:backfill-face-detection` | manual (post-deploy 5.22.0) | Re-run MediaPipe on gallery photos + sync `users.has_face_in_profile` (`--dry-run` supported). Requires Compose service `face-detector`. For human-reviewed hard purge of no-face photos, use Admin SPA `/admin/face-detection` (contract **5.30.0**) instead. |

Member analytics service: [`AdminMemberAnalyticsService`](../../app/Services/Admin/AdminMemberAnalyticsService.php) (+ [`BuildsExtendedMemberAnalytics`](../../app/Services/Admin/Concerns/BuildsExtendedMemberAnalytics.php)). UI: `/admin/members/analytics` (React + Recharts). APIs: `GET/POST /api/admin/analytics/members` (+ `/refresh`). Contract **5.3.0** adds hourly activity, social funnel, time-to-value, market health, engagement tiers, and classic retention fields. Presence sampling writes `user_activity_events` via [`UserActivityEventRecorder`](../../app/Services/Analytics/UserActivityEventRecorder.php).

**Per-member** analytics (Customer 360 Analytics tab, contract **5.24.0**): [`AdminMemberUserAnalyticsService`](../../app/Services/Admin/AdminMemberUserAnalyticsService.php) — `GET /api/admin/members/{user}/analytics`. Reuses the same presence/coin/domain signals scoped to one `user_id`; does not read or write `admin:member_analytics:v4`.

**Engagement leaderboard** (contract **5.25.0**): [`AdminMemberLeaderboardService`](../../app/Services/Admin/AdminMemberLeaderboardService.php) — `GET/POST /api/admin/analytics/members/leaderboard` (+ `/refresh`). Message-first weighted top 50 for active members; UI `/admin/members/leaderboard`. Cached 300s per range; warmed by `admin:warm-member-leaderboard`.

---

## 19. Read models and caching

Read models use Laravel `Cache` store configured by `NAHSENAS_READ_MODEL_STORE` (default `redis`; tests use `array`).

| Key pattern | Value | Invalidated when |
|-------------|-------|------------------|
| `auth:sanctum:{token_hash}` | token id, user id, abilities | logout / token delete |
| `user:{id}:platforms` | linked platform set | link / unlink platform |
| `account:me:{userId}` | account me JSON | profile / wallet / platform change |
| `spend_quote:{reason}:{hash}` | quote JSON | pricing / product_settings change |
| `random_match:pricing` | filter types + prices | admin economy update |
| `profile:own:{userId}` | own profile JSON (**forever**; warm-on-write) | profile / photo / tag / location / onboarding update |
| `profile:public:{viewerId}:{targetId}` | public profile JSON | target profile change, block |
| `miniapp:bootstrap:{userId}` | Mini App bootstrap JSON (**forever**; warm-on-write; `subscription` / `entitlements` / `remaining_quotas` overlaid live on serve) | profile / subscription / likes received / realtime / auth token / onboarding |
| `discovery:feed:{viewerId}:{filterHash}` | ranked id list | exhausted / filter change (when not exhausted) / block invalidate |
| `discovery:rendered:{viewerId}:{filterHash}:{page}` | list page JSON | same as feed; also stale `period_id` rebuild |
| `discovery:exhausted:{viewerId}` | `{ period_id, expires_at }` | TTL = cooldown minutes; idempotent mark |
| `discovery:feed_hashes:{viewerId}` | filter fingerprints with cached feeds | invalidateForViewer |
| `chat:never_chatted` | Redis SET of onboarded user ids with zero `chat_sessions` rows (`has_chat` false when member) | Daily 05:00 Tehran rebuild; onboarding complete SADD; restart/delete SREM |
| `ai_match:list:{viewerId}:{period}` | AI Match list JSON | unlock / regenerate |
| `likes:received:{viewerId}` | Received likes list JSON | like / unlock / mutual match / block |
| `profile_views:received:{viewerId}` | Received profile-views list JSON | record / unlock / block |
| `blocked_users:{viewerId}` | blocked user id set | block / unblock |
| `chat:inbox:{userId}:page1:{perPage}` | inbox page JSON | pin/unpin; partial patch on send |
| `chat_requests:incoming:{userId}` | incoming requests JSON | request create/accept/expire |
| `random_match:status:{userId}` | queue + session snapshot | join / leave / match |
| `settings:{userId}` | merged preferences | PUT settings |
| `realtime:config:static:{contract}` | events, commands, reverb host | contract bump |
| `realtime:config:{userId}` | per-user channel name | rare |
| `user:{id}:active_session` | session id | Session end / create |
| `wallet:balance:{user_id}` | int balance | Wallet spend/grant |
| `locations:provinces:{countryId\|all}` | province list | Deploy/seed |
| `locations:cities:{province_id}` | city list | Deploy/seed |
| `random_queue:searching` | map user_id → timestamp | enqueue/dequeue |
| `admin:member_analytics:v4` | full member analytics JSON | TTL 900s; `POST .../refresh` or `admin:warm-member-analytics` |
| `admin:member_user_analytics:{userId}:{range}` | per-member Customer 360 Analytics JSON | TTL 60s; invalidated with member insights cache |
| `admin:member_leaderboard:v1:{range}` | engagement leaderboard top 50 JSON | TTL 300s; `POST .../leaderboard/refresh` or `admin:warm-member-leaderboard` |

**Read SLO (contract 2.17.4):** warmed authenticated reads target **&lt;100ms** server TTFB; k6 default `THRESHOLD_READ_P95_MS=100`.

**Source of truth remains MySQL.** Cache is best-effort acceleration only. Cached read services may return `JsonResource` on miss and a resolved `array` on hit — consumers that compose payloads must use `*Payload()` helpers (e.g. `getMePayload`, `getPayload`) rather than assuming a resource instance. Nested PHP objects inside cached arrays are normalized via [`ReadModelPayloadNormalizer`](app/Support/ReadModelPayloadNormalizer.php) on cache get/put (JSON round-trip) so Redis does not yield `__PHP_Incomplete_Class` on nested `province` / `city` slices.

**Member preferences:** `users.member_preferences` JSON is normalized on read via `MemberPreferencesNormalizer` (array passthrough, one `json_decode` for JSON strings, otherwise `[]`) so corrupt legacy rows do not break `GET /api/settings`.

---

## 20. Configuration

### `config/nahsenas.php`

| Key | Env | Default | Description |
|-----|-----|---------|-------------|
| `reveal_random_match_profile_coins` | `NAHSENAS_REVEAL_COINS` | 10 | Reveal partner cost |
| `ai_match_unlock_profile_coins` | `NAHSENAS_AI_MATCH_UNLOCK_COINS` | 10 | AI Match profile unlock cost |
| `ai_match_daily_reminder_enabled` | `NAHSENAS_AI_MATCH_DAILY_REMINDER_ENABLED` | true | Send `AiMatchDailyReady` notifications |
| `ai_match_daily_reminder_time` | `NAHSENAS_AI_MATCH_DAILY_REMINDER_TIME` | 09:00 | Tehran HH:MM for AI Match reminders |
| `ai_match_reminder_interval_days` | `NAHSENAS_AI_MATCH_REMINDER_INTERVAL_DAYS` | 3 | Min Tehran calendar days between `AiMatchDailyReady` per user |
| `onboarding_incomplete_reminder_enabled` | `NAHSENAS_ONBOARDING_INCOMPLETE_REMINDER_ENABLED` | true | Send `OnboardingIncompleteReminder` webhooks |
| `onboarding_incomplete_reminder_delay_hours` | `NAHSENAS_ONBOARDING_INCOMPLETE_REMINDER_DELAY_HOURS` | 24 | Hours after signup before first nudge |
| `onboarding_incomplete_reminder_interval_hours` | `NAHSENAS_ONBOARDING_INCOMPLETE_REMINDER_INTERVAL_HOURS` | 24 | Hours between repeats |
| `onboarding_incomplete_reminder_max_repeats` | `NAHSENAS_ONBOARDING_INCOMPLETE_REMINDER_MAX_REPEATS` | 3 | Max sends per member (1–10) |
| `onboarding_incomplete_reminder_message` | `NAHSENAS_ONBOARDING_INCOMPLETE_REMINDER_MESSAGE` | (Persian default) | Reminder body / preview |
| `onboarding_incomplete_reminder_button_text` | `NAHSENAS_ONBOARDING_INCOMPLETE_REMINDER_BUTTON_TEXT` | باز کردن اپ | Mini App button label |
| `ai_match_cooldown_days` | `NAHSENAS_AI_MATCH_COOLDOWN_DAYS` | 7 | AI Match unlock cooldown (one-way; 0 disables) |
| `match_cooldown_days` | `NAHSENAS_MATCH_COOLDOWN_DAYS` | 7 | Random Match rematch avoidance window |
| `location_cache_ttl` | `NAHSENAS_LOCATION_CACHE_TTL` | 86400 | Province/city cache seconds |
| `sanctum_token_cache_ttl` | `NAHSENAS_SANCTUM_TOKEN_CACHE_TTL` | 60 | Sanctum token resolve cache |
| `user_platform_linkage_cache_ttl` | `NAHSENAS_USER_PLATFORM_LINKAGE_CACHE_TTL` | 300 | Linked platforms per user |
| `spend_quote_cache_ttl` | `NAHSENAS_SPEND_QUOTE_CACHE_TTL` | 300 | Spend quote preview cache |
| `profile_own_cache_ttl` | `NAHSENAS_PROFILE_OWN_CACHE_TTL` | 30 | **Deprecated for own profile** — `profile:own` is forever + warm-on-write (3.7.0); env kept for compatibility |
| `profile_public_cache_ttl` | `NAHSENAS_PROFILE_PUBLIC_CACHE_TTL` | 60 | Public profile response cache |
| `blocked_users_cache_ttl` | `NAHSENAS_BLOCKED_USERS_CACHE_TTL` | 60 | Blocked user ids per viewer |
| `incoming_requests_cache_ttl` | `NAHSENAS_INCOMING_REQUESTS_CACHE_TTL` | 30 | Incoming chat requests list |
| `random_match_status_cache_ttl` | `NAHSENAS_RANDOM_MATCH_STATUS_CACHE_TTL` | 10 | Random match status snapshot |
| `settings_cache_ttl` | `NAHSENAS_SETTINGS_CACHE_TTL` | 60 | Merged member preferences |
| `realtime_config_cache_ttl` | `NAHSENAS_REALTIME_CONFIG_CACHE_TTL` | 300 | Per-user realtime config slice |
| `chat_inbox_list_cache_ttl` | `NAHSENAS_CHAT_INBOX_LIST_CACHE_TTL` | 60 | Inbox page-1 list cache |
| `read_model_store` | `NAHSENAS_READ_MODEL_STORE` | redis | Cache store name |
| `queues.workers.*` | `NAHSENAS_QUEUE_WORKERS_REALTIME_BROADCAST` | 32 | Workers for `core_realtime_broadcast` |
| `queues.workers.*` | `NAHSENAS_QUEUE_WORKERS_MATCHING_RANDOM_MATCH_PROCESS` | 10 | Workers for `core_matching_random_match_process` |
| `queues.workers.*` | `NAHSENAS_QUEUE_WORKERS_MATCHING_TRUTH_OR_DARE_PROCESS` | 1 | Workers for `core_matching_truth_or_dare_process` |
| `queues.workers.*` | `NAHSENAS_QUEUE_WORKERS_MATCHING_QUIZ_BATTLE_PROCESS` | 1 | Workers for `core_matching_quiz_battle_process` |
| `queues.workers.*` | `NAHSENAS_QUEUE_WORKERS_INTEGRATION_WEBHOOK_DISPATCH` | 12 | Workers for `core_integration_webhook_dispatch` |
| `queues.workers.*` | `NAHSENAS_QUEUE_WORKERS_DIRECT_REQUEST_EXPIRE` | 2 | Workers for `core_direct_request_expire` |
| `queues.workers.*` | `NAHSENAS_QUEUE_WORKERS_ADMIN_BROADCAST_DELIVER` | 2 | Workers for `core_admin_broadcast_deliver` |
| `queues.workers.*` | `NAHSENAS_QUEUE_WORKERS_ADMIN_FACE_DETECTION_SCAN` | 1 | Workers for `core_admin_face_detection_scan` (admin gallery re-scan) |
| `queues.workers.*` | `NAHSENAS_QUEUE_WORKERS_ONBOARDING_TAG_EXTRACTION` | 1 | Workers for `core_onboarding_tag_extraction` (async catalog tag extract) |
| `queues.workers.*` | `NAHSENAS_QUEUE_WORKERS_ONBOARDING_PROFILE_TEXT_SYNTHESIS` | 1 | Workers for `core_onboarding_profile_text_synthesis` |
| `ai_provider` | `NAHSENAS_AI_PROVIDER` | `log` | `log` → mock; `openai` / `iranrouter` / `deepseek` → OpenAI-compatible LLM |
| `openai.base_url` | `OPENAI_BASE_URL` | `https://api.openai.com/v1` | Active preset mirrored from provider; admin Settings → AI overrides at runtime |
| `openai.api_key` | `OPENAI_API_KEY` | *(empty)* | Bootstrap fallback API token (or `IRANROUTER_API_KEY` / `DEEPSEEK_API_KEY`) |
| `openai.model` | `OPENAI_MODEL` | `gpt-4o` | Chat/completions model (`IRANROUTER_MODEL` default `deepseek-flash`) |
| `openai.vision_model` | `OPENAI_VISION_MODEL` | `gpt-4o` | Legacy setting (unused for profile photos since 5.22.0; face gate uses MediaPipe) |
| `llm_presets.iranrouter.*` | `IRANROUTER_*` | `https://iranrouter.net/api/v1` | IranRouter OpenAI-compatible gateway ([docs](https://iranrouter.net/docs)) |
| `llm_presets.deepseek.*` | `DEEPSEEK_*` | `https://api.deepseek.com` | DeepSeek OpenAI-compatible API |
| `face_detector.url` | `FACE_DETECTOR_URL` | `http://face-detector:8081` | Internal MediaPipe face-detector base URL |
| `face_detector.timeout_ms` | `FACE_DETECTOR_TIMEOUT_MS` | `1000` | Sync face-detect HTTP timeout |

### Recommended `.env` (production)

```env
DB_CONNECTION=mysql
DB_DATABASE=nahsenas
QUEUE_CONNECTION=redis
CACHE_STORE=redis
NAHSENAS_READ_MODEL_STORE=redis
NAHSENAS_QUEUE_WORKERS_REALTIME_BROADCAST=32
NAHSENAS_QUEUE_WORKERS_MATCHING_RANDOM_MATCH_PROCESS=10
NAHSENAS_QUEUE_WORKERS_INTEGRATION_WEBHOOK_DISPATCH=12
NAHSENAS_QUEUE_WORKERS_DIRECT_REQUEST_EXPIRE=2
NAHSENAS_QUEUE_WORKERS_ADMIN_BROADCAST_DELIVER=2
REVERB_SCALING_ENABLED=true
REVERB_APP_MAX_CONNECTIONS=15000
MONITORING_SAMPLE_DB_QUERIES=0.25
NAHSENAS_AI_PROVIDER=openai
OPENAI_API_KEY=

# Or IranRouter (same OpenAI-compatible client):
# NAHSENAS_AI_PROVIDER=iranrouter
# IRANROUTER_API_KEY=ir-…
# IRANROUTER_MODEL=deepseek-flash
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=
REVERB_APP_KEY=
REVERB_APP_SECRET=
REVERB_HOST=ws.example.com
REVERB_PORT=443
REVERB_SCHEME=https
VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST=ws.example.com
VITE_REVERB_PORT=443
VITE_REVERB_SCHEME=https
```

See [.env.example](.env.example).

---

## 21. Error handling

Configured in `bootstrap/app.php`. API routes set locale from `Accept-Language` (`fa` / `en`) for Laravel validation messages.

| Exception / source | HTTP | Body |
|--------------------|------|------|
| `InsufficientBalanceException` | 402 | message, code, required, available |
| `BusinessRuleException` | 422 | message, code?, params? |
| Laravel validation | 422 | message, errors |
| Member auth middleware | 401 | message, code |
| Admin / account middleware | 403 | message, code?, account_status? |

Stable error codes are defined in `App\Support\ApiErrorCode`. AI Match adds `ai_match.candidate_not_found` and `ai_match.already_unlocked` (`ai_match.profile_locked` is reserved but not emitted by current endpoints). The web/admin UI maps `code` to translated copy via `resources/js/i18n/locales/*/errors.*` using `resolveApiErrorMessage()`.

All `/api/*` requests render exceptions as JSON.

---

## 22. Local setup and operations

### Prerequisites

- PHP 8.3+, Composer
- MySQL 8
- Redis (recommended for queue + cache)

### Install

```bash
composer install
cp .env.example .env
php artisan key:generate

# Configure MySQL + Redis in .env, then:
php artisan migrate --seed
```

`db:seed` always runs `TruthOrDareCategoriesSeeder`. When `APP_ENV=local`, it also runs `TruthOrDareQuestionsSeeder` (~40 sample en/fa questions). Refresh questions only:

```bash
php artisan db:seed --class=TruthOrDareQuestionsSeeder
```

### Sanctum

If not published yet:

```bash
php artisan vendor:publish --provider="Laravel\Sanctum\SanctumServiceProvider"
```

(`personal_access_tokens` migration is already in `database/migrations`.)

### Run

```bash
php artisan serve
php artisan queue:work --queue=core_realtime_broadcast,core_matching_random_match_process,core_matching_truth_or_dare_process,core_matching_quiz_battle_process,core_integration_webhook_dispatch,core_direct_request_expire,core_admin_broadcast_deliver,core_onboarding_tag_extraction,core_onboarding_profile_text_synthesis
```

### Health check

`GET /up` — Laravel health endpoint (not under `/api`).

---

## 23. Testing

See **[TESTING.md](TESTING.md)** for the full domain matrix, integration auth patterns, coverage commands, and gap list.

```bash
make test          # Docker
php artisan test   # Host
```

---

## 24. Extension points

| Feature | How to extend |
|---------|----------------|
| New messenger platform | Add enum + `nahsenas.integrations.*` env; build external service per [PLATFORM_INTEGRATION.md](../platform-integration/PLATFORM_INTEGRATION.md) (include media inbound/outbound recipe in §13) |
| Discovery browse | New services + tables; reuse provinces/cities |
| New chat product line | Add `ChatProductLine` case + service/controller/routes; reuse `chat_sessions` and `ChatInboxService` (see `DirectChat` as reference) |
| Admin pricing | CRUD via Admin Economy API |
| Payment gateway | Add a `PaymentGateway` enum case + a driver implementing `PaymentGatewayInterface` + one `PaymentGatewayManager` registry entry + config under `nahsenas.payment.gateways.*`. No controller/route changes (see `BluePayGateway`, `FakePaymentGateway`). |
| Coin plan pricing | Plans store coins + discount only; price is derived from `CoinRate` via `CoinPlanPricingService`. Adjust discount handling there. |
| WebSockets | Separate gateway; API remains source of truth |
| Member theme preferences | Extend `member_preferences` JSON + `GET/PUT /settings`; hydrate from API on login |

---

## 25. Web SPA and theming

The member and admin UIs are a **React SPA** (`resources/js/`, bootstrapped from `resources/views/app.blade.php`). Styling uses **Tailwind CSS v4** with design tokens declared in `resources/css/app.css`.

### Theme model

Users pick a **color palette** (default, ocean, forest, sunset, rose) and a **mode** (light / dark) from the Home screen theme picker. The choice is persisted in `localStorage` and applied globally on `<html>` via:

- `data-theme-color`
- `data-theme-mode`

Implementation lives in:

| File | Role |
|------|------|
| `resources/js/lib/theme.ts` | Storage keys, `applyDocumentTheme()`, boot-time init |
| `resources/js/hooks/useTheme.ts` | React hook for live updates |
| `resources/css/app.css` | `@theme` defaults + per-palette/mode CSS variable overrides |
| `resources/js/components/theme/ThemePickerSheet.tsx` | UI |

Each palette × mode combination overrides semantic CSS variables (`--color-brand`, `--color-background`, `--color-foreground`, `--color-muted`, `--color-muted-foreground`, `--color-border`, `--color-card`).

### Mandatory rule: theme-aware components

**Every UI component and page must respond correctly to light and dark mode** (and to all color palettes). This is a code-review requirement, not optional polish.

When building or changing UI:

1. **Use semantic Tailwind tokens** tied to the theme variables — not hardcoded light-only colors.

   | Use | Do not use |
   |-----|------------|
   | `bg-background`, `bg-card`, `bg-muted` | `bg-white`, `bg-zinc-50`, `bg-zinc-100` |
   | `text-foreground` | `text-zinc-900`, `text-zinc-800`, `text-zinc-700` |
   | `text-muted-foreground` | `text-zinc-500`, `text-zinc-400`, `text-zinc-600` |
   | `border-border` | `border-zinc-200`, `border-zinc-100` |
   | `ring-border` | `ring-zinc-*` |
   | `bg-brand`, `text-brand` | Fixed hex/hue for accents (except swatch previews) |

2. **Shared primitives first** — extend `resources/js/components/ui/*` (Button, Input, Select, Card, Dialog, etc.) rather than duplicating surface styles in pages.

3. **Status / alert colors** — prefer opacity-based utilities that work on both modes, e.g. `bg-red-500/10 border-red-500/30`, `bg-amber-500/15`, `bg-emerald-500/15`, instead of `bg-red-50`, `bg-amber-50`.

4. **Do not use Tailwind `dark:` variants** — the app does not toggle a `.dark` class. Theme switching is entirely via `data-theme-*` attributes and CSS variables.

5. **Test both modes** — after UI changes, verify light and dark with at least two color palettes (e.g. default + ocean).

### Adding a new color palette

1. Add the id to `ThemeColor` and `THEME_COLORS` in `resources/js/lib/theme.ts`.
2. Add `[data-theme-color='…'][data-theme-mode='light'|'dark']` blocks in `resources/css/app.css`.
3. Add i18n label under `theme.color*` in `resources/js/i18n/locales/en.json` and `fa.json`.
4. Add a swatch entry in `ThemePickerSheet`.

### Real-time updates (Echo)

The SPA uses Laravel Echo (`laravel-echo`, `pusher-js`) against Reverb. Connection metadata comes from `GET /api/realtime/config` (also available as WS bootstrap slice `realtime`); channel auth uses the Sanctum token on `POST /api/broadcasting/auth`. Mini Apps use a **bridge token** minted via `POST /api/realtime/token` (integration backend only; non-expiring, contract **5.0.0**). **Member product** is WS-only via `client-member-rpc` (and specialized chat whispers) for Mini Apps / Web SPA. Retired member HTTP returns **410**. Multipart media / payment initiate / push remain HTTP. **Contract 5.16.0:** `POST /api/chat/messages` is allowlisted again for webhook bots / integrators (same `ChatOutboundPipeline` delivery as whisper); Mini Apps **must not** use that REST path — whisper `client-send-message` instead. RPC `POST chat/messages` returns `rpc.http_only`.

**PWA:** [`vite-plugin-pwa`](../../vite.config.js) registers a service worker in production ([`pwa-register.ts`](../../resources/js/lib/pwa-register.ts)). Optional **Web Push** uses `POST/DELETE /api/push-subscriptions` with VAPID keys (`VAPID_*` env). Push delivery is best-effort when the tab is closed; Reverb remains the primary in-app channel.

**Code splitting:** Chat routes and admin pages load via `React.lazy()` in [`router.tsx`](../../resources/js/router.tsx).

**Frontend tests:** Vitest unit tests for chat lib helpers — `npm run test:run` ([§23](#23-testing)).

### Exceptions

- **`AdminSidebar`** intentionally keeps a fixed dark chrome (`bg-zinc-900`) for contrast with the admin content area; the main admin surface (header, tables, forms, stat cards) uses semantic tokens and follows the global theme.
- **Member analytics** (`/admin/members/analytics`, contract **6.8.0** age buckets / **5.3.0** KPI surface) uses **Recharts** for donut / bar / area / funnel charts plus a day×hour heatmap over the cached `GET /api/admin/analytics/members` snapshot (`admin:member_analytics:v4`).
- **Customer 360 Analytics** (`/admin/members/{id}` → Analytics tab, contract **5.24.0**) reuses the same Recharts components for per-member series/funnels over `GET /api/admin/members/{user}/analytics` (`admin:member_user_analytics:{userId}:{range}`).
- **Decorative gradients** (e.g. wallet balance card) may use fixed brand colors when text on top remains readable.

---

## 26. Monitoring and observability

Full runbook: **[MONITORING.md](MONITORING.md)**.

### Stack (Docker)

Always-on with `make up`: **Prometheus** (`:9090`), **Grafana** (`:3000`), **Loki**, **Promtail**, **redis_exporter**, **mysqld_exporter**, **nginx_exporter**, **php_fpm_exporter**.

### Application

| Piece | Location |
|-------|----------|
| Config | [`config/monitoring.php`](config/monitoring.php), [`config/prometheus.php`](config/prometheus.php) |
| Metrics service | [`app/Services/Observability/NahsenasMetrics.php`](app/Services/Observability/NahsenasMetrics.php) |
| HTTP middleware | [`RecordHttpMetrics`](app/Http/Middleware/RecordHttpMetrics.php), [`AssignRequestContext`](app/Http/Middleware/AssignRequestContext.php) |
| DB listener | [`MonitoringServiceProvider`](app/Providers/MonitoringServiceProvider.php) |
| Read-model timing | [`ReadModelMetricsRecorder`](app/Services/Observability/ReadModelMetricsRecorder.php) |

Prometheus registry uses **Redis** in production so `php` and `queue` workers share counters/histograms.

### Tests

`MONITORING_ENABLED=false` in [`phpunit.xml`](phpunit.xml); observability middleware is not loaded when `APP_ENV=testing`.

---

## 27. Real-time (Laravel Reverb)

Web clients connect to **Laravel Reverb** via **Laravel Echo** + **pusher-js**. Messenger platforms continue to use queued HTTP webhooks ([PLATFORM_INTEGRATION.md §9](PLATFORM_INTEGRATION.md#9-flow-d--outbound-webhooks-core--you)).

### Backend

| Piece | Location |
|-------|----------|
| Broadcaster | [`MemberRealtimeBroadcaster`](app/Services/Realtime/MemberRealtimeBroadcaster.php) |
| Events | [`app/Events/Realtime/*`](app/Events/Realtime/) — `ShouldBroadcast` + `ShouldDispatchAfterCommit` on `core_realtime_broadcast` |
| Chat hot path (member send) | [`ChatOutboundPipeline`](../../app/Services/Chat/ChatOutboundPipeline.php) — WS inline ephemeral + persist + `.ChatMessagePersisted`; REST ephemeral + `PersistChatMessageJob` |
| Chat post-persist | [`ChatMessagePostPersistSideEffects`](../../app/Services/Chat/ChatMessagePostPersistSideEffects.php) — inbox sync, inbox WS, webhook enqueue (inline after `.ChatMessagePersisted`) |
| Channels | [`routes/channels.php`](routes/channels.php) — `user.{id}`, `session.{id}` |
| Config endpoint | [`RealtimeController`](app/Http/Controllers/Api/RealtimeController.php) → `GET /api/realtime/config` |
| Bridge token mint | [`RealtimeTokenController`](app/Http/Controllers/Api/RealtimeTokenController.php) → `POST /api/realtime/token`; [`IntegrationRealtimeTokenService`](app/Services/Realtime/IntegrationRealtimeTokenService.php) |
| Member token mint | [`IntegrationMemberTokenController`](app/Http/Controllers/Api/IntegrationMemberTokenController.php) → `POST /api/account/member-token`; [`IntegrationMemberTokenService`](app/Services/Account/IntegrationMemberTokenService.php) |
| Scope middleware | [`EnsureMemberApiTokenScope`](app/Http/Middleware/EnsureMemberApiTokenScope.php) (`member.api`) — bridge tokens limited to realtime routes; prefers `currentAccessToken()`, falls back to bearer `findToken()` when absent |
| Channel auth | `Broadcast::routes` via [`RealtimeServiceProvider`](app/Providers/RealtimeServiceProvider.php) → `POST /api/broadcasting/auth` |

**Broadcast event names (client listens with leading `.`):** `MemberNotificationReceived`, `ChatMessageReceived`, `ChatMessageSent`, `ChatMessagePersisted`, `ChatMessageUpdated`, `ChatMessageDeleted`, `ChatSessionDeleted`, `ChatInboxUpdated`, `ChatReadReceiptUpdated`, `ChatReactionUpdated`, `RandomMatchStatusUpdated`, `TruthOrDareMatchStatusUpdated`, `QuizBattleMatchStatusUpdated`, `UserPresenceUpdated`, `TypingUpdated`, plus fetch replies `ChatInboxFetched`, `ChatMessagesFetched`, `ChatMessagesDeletedFetched`, `ChatMessagesEditedFetched`, `ChatFetchFailed`.

**Session channel payloads (selected):**

| Event | Key fields |
|-------|------------|
| `ChatReadReceiptUpdated` | `reader_user_id`, `last_read_message_id`, `partner_last_read_message_id` |
| `ChatMessagePersisted` | `client_message_id`, `id`, `session_id`, `sender_id`, `content_type`, `body`, media identity (`media_ref` / `media_kind` / `media_view_mode` / `media_view_duration_seconds`), optional `reply_to_message_id`, `reply_to`, `created_at`, `edited_at`, `is_edited` (contract **5.17.0**) |
| `ChatMessageDeleted` | `session_id`, `message_id`, `client_message_id`, `deleted_by_user_id`, `deleted_at` |
| `ChatSessionDeleted` | `session_id`, `for_both`, `deleted_by_user_id`, `deleted_at`, `history_cleared_before_message_id` (user channel; contract **5.1.0**) |
| `ChatMessageUpdated` | `viewer_user_id`, `message` (full ChatMessage; media-view state and body edits — contract **3.10.0**) |
| `ChatReactionUpdated` | `message_id`, `actor_user_id`, `action` (`set` \| `remove`), `emoji` (on set), `reactions` (post-action counts on WS hot path), optional `last_message_reactions_summary` |

**Web SPA client commands (Echo `whisper` on `private-session.{id}`; handled via `MessageReceived` → [`RealtimeClientEventHandler`](app/Services/Realtime/RealtimeClientEventHandler.php)):** `client-send-message`, `client-mark-read`, `client-set-reaction`, `client-remove-reaction`, `client-delete-message`, `client-edit-message`, `client-open-media-view`, `client-close-media-view`, `client-typing`, `client-fetch-messages`, `client-fetch-deleted-messages`, `client-fetch-edited-messages`. **User channel whispers:** `client-presence-heartbeat`, `client-fetch-inbox`, **`client-delete-chat`** (contract **5.1.0** — soft-delete inbox `{ session_id, for_both? }` → `.ChatSessionDeleted`), **`client-member-rpc`** (contract **5.0.0** / **5.0.1** — invoke retired member HTTP as `{ method, path, params, platform? }` → `.MemberRpcSucceeded` / `.MemberRpcFailed`; optional `platform` maps to `X-Platform` / `request.platform`; Mini Apps must send it, Web omits → `Web`), **`client-bootstrap-{profile|subscription|entitlements|remaining_quotas|likes|profile_views|realtime}`** → `.MemberBootstrapSliceFetched`, plus admin batch whispers. Fetch / RPC replies are **inline on the same connection** via [`RealtimeSocketResponder`](app/Services/Realtime/RealtimeSocketResponder.php). Soft-deleted messages use Laravel SoftDeletes on [`ChatMessage`](app/Models/ChatMessage.php) (global scope); admin/support paths use `withTrashed()`. Delete uses [`ChatMessageDeleteService`](app/Services/Chat/ChatMessageDeleteService.php) with Redis tombstones + per-participant deleted log (contract **2.23.0**). Edit uses [`ChatMessageEditService`](app/Services/Chat/ChatMessageEditService.php) with Redis pending-edit + edited log (contract **3.10.0**). Send/read/reaction/media-view hot-broadcast immediately and defer DB persist via queue jobs. Socket auth binds Sanctum user to socket id in [`BroadcastAuthController`](app/Http/Controllers/Api/BroadcastAuthController.php) and marks the member online. Member product REST is retired (**410**, contract **5.0.0**); HTTP allowlist covers media multipart, payments initiate, push, auth bootstrap, and realtime connect.

**RPC replay guard (contract 5.18.0):** [`RealtimeMemberRpcDispatcher`](app/Services/Realtime/RealtimeMemberRpcDispatcher.php) claims each `request_id` per member through [`RealtimeMemberRpcIdempotency`](app/Services/Realtime/RealtimeMemberRpcIdempotency.php) (Cache key `reverb:member-rpc:{userId}:{requestId}`, 5-minute TTL) before invoking `POST` / `PUT` / `PATCH` / `DELETE`. A replayed frame whose response was already recorded re-sends that frame verbatim; a replay arriving while the original is still running is dropped (`realtime.member_rpc.duplicate_request`) so the client's pending request is not settled early. `GET` / `HEAD` are not guarded. This is what stops a duplicated whisper from writing two `user_reports` rows.

**Partner presence privacy:** `member_preferences.online_status_visibility` (`Everybody` default \| `Nobody`) via `GET/PUT /api/settings`. [`MemberPresenceResolver`](app/Services/Presence/MemberPresenceResolver.php) redacts chat session/inbox partner `presence` and `.UserPresenceUpdated` payloads. Everybody: exact `is_online`, relative `last_seen_at` when offline. Nobody: always fuzzy `last_seen_bucket` (`Recently` \| `WeekAgo` \| `LongAgo`); never exposes exact online or typing to viewers.

**Hook points:** `IntegrationEventDispatcher` (notifications + chat messages), `ChatInboxService`, `ChatMessageReadService`, `ChatMessageReactionService`, `RandomMatchService`, `RandomMatcher`, `DirectRequestService` (cancel/expire → `ChatRequestUpdated`).

Preference gating uses `member_preferences.events` (same keys as notification push preferences). PHPUnit sets `BROADCAST_CONNECTION=null` so broadcasts are skipped unless tests fake specific event classes.

### Frontend

| Piece | Location |
|-------|----------|
| Echo factory | [`resources/js/lib/echo.ts`](resources/js/lib/echo.ts) |
| Provider | [`resources/js/providers/RealtimeProvider.tsx`](resources/js/providers/RealtimeProvider.tsx) |
| Session hook | [`resources/js/hooks/useSessionRealtime.ts`](resources/js/hooks/useSessionRealtime.ts) |
| React Query updates | [`resources/js/lib/realtime-events.ts`](resources/js/lib/realtime-events.ts) |
| Message list patches | [`resources/js/lib/chat-realtime-patches.ts`](resources/js/lib/chat-realtime-patches.ts) |

`RealtimeProvider` wraps the SPA in [`app.tsx`](resources/js/app.tsx). Chat threads subscribe to session channels for live messages and WS whispers; inbox/match/notifications may still use HTTP polling when the socket disconnects.

**Reconnection (deploy / Reverb restart):** The SPA keeps a **singleton** Echo instance and relies on Pusher-js auto-reconnect instead of tearing down and recreating the client on every disconnect. Private channels (`user.{id}`, `session.{id}`) stay subscribed across brief outages so `POST /api/broadcasting/auth` is not replayed on each reconnect attempt. In-flight auth for the same `socket_id` + channel is deduplicated in [`echo.ts`](resources/js/lib/echo.ts). HTTP polling still activates when the socket is not `connected`.

**Message action menu (long-press / reactions):** [`ChatMessageActionMenu`](../../resources/js/components/chat/ChatMessageActionMenu.tsx) portals to `document.body` (z-index above chat chrome). The scroll manager closes it only on **actual** list scroll (not on unrelated React re-renders). Long-press uses [`useMessageLongPress`](../../resources/js/hooks/useMessageLongPress.ts); context menu on messages is suppressed without blocking the custom menu handler.

### Docker / production

- Local Compose: `reverb` service on port **8080** (`make reverb-logs`).
- Production: dedicated subdomain (e.g. `wss://ws.{domain}`) with CDN/proxy WebSocket passthrough to Reverb `:8080`.
- Scale Reverb: `docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --scale reverb=4` with `REVERB_SCALING_ENABLED=true`.
- Redis: 4GB maxmemory in production compose override; queue container memory limit 6GB.

---

## 28. Capacity planning

### Production reference (current deploy)

Single VM running `docker-compose.yml` + `docker-compose.prod.yml` behind Arvan CDN.

| Resource | Value | Notes |
|----------|-------|-------|
| vCPU | **4** | One nginx worker per core (`worker_processes auto`) |
| RAM | **8 GB** | PHP-FPM, MariaDB (~1 GB buffer pool), Redis, Reverb, queue, observability |
| Disk | SSD | MariaDB + Prometheus retention; see disk hygiene below |
| nginx | `worker_connections 4096` | See [`docker/nginx/nginx.conf`](../../docker/nginx/nginx.conf) — up to ~16k concurrent connections (4 workers × 4096) |

#### Disk hygiene (contract 4.2.1+)

Core often shares the VM with the Telegram platform. Disk fill (`no space left on device`) typically comes from old `GIT_SHA` images and unbounded container logs — not from missing DB volumes (`db_data` is already a named volume).

| Control | Behavior |
|---------|----------|
| Container logs | Compose `json-file` rotation: `max-size=10m`, `max-file=3` on every service |
| After `prod-up-build` | `make prod-prune` keeps the newest **3** tags of `none-chat-core-php` / `none-chat-core-nginx`, prunes dangling images + build cache (`--keep-storage 2GB`) |
| Volumes | **Never** pruned by Makefile targets. Do not run `docker volume prune` or `compose down -v` |

Canonical production deploy:

```bash
cd /var/www/anon-chat-core && git pull && set -a && source .env && set +a \
  && make prod-up-build && make prod-setup
```

Use `make prod-setup` (not local `make setup`). See [MONITORING.md](MONITORING.md) for disk-full recovery and [releases/v4.2.1.md](../platform-integration/releases/v4.2.1.md).

**Realistic expectations on 4 vCPU / 8 GB:** moderate concurrent HTTP (tens of active users) with p95 latency above the contract SLO unless tuned. Stress test at 50 VUs (~34 req/s) showed stable error rate but p95 ~600ms — bottleneck is PHP-FPM / MariaDB, not nginx connection limits.

**Tuning for this tier:**

| Component | Setting | Rationale |
|-----------|---------|-----------|
| nginx | `worker_connections 4096` | Avoid connection ceiling under CDN keep-alive + WebSocket proxy |
| PHP-FPM | Lower `pm.max_children` if RAM is tight (e.g. 20–40 on 8 GB) | Default prod pool file targets larger VMs; 120 children × 512M exceeds 8 GB |
| MariaDB | `innodb_buffer_pool_size = 1G`, `max_connections = 100` | [`docker/mariadb/production.cnf`](../../docker/mariadb/production.cnf) |
| Redis | 256 MB in prod compose | LRU eviction; increase if cache hit drops |
| Queue / Reverb | Defaults in prod compose | Scale when `core_realtime_broadcast` depth &gt; 100 |

**Scale levers (same VM):** increase `NAHSENAS_QUEUE_WORKERS_REALTIME_BROADCAST`, `docker compose up --scale queue=2`, or add Reverb replicas. Scale **PHP** (`--scale php=2` + nginx upstream) before adding nginx replicas.

### Scale target (~50k concurrent WebSockets)

Target: ~50k simultaneous WebSocket connections on a **larger** single VM.

| Resource | Minimum | Notes |
|----------|---------|-------|
| RAM | 64 GB | ~60 queue workers + PHP-FPM + Reverb replicas + MariaDB buffer pool |
| vCPU | 24+ | PHP-FPM `pm.max_children=120`; 32 realtime queue workers |
| Disk | NVMe SSD | MariaDB + Prometheus retention |

**SLO (load-test before cutover):**

- `POST /api/chat/messages` p95 &lt; 100ms (server TTFB; single upsert inbox + Redis session/block cache, contract 2.12.0)
- Send → WS `.ChatMessageReceived` p95 &lt; 100ms (Web SPA + Mini App bridge token; hot job + immediate broadcast)
- `core_realtime_broadcast` depth sustained &lt; 200

If benchmarks fail at scale, migrate to multi-node (documented as future path).

---

## Related documents

| Document | Audience | Content |
|----------|----------|---------|
| [BUSINESS.md](../business/BUSINESS.md) | Product, clients, ops | Vision, rules, full API catalog, KPIs |
| [SYSTEM_DESIGN.md](SYSTEM_DESIGN.md) | Engineers | Integration architecture, trust model |
| [PLATFORM_INTEGRATION.md](../platform-integration/PLATFORM_INTEGRATION.md) | Integration teams | How to build messenger services |
| [MONITORING.md](MONITORING.md) | Engineers | Prometheus, Grafana, Loki, metrics catalog |
| [TESTING.md](TESTING.md) | Engineers | Test domains and coverage |
| [swagger.yaml](../openapi/swagger.yaml) | Integrators | OpenAPI request/response schemas |
| **TECHNICAL.md** (this file) | Engineers | Architecture, data model, implementation |

---

*Last updated for platform integration architecture and observability stack.*
