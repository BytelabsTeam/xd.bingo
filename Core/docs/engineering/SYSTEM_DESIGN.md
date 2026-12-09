# Nahsenas Core — System Design

| | |
|---|---|
| **Audience** | Core engineers |
| **Companion** | [PLATFORM_INTEGRATION.md](../platform-integration/PLATFORM_INTEGRATION.md) (integrator guide), [TECHNICAL.md](TECHNICAL.md), [swagger.yaml](../openapi/swagger.yaml) |

---

## 1. Purpose and boundaries

**Nahsenas Core** is the single source of truth for product rules: accounts, **subscription plans**, matching, chat, discovery, referrals, and admin operations.

| In core | Outside core |
|---------|----------------|
| HTTP API + business services | Messenger webhooks (Telegram/Bale/…) |
| Member identity (`users`, `user_platforms`) | Bot commands, keyboards, media upload to messengers |
| Outbound **contract** webhooks to integration services | Parsing platform-specific payloads |
| Web auth (phone OTP + Sanctum) | Integration service auth of end users in messenger |

Core does **not** implement per-platform controllers. All platforms share the same routes and services; authentication differs (Sanctum vs integration secret).

---

## 2. Actors

```mermaid
flowchart LR
  WebSPA[Web SPA]
  IntSvc[Platform integration services]
  Core[Nahsenas Core]
  Admin[Admin Web]

  WebSPA -->|Sanctum| Core
  IntSvc -->|Platform secret + acting user| Core
  Admin -->|Sanctum admin| Core
  Core -->|Outbound webhook async| IntSvc
  Core -->|WebSocket Reverb| WebSPA
```

| Actor | Auth | Identity |
|-------|------|----------|
| Web member | Phone OTP → Sanctum bearer | Token → `users.id` |
| Integration service | `Authorization: Bearer {platform_secret}` + `X-Acting-External-User-Id` | Secret proves caller; header names acting member |
| Mini App (direct REST + WS) | Full **member token** minted by integration backend + `X-Platform` on allowlisted HTTP + `platform` on `client-member-rpc` (contract **5.0.1**). Member product stays on WS; contract **5.16.0** allowlists `POST /chat/messages` for bots only — Mini Apps must whisper `client-send-message` | Same Sanctum PAT as Web (`api`); middleware sets `active_platform` from header / RPC field |
| Mini App (realtime only) | Short-lived **bridge token** minted by integration backend | Scoped Sanctum PAT (`realtime:connect`); no REST member APIs |
| Administrator | Email/password → Sanctum + `admin` middleware | `is_admin` user |

Integration backends mint **member tokens** for direct Mini App REST via `POST /api/account/member-token` (contract 2.14.0) or **realtime bridge tokens** for WS-only flows via `POST /api/realtime/token`. First integration request **registers** the member; later requests **sync** platform data and refresh `active_platform`.

---

## 3. Data model

### 3.1 `users` (canonical, sparse)

Profile fields are **nullable** because messengers do not provide full data at signup (e.g. Telegram phone until the user grants it).

- Wallet is replaced by `member_subscriptions` + plan entitlements/quotas.
- Lifecycle rewards grant plan-days via `SubscriptionRewardService`.
- Referral milestones (5/10/20) grant Pro/Plus/Ultra for one month via `ReferralMilestoneService` + `applyPaidPlan` (`source=referral`).
- Gated social actions (likes, like unlock, profile-view unlock, first DirectChat, Discovery Boost, discovery volume) consume plan quotas. Out-of-matrix features (AI Match, Random Match, Reveal, Chat Request, Anonymous Link, …) are FeatureGate-only and **free**.
- Feature gates (e.g. age filter requires `birth_date`) return **422** at the application layer, not DB `NOT NULL`.

### 3.2 `user_platforms` (per-platform)

One row per `(platform, external_user_id)` linked to a `users.id`.

| Column | Purpose |
|--------|---------|
| `external_user_id` | Stable id in that messenger |
| `platform_display_name` | Name as known on that platform |
| `platform_avatar_ref` | Avatar URL/ref from platform |
| `profile_snapshot` | JSON — contract fields that mirror `users` columns |
| `platform_metadata` | JSON — **any field not in DB schema** (e.g. `telegram_username`) |

### 3.3 Merge rules

