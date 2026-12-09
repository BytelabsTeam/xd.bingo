# Nahsenas Core — Testing Guide

| | |
|---|---|
| **Run** | `make test` (Docker) or `php artisan test` (host) |
| **Config** | `phpunit.xml` — SQLite `:memory:`, `QUEUE_CONNECTION=sync` (jobs run inline; action queue names are not exercised in CI) |

---

## 1. How tests run

`tests/TestCase.php` forces:

- SQLite in-memory database
- `cache` = `array`
- `nahsenas.read_model_store` = `array`
- `THROTTLE_API=false`
- `MONITORING_ENABLED=false` (no Prometheus registry or observability middleware)
- Integration secrets for Bale/Telegram (see below)

Migrations apply via `RefreshDatabase` on each test class (or `database/schema/sqlite-schema.sql` when regenerated with `make test-schema`).

### Why tests did not catch “table phone_verifications does not exist”

PHPUnit **never uses your dev MySQL** (or whatever `.env` points at when you hit the API manually). It always uses SQLite `:memory:` from `phpunit.xml`, and `RefreshDatabase` runs **all migration files** before each test class. So `PhoneAuthTest` exercises `POST /api/auth/phone/send-code` against a DB that always has `phone_verifications`.

That failure appears when the **runtime database** (Docker MySQL after `make setup` without migrate, host PHP with an old `.env`, or a DB that was created before migration `000050`) is behind the codebase.

| Check | Command |
|-------|---------|
| Apply migrations on the DB your app uses | `make migrate` or `make migrate-fresh` |
| First-time Docker setup | `make setup` (runs `migrate --force`) |
| Schema parity in CI/tests | `tests/Feature/Database/RequiredSchemaTest.php`, `PhoneOtpMigrationTest.php` |

`RequiredSchemaTest` uses `DatabaseMigrations` (full migrate chain, not only the sqlite dump). `PhoneOtpMigrationTest` repeats the OTP send path explicitly against that chain.

---

## 2. Authentication in tests

| Pattern | Used for |
|---------|----------|
| `Sanctum::actingAs($user)` | Most member and admin routes |
| `actingAsAdmin()` | Admin routes ([`AdminTestCase`](tests/Feature/Admin/AdminTestCase.php)) |
| `baleHeaders($externalUserId)` | Bale integration via [`IntegrationTestHelpers`](tests/Concerns/IntegrationTestHelpers.php) |
| `telegramHeaders($externalUserId)` | Telegram integration |
| `memberSyncBody([...])` | Optional `member_sync` JSON on register/sync |
| No auth | Public routes (locations, guest anonymous send, phone OTP send) |

Test integration secrets are set in [`tests/TestCase.php`](tests/TestCase.php):

- Bale: `test-bale-secret` → webhook `https://bale-integration.test/webhook`
- Telegram: `test-telegram-secret` → webhook `https://telegram-integration.test/webhook`

Helper constants: `IntegrationTestHelpers::BALE_SECRET`, `TELEGRAM_SECRET`, `BALE_WEBHOOK_URL`, `TELEGRAM_WEBHOOK_URL`.

---

## 3. Domain coverage matrix

