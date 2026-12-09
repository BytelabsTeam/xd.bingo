# Platform System Design — Mini App + Core WS RPC (contract 5.17.0)

> Scope: **this repository** (the Nahsenas Telegram integration service + its React
> Mini App). Upstream Core contracts live in [`docs/Core/`](../Core/) — owned by the Core team.
> Schemas: [`docs/Core/openapi/swagger.yaml`](../Core/openapi/swagger.yaml).
> Migration: [`releases/v5.0.0.md`](../Core/platform-integration/releases/v5.0.0.md) · [`v5.0.1`](../Core/platform-integration/releases/v5.0.1.md) · [`v5.1.0`](../Core/platform-integration/releases/v5.1.0.md) · [`v5.4.0`](../Core/platform-integration/releases/v5.4.0.md) · [`v5.5.0`](../Core/platform-integration/releases/v5.5.0.md) · [`v5.6.0`](../Core/platform-integration/releases/v5.6.0.md) · [`v5.7.0`](../Core/platform-integration/releases/v5.7.0.md) · [`v5.8.0`](../Core/platform-integration/releases/v5.8.0.md) · [`v5.9.0`](../Core/platform-integration/releases/v5.9.0.md) · [`v5.10.0`](../Core/platform-integration/releases/v5.10.0.md) · [`v5.11.0`](../Core/platform-integration/releases/v5.11.0.md) · [`v5.12.0`](../Core/platform-integration/releases/v5.12.0.md) · [`v5.13.0`](../Core/platform-integration/releases/v5.13.0.md) · [`v5.14.0`](../Core/platform-integration/releases/v5.14.0.md) · [`v5.15.0`](../Core/platform-integration/releases/v5.15.0.md) · [`v5.16.0`](../Core/platform-integration/releases/v5.16.0.md) · [`v5.17.0`](../Core/platform-integration/releases/v5.17.0.md).

## 1. Contract 5.0.0–5.17.0 — Member product over WebSocket RPC

The Mini App mints a **Core Sanctum member token**, connects to Core **Reverb** with that
token, and invokes member product APIs via whisper `client-member-rpc` (and specialized
chat whispers). Retired member HTTP returns **410** — there is **no REST fallback**.

Contract **5.0.1:** every `client-member-rpc` includes `platform: "telegram"` (= REST `X-Platform`)
so Core keeps `active_platform` on Telegram.

Contract **5.1.0:** soft-delete chat via `client-delete-chat` on the user channel; partners receive `.ChatSessionDeleted`.

Contract **5.4.0:** privileged self-serve full re-onboarding reset (`POST /ai-onboarding/full-restart`) + `Member.is_beta` — Mini App clears local flags and shows welcome splash → wizard → `/start`.

Contract **5.5.0:** bot delivers `AdminMessage` webhooks (text / optional image or video).

Contract **5.6.0:** per-conversation mute in inbox and thread menus (`Chat.MuteSession` / `UnmuteSession`).

Contract **5.7.0:** listed messages may include stored `client_message_id`; merge prefers that key over content heuristics.

Contract **5.8.0:** bootstrap `coin_costs.direct_message.*` already resolved for the viewer’s gender (keys unchanged).

Contract **5.9.0:** Discovery ranking demotes heavily liked-today / long-offline members — **order only**, same list schema.

Contract **5.10.0:** client validates `display_name` trimmed length ≥ 3 (edit profile + AI onboarding); skip Telegram first-name confirm when name is shorter than 3.

Contract **5.11.0:**
- Bot delivers `LikesMatched` (mutual like) as **three** Telegram messages (`🎉`, `💞`, congratulatory text + «شروع گفتگو» → `chat_session_id`). One-way likes still use `LikedYou`.
- Mini App exposes **Unmatch** (`POST /chat/sessions/{id}/unmatch` via RPC): Ends shared chats, Global-blocks partner, soft-deletes actor inbox; renders `system_event: Unmatched`; disables composer when `status !== Active` or `unmatched`.
- Mini App **Global block** (contract **5.19.0** / **5.19.1**): Ends shared sessions on Core + `Blocked` system line for the partner; local freeze gate drops further inbound chat mutations; blocker keeps the thread with a blocked banner (inbox not soft-deleted). Freeze open threads from inbox `status` / `unmatched` — never denorm `is_active`.
- AI Match reminder interval / member-search max are Core admin settings (no Mini App schema change).

