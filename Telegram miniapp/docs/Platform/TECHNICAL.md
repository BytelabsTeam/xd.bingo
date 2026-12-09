# Platform Technical Reference — Contract 11.2.0

> Schemas: Core [openapi/swagger.yaml](../Core/openapi/swagger.yaml).
> Migration: [releases/v5.0.0.md](../Core/platform-integration/releases/v5.0.0.md) · [v5.0.1](../Core/platform-integration/releases/v5.0.1.md) · [v5.1.0](../Core/platform-integration/releases/v5.1.0.md) · [v5.4.0](../Core/platform-integration/releases/v5.4.0.md) · [v5.5.0](../Core/platform-integration/releases/v5.5.0.md) · [v5.6.0](../Core/platform-integration/releases/v5.6.0.md) · [v5.7.0](../Core/platform-integration/releases/v5.7.0.md) · [v5.8.0](../Core/platform-integration/releases/v5.8.0.md) · [v5.9.0](../Core/platform-integration/releases/v5.9.0.md) · [v5.10.0](../Core/platform-integration/releases/v5.10.0.md) · [v5.11.0](../Core/platform-integration/releases/v5.11.0.md) · [v5.12.0](../Core/platform-integration/releases/v5.12.0.md) · [v5.13.0](../Core/platform-integration/releases/v5.13.0.md) · [v5.14.0](../Core/platform-integration/releases/v5.14.0.md) · [v5.15.0](../Core/platform-integration/releases/v5.15.0.md) · [v5.16.0](../Core/platform-integration/releases/v5.16.0.md) · [v5.17.0](../Core/platform-integration/releases/v5.17.0.md) · [v5.18.0](../Core/platform-integration/releases/v5.18.0.md) · [v5.19.0](../Core/platform-integration/releases/v5.19.0.md) · [v5.19.1](../Core/platform-integration/releases/v5.19.1.md) · [v5.20.0](../Core/platform-integration/releases/v5.20.0.md) · [v5.20.1](../Core/platform-integration/releases/v5.20.1.md) · [v5.21.0](../Core/platform-integration/releases/v5.21.0.md) · [v5.27.0](../Core/platform-integration/releases/v5.27.0.md) · [v5.29.0](../Core/platform-integration/releases/v5.29.0.md) · [v6.0.0](../Core/platform-integration/releases/v6.0.0.md) · [v6.5.0](../Core/platform-integration/releases/v6.5.0.md) · [v6.6.0](../Core/platform-integration/releases/v6.6.0.md) · [v11.2.0](../Core/platform-integration/releases/v11.2.0.md).
> Upload limits: [v4.2.0](../Core/platform-integration/releases/v4.2.0.md). Disk hygiene: [v4.2.1](../Core/platform-integration/releases/v4.2.1.md).
> Platform geo wire-up: [releases/v11.2.0.md](releases/v11.2.0.md).

## 1. Contract header

```http
X-Platform: telegram
X-Contract-Version: 11.2.0
Authorization: Bearer {member_token}
```

Set `NAHSENAS_CONTRACT_VERSION=11.2.0` (PHP S2S) and FE `NAHSENAS_CONTRACT_VERSION` in `endpoints.ts`.

Allowlisted member HTTP sends `X-Platform: telegram`. Every `client-member-rpc` sends `platform: "telegram"` (contract **5.0.1**). Soft-delete chat uses `client-delete-chat` / `.ChatSessionDeleted` (contract **5.1.0**). Privileged full re-onboarding uses `POST /ai-onboarding/full-restart` via WS RPC (contract **5.4.0**). Bot delivers `AdminMessage` webhooks (contract **5.5.0**). Inbox/thread mute uses `POST|DELETE /chat/sessions/{id}/mute` (contract **5.6.0**). Optimistic chat merge prefers list `client_message_id` (contract **5.7.0**). Bootstrap `coin_costs.direct_message.*` are viewer-gender-resolved (contract **5.8.0**). Discovery list order applies Core demotion for liked-today / long-offline members with no Mini App schema change (contract **5.9.0**). Client validates `display_name` trimmed length ≥ 3 (contract **5.10.0**). Bot delivers `LikesMatched`; Mini App Unmatch via `POST /chat/sessions/{id}/unmatch` — contract **5.11.0**. Quiz Battle is Core-only until Platform ships UI (contract **5.12.0**). Break + Discovery Boost (settings `break_enabled`, `POST /discovery/boost`, bootstrap `coin_costs.discovery.boost` / `boost_expires_at`) — contract **5.13.0**. Discovery cards / PublicProfile embed `liked` (contract **5.14.0**). Discovery blended ranking (contract **5.15.0**). Bot REST send allowlist is Core-side only — Mini App stays WS for send (contract **5.16.0**). Enriched `.ChatMessagePersisted` merge + no empty stubs / entry-sync on miss (contract **5.17.0**). Global block Ends shared chats + freeze (contract **5.19.0**); inbox freeze uses `status` / `unmatched` never denorm `is_active` (contract **5.19.1**). Chat thread open trims UI to newest entry window; older history via `before_id` (contract **5.20.1**). DirectChat acceptance gate: hide composer when `can_compose` is false; show accept/reject when `show_accept_prompt`; paid «پیام مستقیم» pill when `show_resend_cta` via `POST /direct-chat/messages` only; bot omits quick-reply for pending recipients (contract **5.21.0**). Appearance own-tag groups (contract **5.27.0**). Deterministic Self Appearance onboarding chips (contract **5.29.0**). **Static tag catalog** — unified `tags`+`own_tags`; `tag_id === id`; AI select-only; filters use catalog `id` (contract **6.0.0**). Desired / partner-preference tags use dedicated GET|PUT `/profile/desired-tags` (literal RPC path) plus `desired_tags` on own `GET /profile` (contract **6.6.0**).