| Domain | Test class | Scenarios |
|--------|------------|-----------|
| **Integration register** | `Integration/IntegrationRegisterTest` | Auto-register, nullable profile, snapshot merge, invalid secret |
| **Integration auth failures** | `Integration/IntegrationAuthFailureTest` | 401/403/422, missing acting user, suspended account, secret ≠ Sanctum, cross-platform external ids |
| **Integration member sync** | `Integration/IntegrationMemberSyncTest` | Full snapshot merge, metadata merge, active_platform, signup bonus, gender edge case, profile privacy |
| **Integration sync (canonical user)** | `Integration/IntegrationSyncTest` | Platform row update without overwriting `users.display_name` |
| **Integration sync API** | `Integration/IntegrationPlatformSyncTest` | `PUT /api/account/platform-sync`, `MemberResource` shape |
| **Integration product APIs** | `Integration/IntegrationProductApiTest` | `me`, chat send/list, random-match join + age filter 422, wallet balance, discovery page 2 free (no 402) |
| **Integration cross-platform chat** | `Integration/IntegrationCrossPlatformChatTest` | Chat webhook routing by `active_platform`, platform switch, `link-platform` |
| **Integration cross-platform media** | `Integration/IntegrationCrossPlatformMediaTest` | Media upload/send across platforms; caption in webhook payload |
| **Integration webhooks (routing)** | `Integration/IntegrationWebhookDeliveryTest` | Chat → active platform only; `MatchFound` fan-out; async job dispatch |
| **Integration webhook events** | `Integration/IntegrationWebhookEventsTest` | Payload contract, Web → in-app + Reverb only, anonymous inbox, fan-out count, system messages |
| **Integration webhook retry** | `Integration/IntegrationWebhookRetryTest` | Job retry logic; always-enqueued dispatch; missing `webhook_url` |
| **Realtime broadcasts** | `Realtime/*` | Channel auth, queued side-effects job, Reverb event dispatch, notification preferences, read/reaction broadcasts |
| **Account** | `AccountLoginTest`, `Account/MemberAccountDeletionTest` | Web login (local/testing), Bale login rejected, integration `me`; self-delete survey + soft-delete (contract 6.7.0) |
| **Admin account deletion** | `Admin/AdminAccountDeletionTest`, `Admin/AdminMemberDeletionTest`, `Unit/Services/Account/AccountDeletionSurveyServiceTest`, `Unit/Services/Admin/AdminAccountDeletionAnalyticsServiceTest` | Survey CRUD/analytics; admin delete; snapshot validation |
| **Phone auth** | `PhoneAuthTest`, `Database/PhoneOtpMigrationTest` | OTP send/verify/register; `display_name` min length 3 on register (contract 5.10.0); migration-chain OTP send |
| **DB schema** | `Database/RequiredSchemaTest`, `Database/UnifyTagsCatalogMigrationTest` | Required tables/columns after migrations; catalog unify promote/collision/remap |
| **Random match** | `RandomMatcherTest`, `RandomMatchFilterPricingTest` | Pairing engine, base join + filter billing (Sanctum) |
| **Plans / gate** | `Plan/PlanGateAndQuotaTest`, `Plan/PlanEntitlementMatrixTest`, `Plan/PlanDirectMessageAndUnlockPolicyTest`, `Unit/Plan/PlanPriceCalculatorTest` | Contract **9.0.0** matrix, free tier, DM/unlock policy, 403/429 quotas, boost Ultra-only, upgrade/downgrade |
| **Plan purchase** | `Payment/PaymentPurchaseTest`, `Payment/MockPaymentGatewayTest` | `POST /plans/purchase/initiate`, webhook activation, cancel, owner scope |
| **Admin plans** | `Admin/AdminPlanTest` | List/update, entitlements, grant/revoke |
| **Quiz Battle** | `Games/QuizBattle/*` | Gender queue match, Game chat lifecycle, answer/feedback redaction, Game→DirectChat convert (contract 5.12.0) |
| **Chat** | `ChatFlowTest` | Send/list messages (Sanctum) |
| **Chat media** | `Chat/ChatMediaTest`, `Chat/ChatMediaUrlsTest`, `Unit/Support/ImageCompressorTest` | Upload (50 MiB limits; image compression + thumbnails when GD available), signed URL, batch `POST /chat/media/urls`, webhook `media_url` |
| **Chat inbox** | `Chat/ChatInboxTest` | List sessions, sort, anonymous visibility, empty inbox |
| **Chat inbox** | `Chat/ChatPinTest` | Pin/unpin, sort order, missing row 422 |
| **Chat inbox** | `Chat/ChatMuteTest` | Mute/unmute, per-user mute, missing row 422, suppress ChatMessageReceived when muted |
| **Chat unmatch** | `Chat/UnmatchTest` | Unmatch Ends sessions, blocks partner, deletes actor inbox, `Unmatched` system message, no DirectChat reactivate (contract 5.11.0) |
| **Chat inbox** | `Chat/ChatReplyTest` | Reply success, wrong session, system parent |
| **Chat inbox** | `Chat/ChatSessionShowTest` | Get active/ended session, non-participant 422 |
| **Chat inbox** | `Chat/ChatInboxSyncTest` | Recent-session cache on send; reveal → inbox visibility |
| **Chat recent session** | `Chat/ChatRecentSessionTest` | `GET /chat/active` returns most recently messaged thread |
| **Chat read** | `Chat/ChatMessageReadTest` | Mark read, unread bump, partner read cursor, idempotent cursor, wrong session/future id, non-participant, ended session, message `is_read` / `read_state` |
| **Chat reactions** | `Chat/ChatMessageReactionTest` | PUT/DELETE reaction, emoji change, system/non-participant/invalid emoji failures, inbox summary on last message only, clear summary on new message |
| **Chat delete** | `Chat/ChatMessageDeleteTest`, `Realtime/ChatMessageDeleteWhisperTest` | Soft delete, sender-only, system reject, pre-persist tombstone / no resurrection, Redis fetch cursor, inbox rollback, reply_to null |
| **Chat inbox read/reaction** | `Chat/ChatInboxReadReactionTest` | Inbox API fields: `unread_count`, `last_message_is_mine`, `last_message_read_state`, `last_message_reactions_summary` |
| **Discovery** | `Discovery/DiscoveryListTest` | Free pagination (page 2 no 402), block filter on cached pages, newcomers above inbound, viewer never in list (incl. null gender), **`has_chat`**, **`chat_session_id`**, **`presence`**, **`liked`** refresh on cache hit |
| **Discovery** | `Discovery/DiscoveryFiltersAndExhaustedTest` | Age/province hard filters, photo require, persist + query override, exhausted empty gate + cooldown clear, filters locked during cooldown, PaidBoost filter match, validation 16–80 |
| **Discovery** | `Discovery/DiscoveryBreakAndBoostTest` | Live PaidBoost page-1 overlay, all eligible boosts ordered by `boost_expires_at`, seen does not block boost, break exclusion |
| **Discovery** | `Discovery/DiscoverySeenAndCooldownTest` | `POST /seen` impressions (not profile-views); frozen feed; per-user cooldown TTL; seen hard-exclude + underfill; filters locked |
| **Discovery** | `Discovery/DiscoveryFeedTest` | Frozen feed until exhausted, page-2 slice, max list cap, no wall-clock rebuild, recency without location bias, newcomer fairness, pending-DM exclude, next-page spend-quote 0 |
| **Discovery** | `Discovery/DiscoveryListCacheTest` | Feed cache isolation, stale period_id rebuild, free page 2 on frozen feed, block filter on HIT |
| **Discovery** | `Discovery/DiscoveryFairnessTest` (unit) | Zero received-request newcomers rank above pending/accepted inbound |
| **Discovery** | `Discovery/DiscoveryLocationRankingTest` (unit) | Location is not used in ordering |
| **Discovery** | `Discovery/DiscoveryPhotoRankingTest` (unit) | Members without primary+face excluded (incl. soft-deleted / no-face) |
| **Discovery** | `Discovery/DiscoverySeenRankingTest` (unit) | Viewer-seen hard-exclude; no underfill while unseen remain; least-recently-seen when pool empty; soft demote |
| **Discovery** | `Discovery/DiscoveryFiltersDataTest` (unit) | Filter fingerprint / empty / from preferences |
| **Discovery** | `Unit/Services/Discovery/DiscoveryPeriodTest` | Quota-period wall-clock key (not browse-feed lifecycle) |
| **Discovery** | `Discovery/DiscoveryBreakAndBoostTest` | Break hide; paid Boost prepend; Boost 402 |
| **AI Match** | `AiMatch/AiMatchListTest` | Async list (202 → job → 200), Redis cache, unlock cache invalidation, first-period rank-1 free photo, second-period all locked, **Discovery includes** AI Match candidates (incl. cached pages), period reset, viewer never in list, active DirectChat exclusion/backfill, chat-request/DM free-unlock, profile no longer blocked on Discovery endpoint |
| **Direct requests** | `ChatRequest/DirectRequestFlowTest` | Send/accept; `GET /pending`; max 3 outgoing; cancel frees slot; self-request → `chat_request.self` (incl. string ID coercion) |
| **Direct chat** | `DirectChat/DirectChatFlowTest`, `DirectChat/DirectChatGateTest` | Instant send; pair session reuse; block guard; inbox; acceptance gate (pending charge, accept/reject, composer block) |
| **Anonymous link** | `AnonymousLink/AnonymousLinkGuestAndMemberTest` | Guest send, inbox |
| **Referral** | `Referral/ReferralAchievementTest`, `Referral/ReferralMilestoneTest` | Apply code; milestones 5/10/20; jump; downgrade schedule; cutoff; webhooks |
| **Verification** | `Verification/VerificationFlowTest` | Submit flow; KYC coin reward |
| **Profile display name** | `Profile/ProfileDisplayNameValidationTest` | `PUT /profile` rejects trimmed `display_name` under 3 chars; accepts ≥ 3; omit field leaves legacy short name (contract 5.10.0) |
| **Profile completion** | `Profile/ProfileCompletionTest`, `Profile/ProfileCompletionBackfillCommandTest` | v2 enrichment badge (no reward); photo primary sync; invalidate/backfill |
| **Public profile** | `Profile/PublicProfileTest` | Collectable Self (incl. AI) on public card as slim `own_tags` with `source` + `tag_id === id` (contracts 6.0.0 / **6.5.0**); **`has_chat`** Redis never-chatted SET (missing key ⇒ true; rebuild ⇒ false; stale until rebuild); **`chat_session_id`** viewer DirectChat; **`presence`** Everybody/Nobody + cached refresh |
| **Desired tags edit** | `Profile/DesiredTagsProfileTest`, `Unit/Services/OwnTags/OwnTagAssignmentServiceTest` | Catalog `assignment=desired` relaxed Appearance; `GET/PUT /profile/desired-tags` UserOwn stamp + Self untouched; partner-gender beard/makeup; empty clear; tag restart clears Desired UserOwn |
| **Static tag catalog** | `Database/UnifyTagsCatalogMigrationTest`, `Unit/Services/Tags/TagResolutionServiceTest`, `Unit/Services/OwnTags/OwnTagAssignmentServiceTest`, `Admin/AdminTagsTest` | Unify promote/collision/Self+Desired copy/queue remap; AI select-only; Desired preserved on own-tag sync; admin merge on one table |
| **Admin locations catalog** | `Admin/AdminCitiesTest`, `Admin/AdminProvincesTest`, `Unit/Services/Admin/AdminCityCatalogServiceTest`, `Unit/Services/Admin/AdminProvinceCatalogServiceTest` | Cities/provinces CRUD, AI-created filter, delete nulls FKs / cascade, cache forget, duplicate-name codes |
| **Device geo (11.2.0)** | `Geo/UserGeoApiTest`, `Unit/Services/Geo/UserGeoServiceTest`, `Unit/Support/Geo/GeoHashTest`, `Admin/AdminMemberTest` (`test_member_overview_includes_device_geo_flag`) | Upsert fuzz + geohash, clear, status/stale, rate-limit soft-skip, RPC path invokable, admin `has_geo` without lat/lng |
| **Notifications** | `Notification/NotificationFeedTest` | List, mark read |
| **Admin** | `Admin/AdminDiscoveryRulesTest` | `/api/admin/discovery/rules*` → 404 |
| **Safety** | `Safety/BlockMemberTest` | Block/unblock |
| **Safety** | `Safety/BlockDiscoveryAndChatTest` | Block Ends shared sessions + `Blocked` system message; send rejected; persist skipped; Unmatch idempotent (contract 5.19.0). Inbox `status`/`ended_at` (contract 5.19.1) covered in `Chat/ChatInboxTest` |
| **Admin** | `Admin/*` | Auth, economy, settings, members, sessions, analytics |
| **Smoke** | `ExampleTest` | `GET /` |