Contract **5.12.0:** Quiz Battle (`quiz_battle`) — Core game line; Platform UI optional until shipped.

Contract **5.13.0:**
- Break (`preferences.break_enabled` / bootstrap `profile.break_enabled`) excludes the member from discovery/search/AI Match.
- Discovery Boost (`POST /discovery/boost`, bootstrap `coin_costs.discovery.boost` + `profile.boost_expires_at`, list `slot_type: PaidBoost`).

Contract **5.14.0:** discovery cards and PublicProfile embed viewer `liked` (no like-status probe).

Contract **5.15.0:** Discovery blended ranking / slate mix (Core order; Mini App consumes open `slot_type` enum).

Contract **5.16.0:** Core restores HTTP `POST /chat/messages` for bots only — Mini App **must** keep whisper `client-send-message`.

Contract **5.17.0:** enriched `.ChatMessagePersisted` (`body` / `content_type` / `sender_id` / media identity). Mini App merges those fields; never invents empty Text stubs; entry-syncs when the local row is missing.
```
┌────────────┐  initData     ┌─────────────────────────┐  platform_secret + acting id   ┌──────────┐
│  Mini App  │ ────────────▶ │  This service (Laravel)  │ ─────────────────────────────▶ │   Core   │
│  (React)   │  POST /auth   │  mints member token only │  POST /api/account/member-token│          │
└─────┬──────┘               └───────────┬─────────────┘                                └───┬──────┘
      │                                  │ Telegram-only: presence, tg-photo, support contact │
      │  Bearer {member_token}           │                                                     │
      │  GET /api/realtime/config        │                                                     │
      │  (allowlisted HTTP)              │                                                     │
      │  Echo + client-member-rpc        │                                                     │
      │  + platform: telegram            │                                                     │
      │  client-bootstrap-*              │                                                     │
      └──────────────────────────────────┴─────────── Core Reverb WS ──────────────────────────┘
```

- **Auth:** validate Telegram `initData` → `POST /api/account/member-token` (S2S) → `{ token }`.
  Persist the Core Bearer in **localStorage** (sessionStorage mirror) bound to the Telegram user id;
  remint only when missing, identity mismatch, or 401. Map token → `external_user_id` forever on the
  BFF for Telegram-only routes. No bridge-token mint.
  First-register referral via `member_sync.referral_code`. Returning-member grace apply is FE WS RPC only (no BFF `POST /referral/apply`).
- **HTTP allowlist only:** auth mint, `GET /realtime/config`, `POST /broadcasting/auth`,
  multipart media (`/chat/media*`, `POST /profile/photos`, `POST /profile/photos/primary`,
  `POST /ai-onboarding/photos`, avatar), payment initiate, location, push. Send `X-Platform: telegram`
  on member HTTP. See Core v5.0.0 / v7.3.0 release notes.
- **Product APIs:** `client-member-rpc` on `private-user.{id}` with
  `{ request_id, method, path, params, platform: "telegram" }` → `.MemberRpcSucceeded` / `.MemberRpcFailed`.
  Path = former `/api/...` without `api/` prefix. Bodies match OpenAPI schemas.
- **Cold start:** auth (reuse durable token when present) → Echo connect → optional referral grace
  apply (WS) → parallel `client-bootstrap-{profile|wallet|coin_costs|likes|realtime}`
  → `.MemberBootstrapSliceFetched`. Profile slice includes ordered `photos[]`.
  Do **not** call retired `GET /miniapp/bootstrap` over HTTP.
- **Disconnect:** queue pending RPCs / whispers until reconnect, then flush. Global socket
  status banner shows only while disconnected; brief OK after reconnect, then hide.
- **AI Match:** on list **202** `generating`, wait `.AiMatchListUpdated` (no `poll_after_ms` poll).
- **Chat:** specialized whispers (`client-send-message`, `client-fetch-*`, …) only — no REST fallback.
  Unmatch via RPC `POST /chat/sessions/{id}/unmatch`.
- **Bot = notifications + quick-reply + preview product menu:** Core webhooks → Telegram `sendMessage` / media + Mini App deep links
  (including `AdminMessage`, `LikesMatched` three-message UX, `LikedYou` one-way). Incoming
  `ChatMessageReceived` also offers «پاسخ دادن» which accepts text/media in the bot chat and
  POSTs to Core (`reply_to_message_id`) like the Mini App composer.
  Allowlisted chat ids (`TELEGRAM_BOT_PREVIEW_CHAT_IDS`, keep until GA) also get in-bot Connect /
  Search / Coins / Profile / Referral via `BotProduct/*` (WS RPC + profile photo HTTP). Own profile
  shows primary photo + coins + tags (read-only); edit all fields except tags. Search هم‌استانی
  uses province only; discovery cards show tags instead of self/desired texts.