| Event | `user_platforms` | `users` |
|-------|------------------|---------|
| **Register** (new link) | Insert full snapshot/metadata | Create minimal user; copy snapshot fields only where `users.*` is still **null** |
| **Sync** (existing link) | Update snapshot/metadata + `last_seen_at` | **Do not overwrite** fields already set (Web, `Profile.Update`, another platform) |
| Any integration touch | Set caller platform as `users.active_platform` | Update `active_platform_at`, `last_active_at` |

Implementation: [`IntegrationMemberSyncService`](app/Services/Account/IntegrationMemberSyncService.php).

### 3.5 Tags, profile photos, AI onboarding

After account creation (Web OTP or platform sync), members complete **AI onboarding** via [`AiOnboardingService`](app/Services/Ai/AiOnboardingService.php):

**Web registration chat flow:** OTP → display name → birth date (`YYYY-MM-DD`) → gender → register → AI conversation on the same `/login` page (no navigation). Photo upload is shown only when `photo_step_active` is true / `conversation_phase` is `photo` (not merely because the photo step exists in the snapshot). Photo step is **not skippable** (contract **7.3.0**). When the photo step is admin-disabled, new sessions omit it from `steps_snapshot` and match preview runs immediately after the last Desired tag block. When the face gate is on (default), onboarding soft-detects faces and auto-primaries the first face photo; photos without faces are still stored as secondaries. When `ai_onboarding_photo_analysis_enabled` is off, photos are stored without a face gate (ops kill-switch). Appearance Self tags are never taken from photos.

**AI phases:** (1) Global city/province/country via text — LLM **extract-only** (`resolveLocation` → structured place fields); backend shows yes/no confirmation with static copy — [`CityResolutionService`](app/Services/Location/CityResolutionService.php) fuzzy-matches catalog `city_id`/`province_id` or auto-creates `countries` → `provinces` → `cities` (`sort_order=999`); ops clean invalid rows via Admin SPA `/admin/locations` (contract **11.1.0**); (2) **Self Appearance** via built-in `own_tag_appearance` (`self_appearance`) — deterministic own-tag group chips submitted as `own_tag_ids`, synced via `syncAppearanceForUser` (Appearance Self + `UserOwn` only; Soft AI Self preserved); (3) **Self** tags via one static `tag_collection` question (`self_tags_life_values`); (4) **Desired** via two static questions (`desired_tags_appearance`, `desired_tags_preferences`); (5) **photo** (optional) — primary profile photo when `photo_step_active`; sync MediaPipe face detection runs when `ai_onboarding_photo_analysis_enabled` is on (default); otherwise the photo is stored without a face gate; Appearance Self is never taken from photos; (6) **match_preview** — editable random nearby-match estimate (100–2000), then diversified random eligible completed-member samples (default 3) via [`OnboardingMatchPreviewCandidateSelector`](app/Services/Ai/Onboarding/OnboardingMatchPreviewCandidateSelector.php) (opposite gender, Active non-admin, primary face, age 16–80, one same-city slot when possible, 7-day impression demotion; **no** `match_score`); members rate every shown profile via `POST /ai-onboarding/match-feedback` (like/dislike, optional reason) — feedback is stored only (`ai_onboarding_sessions.match_feedback`), no immediate Desired mutation; (7) **behavior_synthesis** — queue three catalog-select extract calls (Desired Appearance + Desired soft both receive rich match-preview evidence) then complete immediately (profile-text after `extracted_at`; no HTTP wait on LLM); (8) **confirm** / complete. Collectable extract is **select-only** from the active catalog; unknown ids are dropped. Completion requires all gates via [`AiOnboardingRequirementsService`](app/Services/Ai/AiOnboardingRequirementsService.php) (answered tag-collection steps skip tag-count tokens so extract cannot block complete); `PUT /profile` cannot set `onboarding_completed`. Locale via `Accept-Language` header (`fa` default). Status exposes `conversation_phase`, `pending_location`, `quick_replies`, and `match_preview` (estimate, candidates, feedback progress).