### Integration scenario index

Reference: [PLATFORM_INTEGRATION.md](../platform-integration/PLATFORM_INTEGRATION.md). Run all integration tests:

```bash
php artisan test --filter=Integration
```

| ID | Area | Test class | Expected |
|----|------|------------|----------|
| A1 | Inbound auth | `IntegrationRegisterTest` | First `GET /api/account/me` → 200, creates `user_platforms` |
| A2 | Inbound auth | `IntegrationMemberSyncTest` | Second request → same `users.id` |
| F1 | Inbound auth | `IntegrationAuthFailureTest` | No `Authorization` → 401 |
| F3 | Inbound auth | `IntegrationAuthFailureTest` | Secret without acting header → 401 |
| F7 | Inbound auth | `IntegrationAuthFailureTest` | Suspended → 403 |
| C2 | Inbound auth | `IntegrationAuthFailureTest` | Same `external_user_id` on Bale vs Telegram → different users |
| R3 | Sync data | `IntegrationSyncTest` | Platform display name updates; canonical name preserved |
| R6 | Sync data | `IntegrationMemberSyncTest` | `InitWalletBalanceCoins` → `SignupBonus` |
| P2 | Product API | `IntegrationProductApiTest` | `POST /api/chat/messages` via integration → 201 |
| P4 | Product API | `IntegrationProductApiTest` | Age filter without `birth_date` → 422 |
| P6 | Product API | `IntegrationProductApiTest` | Discovery page 2, no coins → 200 |
| E1 | Cross-platform | `IntegrationCrossPlatformChatTest` | Chat webhook → recipient `active_platform` only |
| E2 | Cross-platform | `IntegrationCrossPlatformChatTest` | After Bale `me`, webhook → Bale URL |
| W1 | Outbound webhook | `IntegrationWebhookDeliveryTest` | `ChatMessageReceived` → one queued job, active platform |
| W2 | Outbound webhook | `IntegrationWebhookDeliveryTest` | `MatchFound` → fan-out per messenger link |
| W4 | Outbound webhook | `IntegrationWebhookEventsTest` | `active_platform=Web` → `member_notifications`, no HTTP webhook |
| W5 | Outbound webhook | `IntegrationWebhookRetryTest` | Job HTTP 500 → retries with same `event_id` |
| W7 | Outbound webhook | `IntegrationWebhookRetryTest` | Empty `webhook_url` → no HTTP, no job |
| RT1 | Realtime | `Realtime/ChannelAuthTest` | `/realtime/config`, channel authorization (Sanctum, integration, bridge token) |
| RT1b | Realtime | `Realtime/RealtimeBridgeTokenTest` | Bridge token mint, scope enforcement, rotation, TTL |
| RT2 | Realtime | `Realtime/MemberNotificationBroadcastTest` | `MemberNotificationReceived` dispatch |
| RT3 | Realtime | `Realtime/ChatMessageBroadcastTest` | `ChatMessageReceived` dispatch |
| RT3b | Realtime | `Realtime/ChatMessageSentBroadcastTest` | Send enqueues `PersistChatMessageJob` (not cold side effects until persist) |
| RT3e | Realtime | `Realtime/ChatSessionActionDeferTest` | Read whisper hot path queues `PersistChatReadJob` |
| RT3f | Chat | `Chat/ChatWsFirstAcceptTest` | REST 202 accept, `.ChatMessagePersisted`, idempotency |
| RT3h | Chat | `Chat/ChatWsInlinePersistTest` | WS whisper persists inline (no queue); REST still queues `PersistChatMessageJob` |
| RT3g | Chat | `Chat/ChatReplyClientMessageIdTest` | `reply_to_client_message_id` resolves after parent persist |
| RT3c | Realtime | `Realtime/PublishChatMessageRealtimeJobTest` | Hot job + WS payload v2 |
| RT3d | Realtime | `Realtime/ProcessChatMessageColdSideEffectsJobTest` | Cold job (inbox, notification) |
| RT3e | Integration | `Integration/IntegrationContractTest` | `GET /integration/contract` |
| RT4 | Realtime | `Realtime/ChatReadReactionBroadcastTest` | Read receipt + reaction broadcasts (incl. `actor_user_id` / `action` / `emoji`) + inbox fan-out |
| RT5 | Realtime | `Realtime/NotificationPreferencesTest` | Push preference gating |
| CM4 | Chat media | `Chat/ChatTimedMediaTest` | Timed/view-once media states and expiry |
| CM5 | Chat media | `Chat/ChatVoiceWebmTest` | Browser voice upload MIME |