## 2. Transport matrix

| Surface | Transport |
|---------|-----------|
| `POST /api/auth/telegram` (this BFF) | HTTP same-origin |
| `POST /api/account/member-token` (Core S2S) | HTTP from BFF |
| `GET /api/realtime/config`, `POST /api/broadcasting/auth` | HTTP allowlist |
| Multipart media / photos / payment initiate / location | HTTP allowlist + `X-Platform` |
| Member product (profile, discovery, wallet, likes, AI match, AI onboarding JSON, referral apply, unmatch, device geo `geo/me`, …) | **WS** `client-member-rpc` + `platform: telegram` |
| Cold-start slices | **WS** `client-bootstrap-*` |
| Chat send / read / reactions / fetch / edit / delete / mute | **WS** specialized whispers / RPC |
| Telegram-only (`/api/miniapp/*` presence, support contact, tg photo check/import) | HTTP same-origin (Bot API / local); **no** retired Core member JSON HTTP |
| Device geo (11.2.0) | Telegram `LocationManager` → `PUT/DELETE/GET geo/me` over RPC only; never raw HTTP; never expect lat/lng in responses |

**Never** fall back from WS to retired member HTTP (410 `http.member_retired`).

## 3. FE map

| Area | Notes |
|------|--------|
| API client | `platform/api/client.ts` — durable localStorage Bearer (+ session mirror); allowlist HTTP vs RPC + queue-until-reconnect; HTTP sends `X-Platform` |
| Realtime RPC | `features/chat/realtime/fetch.ts` — `memberRpcRequest` always includes `platform: 'telegram'` |
| Realtime | `features/chat/realtime/*` + `realtimeController` — Echo, RPC listeners, `memberRpcReady` |
| Bootstrap | Auth → Echo → optional referral grace → parallel bootstrap slices → onboarding gate; DM costs from `coin_costs.direct_message.*`; Break/Boost from profile + `coin_costs.discovery.boost` (5.13) |
| Socket banner | Global UI: disconnected only; brief OK after reconnect |
| AI Match | RPC list; wait `.AiMatchListUpdated` on 202 |
| Chat | WS-only fetch/mutations; mute UI; list merge prefers `client_message_id` (5.7); Unmatch menu + `unmatched` composer lock (5.11); Persisted merge body/content + entry-sync on miss (5.17); DirectChat gate: accept/reject bar, «پیام مستقیم» resend pill via `/direct-chat/messages` while pending (5.21) |
| Display name | Edit profile + onboarding enforce min length 3 (5.10) |
| LikesMatched toast | `.MemberNotificationReceived` → deep-link `chat_session_id` (5.11) |
| Break / Boost | Settings Break toggle; profile + discovery Boost promo/timer (`POST /discovery/boost`) (5.13) |
| Desired tags | Dedicated page: `GET /own-tags?assignment=desired` + `GET|PUT /profile/desired-tags`; seed from `desired_own_tag_ids` (fallback own `GET /profile` → `desired_tags`); not on Public/Discovery (6.6.0) |
| Primary-face (7.3.0) | `primary_face_ready` on bootstrap; HTTP `POST /profile/photos/primary`; entry modal + social soft-gates; onboarding import soft-accept |
| Device geo (11.2.0) | Optional `GeoLocationGate`; `platform/geo/*` upsert/clear/status; sync after `waitUntilMemberRpcReady`; no Discovery distance yet |

## 4. Platform routes (Telegram-only)