| Table | Purpose |
|-------|---------|
| `countries` | Country vocabulary (Iran seeded; others auto-created at onboarding) |
| `tags` | Static catalog (`name_normalized` + `TagType`); canonical `name` in Persian; `is_active` / `group_id` / `sort_order`; optional `translations` JSON (`{ "en": "…" }`) filled async by `TranslateTagJob`. Canonical ids are former `own_tags.id` (contract **6.0.0**). |
| `tag_user` | Self vs Desired assignments per member (`TagAssignmentType`, optional `TagSource` including `AiOnboardingCrossTopic` and `UserOwn`). Member `own_tags` surfaces expose collectable Self of any source with `source` (contract **6.5.0+**). Desired chips for the dedicated edit page use `GET/PUT /profile/desired-tags` (contract **6.6.0+**); `GET /own-tags?assignment=desired` returns relaxed Appearance group rules + `partner_gender`. |
| `user_profile_photos` | Gallery rows; only **primary** must pass MediaPipe face detection when the face gate is on (secondaries free). `users.has_face_in_profile` tracks whether primary has a face (contract **7.3.0**). Legacy galleries: Admin SPA `/admin/face-detection` (contracts **5.30.0** / **5.30.1**). CLI `profile:backfill-face-detection` re-detects and repairs primary policy; `profile:repair-primary-face-policy` repairs primary without re-detect. |
| `own_tag_groups` | Appearance facets (`slug`, selection_mode, min/max, `visible_to_gender`); `tags.group_id` links options. Admin SPA `/admin/tags` (contract **6.0.0**) lists the full catalog (All, including inactive) and curated Own CRUD. |
| `ai_onboarding_sessions` | JSON transcript + `missing_requirements` cache + `nearby_match_estimate` + `match_feedback` (candidate pool, feedback entries, `completed` flag) + `collectable_tag_extraction` / `profile_text_synthesis` + `steps_snapshot` (config frozen at session start) + `hardcoded_progress` |
| `onboarding_match_preview_impressions` | Global match-preview show log (`candidate_user_id`, `viewer_user_id`, `created_at`) for 7-day inverse-frequency demotion |
| `ai_onboarding_steps` | Admin-editable onboarding step overlays: `title` (fa/en), copy `prompts` (fa/en), enabled flag, sort order, hardcoded message sequence, tag-extraction config (`candidate_count` on match_preview). Structure/order/`single_question_only` live in code defaults. |

`users.avatar_path` stays denormalized from the primary photo for backward compatibility. OpenAI-compatible credentials resolve via [`OpenAiCompatibleCredentials`](app/Services/Ai/OpenAiCompatibleCredentials.php) from admin product settings (`openai_base_url`, `openai_api_token`) with provider presets (`openai` / `iranrouter` / `deepseek`) and env bootstrap fallback; provider binding in [`AppServiceProvider`](app/Providers/AppServiceProvider.php) (`openai` \| `iranrouter` \| `deepseek` \| `log`).

Random match **TagPreference** filter stores seeker `desired_tag_ids` on `random_match_queue_entries`; [`TagMatchService`](app/Services/Matching/TagMatchService.php) delegates overlap math to [`MatchScoreService`](app/Services/Matching/MatchScoreService.php) and compares against partner **Self** tags using `random_match_tag_overlap_percent` (default 80%).