### Gaps (no dedicated Feature test yet)

Member settings HTTP, admin reports/broadcasts, most anonymous-link member routes, random-match HTTP join/leave via integration (join is covered), `chat/end` HTTP, `GET /chat/sessions` via integration, notification preferences, discovery report, platform unlink, `ChatRequest*` / `ProfileRevealed` / `ReferralQualified` / `ReferralMilestoneReached` via full HTTP (dispatcher-level tests exist for several events). `WalletBalanceChanged` is only asserted via direct dispatcher smoke, not wallet HTTP spend.

---

## 4. Running subsets

```bash
php artisan test --filter=Integration
php artisan test tests/Feature/Integration/IntegrationProductApiTest.php
php artisan test tests/Feature/AccountLoginTest.php
php artisan test tests/Feature/Admin
php artisan test tests/Feature/Admin/AdminMemberAnalyticsTest.php
php artisan test tests/Unit/Services/Admin/AdminMemberAnalyticsServiceTest.php
php artisan test tests/Feature/Admin/AdminMemberUserAnalyticsTest.php
php artisan test tests/Feature/Admin/AdminMemberLeaderboardTest.php
php artisan test tests/Feature/Admin/AdminFaceDetectionTest.php
php artisan test tests/Feature/Admin/AdminTagsTest.php
php artisan test tests/Unit/Services/Admin/AdminTagCatalogServiceTest.php
php artisan test tests/Feature/Admin/AdminCitiesTest.php
php artisan test tests/Feature/Admin/AdminProvincesTest.php
php artisan test tests/Unit/Services/Admin/AdminCityCatalogServiceTest.php
php artisan test tests/Unit/Services/Admin/AdminProvinceCatalogServiceTest.php
php artisan test tests/Unit/Services/Tags/TagResolutionServiceTest.php
php artisan test tests/Feature/Database/UnifyTagsCatalogMigrationTest.php
php artisan test tests/Feature/AiOnboardingTagRestartTest.php
php artisan test tests/Feature/Admin/AdminOnboardingTagRestartTest.php
```