| Method | Path | Purpose |
|--------|------|---------|
| POST | `/api/auth/telegram` | Mint Core member token (`member_sync.referral_code` on first register); BFF remembers Core token → Telegram user id **forever** (`MiniAppTokenService`) |
| POST | `/api/miniapp/onboarding/photos/telegram-import` | Bot API / gallery → Core multipart `POST /ai-onboarding/photos` only |
| GET | `/api/miniapp/onboarding/photos/telegram-check` | Telegram profile photos? (Bot API only; gallery cap from Platform config) |
| PATCH | `/api/miniapp/stranger/profile/random-search-incomplete-ack` | Local ack |
| POST | `/api/miniapp/stranger/support/contact` | Arm bot support hand-off (no Core session HTTP) |
| PUT/DELETE | `/api/miniapp/chat/presence` | Platform presence |

Base-data profile persist + AI onboarding JSON (status/start/messages/skip/complete/match-feedback) run in the Mini App via WS RPC (not BFF → Core HTTP).

TG photo helpers must **not** call retired `GET /ai-onboarding/status` from the BFF. Cap downloads with `nahsenas.max_profile_photos`; Core enforces the real gallery cap on multipart upload. Empty import returns `{ imported: false }` without nested Core status — FE keeps WS store / refreshes via RPC.

Returning-member referral grace apply is Mini App FE `POST /referral/apply` via WS RPC after connect — not Platform auth HTTP.

## 5. Bot webhooks (notifications + quick-reply)

| Event | Handler | Notes |
|-------|---------|-------|
| `AdminMessage` | `DeliverAdminMessageHandler` | Text / photo / video caption (contract **5.5.0**) |
| `AdminLoginOtp` | `DeliverAdminLoginOtpHandler` | Admin panel OTP code to chat id (contract **6.1.0**); never log the code |
| `LikedYou` | `DeliverLikedYouHandler` | One-way like only (not mutual after **5.11.0**) |
| `LikesMatched` | `DeliverLikesMatchedHandler` | Three messages: `🎉`, `💞`, congrat text + «شروع گفتگو» → `chat_session_id` (**5.11.0**) |
| `ChatMessageReceived` | `DeliverChatMessageHandler` | Two pushes; inline «پاسخ دادن» (`cr:{sessionId}:{messageId}`) above «باز کردن گفتگو» when `message_id` present; **5.21.0** pending gate (`show_accept_prompt`): no quick-reply, «مشاهده درخواست» deep-link |
| Chat / discovery / … | Existing deliver handlers | Unchanged |

Muted sessions suppress Core alert emit; live chat delivery still runs (contract **5.6.0**).

### Chat quick-reply (bot)

1. User taps «پاسخ دادن» on a `ChatMessageReceived` notification.
2. Bot arms cache pending state (`session_id`, `reply_to_message_id`) and prompts with reply keyboard «لغو پاسخ».
3. Next user message:
   - Exact «لغو پاسخ» → clear state + remove keyboard
   - Text starting with `/` → clear state and continue orchestrator (e.g. `/start`)
   - Text and/or Image / Voice / Video / Document → download from Telegram → `POST /api/chat/media` (if media) → `POST /api/chat/messages` with `reply_to_message_id` + `client_message_id`
4. Partner receives the message via Core WS + Telegram webhook like any Mini App send.
5. Handler: `ChatReplyConversationHandler` (after support, before media guards).

### In-bot product preview (`TELEGRAM_BOT_PREVIEW_CHAT_IDS`)

Allowlisted Telegram chat ids (comma-separated env → `config('telegram.preview_chat_ids')` → `BotPreviewRegistry`) see the Reply Keyboard product menu (connect / search / coins / profile / referral). Everyone else keeps legacy `/start` (open Mini App + support). **Do not remove this gate** until GA; use multiple ids to test with two people, e.g. `TELEGRAM_BOT_PREVIEW_CHAT_IDS=103063134,222222222`.

| Flow | Class | Notes |
|------|-------|-------|
| Own profile | `BotProfileFlow` | Primary photo + coins + full fields (tags read-only); edit name/bio/gender/birth/height/location/self/desired/photo via wizard; tags not editable in bot |
| Search | `BotDiscoveryFlow` | Modes: هم‌استانی (**province_id only**), هم‌سن، کاربران جدید، افراد نزدیک (city-first); cards show tags (not self/desired texts) |
| Wallet / referral / random match / active chat | `BotWalletFlow` / `BotReferralFlow` / `BotRandomMatchFlow` / `BotActiveChatFlow` | Core via `BotMemberApi` (WS RPC) + photo upload HTTP |

### `LikesMatched` bot copy (contract 5.11.0)