**AI Match daily list** (`ai_match_list_entries`): per-viewer rows keyed by `period_date` (Asia/Tehran calendar day), `candidate_id`, `rank`, cached `match_score`, `photo_visible` (true only for rank 1 on the viewer's first-ever list; otherwise false until unlock), optional `unlocked_at` + `unlock_transaction_id`. `GET /ai-match/list` returns **202** + dispatches [`GenerateAiMatchListJob`](app/Jobs/GenerateAiMatchListJob.php) when no rows exist for the period; clients poll until **200**. Successful list JSON is cached in Redis ([`AiMatchListCache`](app/Services/AiMatch/AiMatchListCache.php)) until midnight Tehran; DB remains source of truth. Generation uses [`AiMatchService::ensureTodayList`](app/Services/AiMatch/AiMatchService.php) + [`MatchScoreService::topCandidatesForAiMatch`](app/Services/Matching/MatchScoreService.php) (bulk `tag_user` load; **hard location buckets** city → province → remote; excludes candidates the viewer unlocked within `ai_match_cooldown_days`). Unlock clears the Redis list cache. Reminders still call `ensureTodayList` synchronously before [`AiMatchDailyReady`](app/Enums/MemberEventType.php) via [`AiMatchReminderService`](app/Services/AiMatch/AiMatchReminderService.php), throttled by `ai_match_reminder_interval_days` (default 3 Tehran days). Locked candidates are excluded from Discovery and blocked on `GET /profile/{user}`; list UI uses `GET /ai-match/profile/{user}`.

### 3.6 Chat inbox (`member_chat_inbox`)

Denormalized read model for `Chat.ListSessions` — one row per `(user_id, session_id)`.

```mermaid
flowchart LR
  send[ChatService.sendMessage]
  anon[AnonymousLinkService.send/reply]
  match[RandomMatcher.createMatch]
  direct[DirectRequestService.accept]
  directChat[DirectChatService.sendMessage]
  inbox[ChatInboxService.upsertForSession]
  table[(member_chat_inbox)]

  send --> inbox
  anon --> inbox
  match --> inbox
  direct --> inbox
  directChat --> inbox
  inbox --> table
```

Writes go only through [`ChatInboxService`](app/Services/Chat/ChatInboxService.php). Partner labels use [`ChatPartnerVisibilityResolver`](app/Services/Chat/ChatPartnerVisibilityResolver.php) (anonymous-link alias vs recipient name). Soft-delete chat (contract **5.1.0**) sets inbox `deleted_at` + `history_cleared_before_message_id` via [`ChatSessionDeleteService`](app/Services/Chat/ChatSessionDeleteService.php); message upserts restore `deleted_at` but keep the cutoff.

Media messages store `media_ref` + `media_kind`; optional caption is sent as `body` on `POST /api/chat/messages` (web clients show a compose sheet before send). Image/video may use `media_view_mode` (`Normal`, `TimedCountdown`, `ViewOnce`) with viewer-specific `media_state` and short-lived signed URLs when opened. **Trust model:** timed/view-once modes deter casual saving but cannot prevent screenshots or screen recording in a browser; treat as UX policy, not DRM.

Direct requests: [`DirectRequestService`](app/Services/DirectRequest/DirectRequestService.php) exposes `GET /api/chat-requests/pending` for active pending lists and enforces a max outgoing `Pending`/`Waiting` count on send (default 3).

**Read receipts & reactions** (same inbox table):

```mermaid
flowchart LR
  read[ChatMessageReadService.markRead]
  react[ChatMessageReactionService]
  inbox[ChatInboxService]
  table[(member_chat_inbox)]
  reactTable[(chat_message_reactions)]

  read --> inbox
  react --> reactTable
  react --> inbox
  inbox --> table
```

- Send path bumps `unread_count` on non-sender rows; new last message clears `last_message_reactions_summary`.
- Mark-read clears viewer unread and advances `partner_last_read_message_id` on the partner’s row.
- Reactions are one emoji per user per message; summary JSON on inbox when the reacted message is still `last_message_id`.
- **Reverb:** `ChatReadReceiptUpdated` carries reader + both read cursors; `ChatReactionUpdated` carries `actor_user_id`, `action`, optional `emoji`, and emoji counts so Web clients can highlight the actor’s pill without a per-viewer server render.

---

## 4. Inbound authentication

Middleware: [`AuthenticateMember`](app/Http/Middleware/AuthenticateMember.php) (`auth.member`).

1. Try Sanctum personal access token.
2. Else validate integration secret via [`IntegrationConfig`](app/Services/Integration/IntegrationConfig.php).
3. Resolve acting user with `X-Acting-External-User-Id` or `X-Acting-User-Id`.
4. Optional JSON body `member_sync` → register/sync.

Explicit sync endpoint: `PUT /api/account/platform-sync` (integration auth only).

**Removed for production:** `POST /api/account/login` for Bale/Telegram. Web dev seed login remains in `local` / `testing` only.

Config: [`config/nahsenas.php`](config/nahsenas.php) → `integrations.{bale,telegram}.secret`.

---

## 5. Outbound delivery

[`IntegrationEventDispatcher`](../../app/Services/Integration/IntegrationEventDispatcher.php) persists member notifications, then **queues** WebSocket publishes and messenger webhooks. Member HTTP chat send returns **202 Accepted** after hot-path accept (contract **2.13.0**).

| Event category | Realtime (Web + Mini App bridge) | Messenger webhook |
|----------------|----------------------------------|-------------------|
| **All `MemberEventType` events** | `private-user.{id}` when push preference enabled (queued) | **Fan-out** to every linked messenger platform (except `Web`) |
| **Chat** (`ChatMessageReceived`, `.ChatMessagePersisted`, system lines) | `private-session.{id}` — **hot path** ephemeral broadcast + persist event | Recipient’s **`active_platform`** only — **cold path** (after persist) |

**Chat hot path (2.13.0):** WS `client-send-message` → ephemeral `.ChatMessageReceived` / `.ChatMessageSent` (`id` may be `null`) → [`ChatOutboundPipeline::finalizeWsAcceptance`](../../app/Services/Chat/ChatOutboundPipeline.php) inline (persist + `.ChatMessagePersisted` + post-persist side effects). REST **202** → ephemeral broadcast → [`PersistChatMessageJob`](../../app/Jobs/PersistChatMessageJob.php) on `core_chat_cold_side_effects`.

**Chat post-persist (2.13.0):** after `.ChatMessagePersisted`, [`ChatMessagePostPersistSideEffects`](../../app/Services/Chat/ChatMessagePostPersistSideEffects.php) runs in the same process — inbox DB sync, inbox WS broadcast, webhook job enqueue.

**Integration contract:** `2.14.0` — see [docs/platform-integration/CONTRACT.md](../platform-integration/CONTRACT.md).

**Async delivery flow:** accept → ephemeral WS → persist job → **ChatMessagePersisted** → cold side effects. Webhook retries: max **3** attempts, backoff `[10, 60, 300]` seconds on the same `event_id`.

### 5.1 Real-time (Web SPA + Mini App)

Laravel **Reverb** + **Echo** deliver private channel events:

| Channel | Purpose |
|---------|---------|
| `private-user.{userId}` | Notifications, inbox rows, random-match status, `.ChatMessageSent` |
| `private-session.{sessionId}` | `.ChatMessageReceived`, read receipts, reactions |

- **Auth:** `POST /api/broadcasting/auth` (full Sanctum **or** realtime bridge token).
- **Bridge token mint:** `POST /api/realtime/token` (integration secret only).
- **Contract metadata:** `GET /api/integration/contract`; `contract_version` in realtime config.
- **WS payload v2:** lean realtime resource; `reactions: []` on WS — full payload on HTTP/webhook.

Mini Apps should use **WS-first** for open chat sessions; webhooks remain for background delivery.

---

## 6. Cross-platform example

Member A (active: Bale) sends a chat message to member B (active: Telegram).

1. `POST /api/chat/messages` via Bale integration (secret + A’s `external_user_id`).
2. Core stores message; dispatches delivery for B.
3. Webhook POST only to **Telegram** integration URL with B’s `external_user_id`.
4. Bale integration for B does **not** receive this chat event until B uses Bale again (becomes active).

---

## 6.1 Plan purchase (payment gateway)

Members buy a **plan price**, not a wallet top-up. Purchase is gateway-agnostic (`PaymentGatewayInterface` + `PaymentGatewayManager`; first driver **BluePay**). **Inbound** to the gateway and **inbound** from the gateway both terminate in **core** — platforms never hold payment logic or receive the gateway webhook.

```mermaid
sequenceDiagram
  participant Client as Platform / Web
  participant Core
  participant GW as BluePay
  Client->>Core: GET /plans
  Client->>Core: POST /plans/purchase/initiate {plan_price_id, return_url?}
  Core->>GW: create invoice (X-API-Key)
  GW-->>Core: invoice_id + payment_link
  Core-->>Client: {payment_id, redirect_url, status:Pending}
  Client->>GW: user pays at payment_link
  GW->>Core: POST /payments/webhook/blupay/{token} (server-to-server)
  Core->>GW: GET invoice (verify) before activating
  Core->>Core: tx: mark Paid + activate subscription [idempotent]
  Client->>Core: GET /plans/purchase/{payment_id} (poll → Paid)
```

Key properties: webhook `{token}` is a core secret (`hash_equals`); the invoice is **re-verified** with the gateway before any activation; activation is wrapped in a locked DB transaction and is **exactly-once**; amount validation compares gateway `amount` to snapshotted `amount_irr`, or `final_amount` to the create-time meta snapshot when the base field is absent; crediting is **fail-closed** when neither amount field is returned on a PAID invoice. Because BluePay has no documented browser callback, the client returns via **polling** the owner-scoped status endpoint. Adding a gateway = new driver implementing the contract + one registry entry (no controller/route changes).

**Cancelling an abandoned purchase (`POST /plans/purchase/{id}/cancel`):** BluePay pushes no webhook when the buyer abandons the invoice, so a payment would otherwise poll `Pending` forever. `PaymentService::cancel()` reuses the same verify-then-settle guard as the webhook path — it calls `confirmFromGateway()` first, so a lagging **paid** invoice is **activated** (not cancelled) and any status the gateway already reports as terminal is reflected; only a still-**pending** invoice is moved to `Canceled`. It is **idempotent and terminal-safe** (an already-terminal payment short-circuits without re-verifying) and changes the **local** status only — the remote invoice is untouched, so a later PAID webhook still activates. Ownership is enforced (`404` otherwise) and the route shares `throttle:payment-initiate`.

---

## 7. Configuration

| Env | Purpose |
|-----|---------|
| `NAHSENAS_BALE_INTEGRATION_SECRET` | Bale inbound auth |
| `NAHSENAS_BALE_WEBHOOK_URL` | Core → Bale outbound |
| `NAHSENAS_TELEGRAM_INTEGRATION_SECRET` | Telegram inbound auth |
| `NAHSENAS_TELEGRAM_WEBHOOK_URL` | Core → Telegram outbound |
| `NAHSENAS_INTEGRATION_WEBHOOK_MAX_ATTEMPTS` | Retry attempts after sync failure (default 3) |
| `NAHSENAS_INTEGRATION_WEBHOOK_TIMEOUT` | Sync HTTP timeout seconds (default 15) |
| `NAHSENAS_PAYMENT_DEFAULT_GATEWAY` | Default payment gateway (default `Blupay`) |
| `NAHSENAS_PAYMENT_MIN_AMOUNT_IRR` | Minimum plan/payment amount in Rial (default 100000) |
| `NAHSENAS_BLUPAY_BASE_URL` | BluePay API base URL |
| `NAHSENAS_BLUPAY_API_KEY` | BluePay API key (`X-API-Key`) |
| `NAHSENAS_BLUPAY_WEBHOOK_TOKEN` | Secret in the inbound webhook URL path |

Adding a platform: extend `App\Enums\Platform`, add `integrations.{key}` in config, deploy new secret/webhook — **no new controller** in core.

---

## 8. Security notes

- Integration secrets are equivalent to platform root API keys — rotate via env, never log.
- Core **trusts** the integration service for messenger identity on each request.
- Do not expose `platform_metadata` in member `Profile.Get` in v1.

---

## 9. Observability

Core exposes **Prometheus metrics** at `GET /metrics` and **structured JSON logs** (stderr in Docker → Loki via Promtail). Grafana dashboards are provisioned from the repo (see [MONITORING.md](MONITORING.md)).

| Layer | Measured in core | Measured in integration services |
|-------|------------------|----------------------------------|
| HTTP API | RED + phase split (`db`, `redis`, `app`, `external_http`) | — |
| MySQL | Per-query latency, `table_group`, slow queries | — |
| Read models / Redis cache | Hit/miss/write per `key_family` | — |
| Outbound webhooks | Queued HTTP to Bale/Telegram URLs; `core_integration_webhook_dispatch` depth | Messenger-side delivery (recommended mirror) |
| Realtime (Reverb) | `nahsenas_realtime_events_published_total` by event/category | Web client connection health (client-side) |
| Queue | Job throughput, failures, per-action queue depth (`nahsenas_queue_depth{queue}`) | — |
| Infra | redis/mysql/nginx/php-fpm exporters | — |

**Webhook SLI (core-side):** success rate and latency of HTTP POST to `NAHSENAS_*_WEBHOOK_URL`. End-to-end “delivered in messenger within 5s” requires integrator metrics.

**Boundaries:** no PII in metric labels or logs; `MONITORING_ENABLED=false` in tests.

---

## 10. Related documents

| Document | Use |
|----------|-----|
| [MONITORING.md](MONITORING.md) | Metrics catalog, dashboards, bottleneck playbook |
| [PLATFORM_INTEGRATION.md](../platform-integration/PLATFORM_INTEGRATION.md) | Build/run integration services |
| [BUSINESS.md](../business/BUSINESS.md) | Product rules |
| [TECHNICAL.md](TECHNICAL.md) | Implementation map |
| [TESTING.md](TESTING.md) | Test suite and coverage |