Frontend (Vitest):

```bash
pnpm exec vitest run resources/js/components/admin/member-analytics/member-analytics.test.tsx
```

**Admin member analytics** (`AdminMemberAnalyticsTest`, contract **6.8.0** / **5.3.0** KPI surface): requires admin auth; asserts JSON shape including `hourly_activity`, `social_funnel`, `time_to_value`, `market_health`, `engagement_tiers`, and extended `retention` (classic D1/D3/D7 + reactivation/churn) alongside `social_interactions` (no micro-funnel / matching_social); demographics cohort (name + age + city), age buckets `under-16` / `16-18`, five-step onboarding funnel with `percent_of_total`, social chat-request/DM metrics, active-only scope vs trust section, cache TTL / refresh bust (`admin:member_analytics:v4`), empty DB edge cases, match rate, payer conversion, cohort matrix. Unit helpers cover `percentSafe`, `genderBalanceScore`, `ageBucketFromBirthDate` (incl. under-16 / 16–18 boundaries), `profileCompletenessScore`, `medianNumber`.

**Customer 360 Analytics tab** (`AdminMemberUserAnalyticsTest`, contract **5.24.0**): requires admin auth; `GET /admin/members/{user}/analytics?range=` validates `7d|30d|90d|all` (422 on invalid); asserts payload shape (`persona`, `health`, `features`, `activity`, `social_funnel`, `time_to_value`, `chat_behavior`, `economy_behavior`, `trust`, `chat_requests`, `engagement_tier`); feature matrix includes paid-only flags (e.g. discovery) and counts inferred from likes / chats / coin spend for the viewed member only.