- **Onboarding:** Mini App drives AI onboarding JSON via WS RPC. Platform keeps Telegram photo
  check/import only: Bot API + allowlisted Core multipart. BFF must **not** call retired
  `GET /ai-onboarding/status` (use Platform `nahsenas.max_profile_photos` for download cap).
  Contract **7.3.0:** telegram-check still shows **face-only** suggestions; import / gallery
  **soft-accepts** all photos (no `face_preflight_rejected`); ≥1 photo required, face is not;
  skip is always hidden. Core auto-primaries the first face photo.
- **Primary-face photo policy (7.3.0):** only the primary gallery slot is face-gated.
  Bootstrap / profile / gallery expose `primary_face_ready`. Mini App shows an entry modal on
  every open while onboarding is complete and `primary_face_ready === false` (dismissible,
  CTA → Edit Profile). Soft-gate like / DirectChat / profile-view / RM / AI Match / TagPair
  before calling Core; global 422 `profile.primary_face_required` opens the same modal.
  Discovery **browse** stays allowed. Edit Profile uses an asymmetric grid: large primary
  (`POST /profile/photos/primary`) + secondaries (`POST /profile/photos`); primary has replace
  only (no delete). Bot onboarding matches Mini App (soft-accept, `profile_photo` advance,
  no skip); bot profile photo uses `uploadPrimaryPhoto`; social errors map to Persian copy
  + Mini App CTA. Contract source: [v7.3.0](../Core/platform-integration/releases/v7.3.0.md);
  Platform UX: [releases/v7.3.0.md](releases/v7.3.0.md).
- **Support contact:** Platform arms Telegram bot hand-off only; does not call Core `GET /support/session`.

## 2. Feature notes (still applicable from 3.x–4.x)

- Discovery / PublicProfile: `own_tags`, `self_text` / `desired_text`, `has_chat`, `chat_session_id`, `presence`.
- Profile completion (3.13.0): height + own tags nudge; bonus on `PUT /profile` via RPC.
- Member Search, Likes, edit/delete message sync — via RPC or chat whispers as before.
- Upload limits: Core [v4.2.0](../Core/platform-integration/releases/v4.2.0.md). Ops disk hygiene: [v4.2.1](../Core/platform-integration/releases/v4.2.1.md).

## 3. References

- Core OpenAPI: [`docs/Core/openapi/swagger.yaml`](../Core/openapi/swagger.yaml)
- [v5.0.0](../Core/platform-integration/releases/v5.0.0.md), [v5.0.1](../Core/platform-integration/releases/v5.0.1.md), [v5.1.0](../Core/platform-integration/releases/v5.1.0.md), [v5.4.0](../Core/platform-integration/releases/v5.4.0.md), [v5.5.0](../Core/platform-integration/releases/v5.5.0.md), [v5.6.0](../Core/platform-integration/releases/v5.6.0.md), [v5.7.0](../Core/platform-integration/releases/v5.7.0.md), [v5.8.0](../Core/platform-integration/releases/v5.8.0.md), [v5.9.0](../Core/platform-integration/releases/v5.9.0.md), [v5.10.0](../Core/platform-integration/releases/v5.10.0.md), [v5.11.0](../Core/platform-integration/releases/v5.11.0.md), [v5.12.0](../Core/platform-integration/releases/v5.12.0.md), [v5.13.0](../Core/platform-integration/releases/v5.13.0.md), [v5.14.0](../Core/platform-integration/releases/v5.14.0.md), [v5.15.0](../Core/platform-integration/releases/v5.15.0.md), [v5.16.0](../Core/platform-integration/releases/v5.16.0.md), [v5.17.0](../Core/platform-integration/releases/v5.17.0.md), [PLATFORM_INTEGRATION](../Core/platform-integration/PLATFORM_INTEGRATION.md), [messenger_client_guide](../Core/messenger_client_guide.md)
- Platform: [TECHNICAL.md](TECHNICAL.md), [TESTING.md](TESTING.md), [CHAT_MEDIA.md](CHAT_MEDIA.md), [releases/v7.3.0.md](releases/v7.3.0.md)