1. Message body: `🎉` (no keyboard)
2. Message body: `💞` (no keyboard)
3. Congratulatory Persian body with `from_display_name`; inline «شروع گفتگو» → Mini App `chat-{sessionId}` (fallback open Mini App if session missing)

## 6. Unmatch (contract 5.11.0)

| | |
|--|--|
| RPC | `POST /chat/sessions/{sessionId}/unmatch` via `client-member-rpc` |
| FE entry | Thread overflow menu «آن‌مچ» + confirm sheet |
| Session fields | `unmatched`, `unmatched_at` on session / inbox |
| System line | `system_event: Unmatched` — prefer `metadata.body_fa` / `body` |
| Composer | Disabled when `status !== Active` or `unmatched` |
| Errors | `chat.cannot_unmatch`, `chat.already_unmatched`, `chat.unmatched` |

## 6.1 Global block ends chats (contract 5.19.0 / 5.19.1)

| | |
|--|--|
| RPC | `POST /safety/blocks` via `client-member-rpc` |
| Core | Ends shared non-Support sessions; posts `system_event: Blocked` for the partner |
| Local sync | `syncChatBlockStatus` sets `block_status` + `status: Ended` so the blocker freezes immediately |
| Freeze gate | When `Ended` / `unmatched` / blocked / partner deleted — ignore inbound Received / whisper / Persisted / edit / delete / reaction / typing |
| Transition | Still Active + `Blocked`/`Unmatched` system line → merge once, then `setSession` Ended |
| Inbox | `.ChatInboxUpdated` with `status: Ended` / `unmatched` patches open `sessions[id]` (contract **5.19.1** — never use denorm `is_active`) |
| Composer | Locked via Ended / block / unmatched; `sendText` / media / outbox replay refuse when frozen |
| System line | `system_event: Blocked` — prefer `metadata.body_fa` / `body` |

## 7. Break & Discovery Boost (contract 5.13.0)

| | |
|--|--|
| Break | Settings toggle → `PUT /settings` `{ preferences: { break_enabled } }`; bootstrap `profile.break_enabled` |
| Boost | Profile + discovery promo → `POST /discovery/boost`; timer from `boost_expires_at`; cost from `coin_costs.discovery.boost` |
| List | Page 1 may include `slot_type: PaidBoost` |
| Scope | Break excludes Discovery / Member Search / AI Match only — chats/likes/DM unchanged |

## 9. Primary-face photo policy (contract 7.3.0)

Contract source: Core [v7.3.0](../Core/platform-integration/releases/v7.3.0.md). Platform UX: [releases/v7.3.0.md](releases/v7.3.0.md).

| | |
|--|--|
| Readiness | `primary_face_ready` on bootstrap slim profile, `GET /profile`, gallery, onboarding status |
| Primary upload | HTTP multipart `POST /profile/photos/primary` field `photo` (`ProfilePhotoClient::uploadPrimaryPhoto`) |
| Secondary upload | HTTP multipart `POST /profile/photos` field `photos[]` — no face gate |
| Onboarding BFF | `telegram-check` still filters clean no-face; `telegram-import` always persists to Core (no `face_preflight_rejected`) |
| Skip | Hidden in Mini App + Bot; Core `POST /ai-onboarding/photos/skip` → 422 `onboarding.photo_not_skippable` |
| Complete key | `profile_photo` (≥1 gallery photo). Face / primary not required to finish onboarding |
| Entry modal | Every Mini App bootstrap while onboarding completed and `primary_face_ready === false`; dismissible; CTA Edit Profile |
| Soft-gates | Like, DirectChat, profile-view record, RM join, AI Match list, TagPair find — before Core; Discovery browse allowed |
| Global 422 | `profile.primary_face_required` (deprecated `matching.photo_face_required`) → same modal |
| Bot | Soft-accept onboarding photos; advance on `profile_photo`; `uploadPrimaryPhoto` for profile; Persian copy for `primary_face_required` / `no_face_detected` + Mini App CTA |

### Error codes (Platform mapping)

| Code | Mini App | Bot |
|------|----------|-----|
| `profile.primary_face_required` | Entry / action modal | Toast + Mini App button |
| `matching.photo_face_required` | Same as above (deprecated) | Same |
| `profile.primary_photo_not_deletable` | Hide delete on primary; toast if called | — |
| `profile.no_face_detected` / `profile.primary_requires_face` | Toast on primary upload | `primaryPhotoNeedsFace` + Mini App CTA |
| `onboarding.photo_not_skippable` | Skip UI hidden | Dedicated skip-failed copy |

## 8. Production Docker disk hygiene (contract 4.2.1)

Unchanged ops guidance — see Core [v4.2.1](../Core/platform-integration/releases/v4.2.1.md) and [MONITORING.md](../Core/engineering/MONITORING.md).