**Engagement leaderboard** (`AdminMemberLeaderboardTest`, contract **5.25.0**): requires admin auth; `GET /admin/analytics/members/leaderboard?range=today|last_7d|last_30d|all` returns weights + top 50 entries with score breakdown; message-first ranking; excludes admins / suspended / deleted; excludes System + Support messages; Tehran midnight for `today`; cache TTL 300s + refresh bust; `admin:warm-member-leaderboard` warms all ranges.

**Admin face detection** (`AdminFaceDetectionTest`, contracts **5.30.0** / **5.30.1**): lists only members with gallery photos; gallery scan returns invalid no-face photos while excluding detector soft-errors; orphan `avatar_path` scan promotes faces into the gallery and lists no-face avatars for purge; purge hard-deletes gallery files / clears orphan avatars and syncs `avatar_path` / `has_face_in_profile`; concurrent scan lock → `409`.

---

## 5. Coverage

Last recorded run (`make test` in Docker): **137 passed** (445 assertions, ~9.3s). Integration-only: **53 tests** via `php artisan test --filter=Integration` (~1.3s).

Chat inbox tests:

```bash
php artisan test tests/Feature/Chat
```

### Chat read receipts and emoji reactions

| Scenario | Expected |
|----------|----------|
| Partner sends message | Recipient `unread_count` increments; sender stays `0` |
| `POST /chat/sessions/{id}/read` | Viewer `unread_count=0`, `last_read_message_id` advanced; partner `partner_last_read_message_id` updated |
| Re-read with lower message id | Cursor does not move backward |
| Message id from other session / future id | `422` |
| `PUT /chat/messages/{id}/reactions` | One row per `(message_id, user_id)`; inbox summary when message is `last_message_id` |
| `DELETE .../reactions` | Removes own reaction; summary cleared when last |
| System message reaction | `422` |
| List messages / sessions | Includes `reactions`, `read_state` / `is_read`, inbox denormalized fields |
| WS `ChatReactionUpdated` | Payload includes `actor_user_id`, `action`, `emoji` (set), and count summary |

To generate locally (requires PCOV or Xdebug):

```bash
php artisan test --coverage-text
# or
php artisan test --coverage-html storage/coverage/html
```

Re-run after significant changes and update this section with line/method percentages.

### Queued chat persist (contract 2.13.0)

Member chat send accepts on the hot path. **REST** enqueues [`PersistChatMessageJob`](../../app/Jobs/PersistChatMessageJob.php) on `core_chat_cold_side_effects`. **WS whisper** runs [`ChatOutboundPipeline::finalizeWsAcceptance`](../../app/Services/Chat/ChatOutboundPipeline.php) inline (see `ChatWsInlinePersistTest`). Feature tests assert **202 Accepted** (not 201) and job dispatch for REST; with `queue.default=sync` in PHPUnit, REST persist runs inline unless `Queue::fake()`:

```php
use App\Jobs\PersistChatMessageJob;

Queue::fake();
// POST /api/chat/messages ...
Queue::assertPushed(PersistChatMessageJob::class);
```

Vitest: [`resources/js/lib/chat-outbound-message.test.ts`](../../resources/js/lib/chat-outbound-message.test.ts) covers sent-on-accept, `.ChatMessagePersisted` id binding, and delivery failure paths.

**Integrator local cache:** [PLATFORM_INTEGRATION.md §13.2](../../docs/platform-integration/PLATFORM_INTEGRATION.md#132-ws-first-mini-app-integration-contract-2130) — merge `GET /chat/messages` into local store; show ephemeral inbound before persist; rebind on `.ChatMessagePersisted`.

### Queued realtime broadcasts

Chat send and most Reverb events use `ShouldBroadcast` on `core_realtime_broadcast` (not `ShouldBroadcastNow`). Feature tests assert **job dispatch**, not synchronous HTTP to Reverb:

```php
use Illuminate\Support\Facades\Queue;
use App\Jobs\PersistChatMessageJob;
use App\Jobs\ProcessChatMessageColdSideEffectsJob;

Queue::fake();

// ... POST /api/chat/messages ...

Queue::assertPushed(PersistChatMessageJob::class);
Queue::assertNotPushed(ProcessChatMessageColdSideEffectsJob::class);
```

To exercise broadcast payload logic, call the job handler directly or inspect `ChatMessageBroadcast::broadcastWith()` in `PublishChatMessageRealtimeJobTest`. PHPUnit sets `BROADCAST_CONNECTION=null`, so queued `BroadcastEvent` jobs are no-ops unless explicitly faked or run.

### Frontend (Vitest)

```bash
npm run test:run
```

| File | Covers |
|------|--------|
| `resources/js/lib/chat-message-reply.test.ts` | `mergeMessagesById`, optimistic dedup |
| `resources/js/lib/chat-outbound-message.test.ts` | Pending build, deliver ack/fail |
| `resources/js/lib/chat-bubble-mapper.test.ts` | Bubble view-model mapping |

### Chat list performance (PHPUnit)

`tests/Feature/Chat/ChatListMessagesPerformanceTest.php` — bounded query count for lean list + batched reactions; session channel auth cache regression.

---

## 6. Related docs

- [SYSTEM_DESIGN.md](SYSTEM_DESIGN.md) — architecture under test
- [PLATFORM_INTEGRATION.md](../platform-integration/PLATFORM_INTEGRATION.md) — contract tested by `tests/Feature/Integration/*`
- [MONITORING.md](MONITORING.md) — observability (disabled in PHPUnit)
- [README.md](README.md) — quick test commands
