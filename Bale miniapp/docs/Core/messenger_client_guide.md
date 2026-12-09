# Messenger Client Integration Guide

| | |
|---|---|
| **Audience** | Teams building **messenger client surfaces** on Bale, Telegram, Rubika, or similar platforms — bot replies, Mini App chat UI, or hybrid |
| **Contract** | `2.25.0` · WS payload version `2` |
| **Companion docs** | [PLATFORM_INTEGRATION.md](platform-integration/PLATFORM_INTEGRATION.md) (full platform API) · [CONTRACT.md](platform-integration/CONTRACT.md) · [releases/v2.25.0.md](platform-integration/releases/v2.25.0.md) · [swagger.yaml](openapi/swagger.yaml) (HTTP schemas; WS whisper schemas are in this guide) |

This guide covers **only** how the messenger client should receive, render, send, reconnect, and display presence/media. For auth, coins, discovery, onboarding, and the full API catalog, see [PLATFORM_INTEGRATION.md](platform-integration/PLATFORM_INTEGRATION.md).

**Runtime contract check:**

```http
GET /api/integration/contract
```

No authentication required. Compare `version` and `realtime_payload_version` against your client implementation on deploy.

---

## Contents

1. [Architecture overview](#1-architecture-overview)
2. [Choose your pattern](#2-choose-your-pattern)
3. [Shared concepts (all patterns)](#3-shared-concepts-all-patterns)
4. [Pattern A — Webhook-only bot](#4-pattern-a--webhook-only-bot)
5. [Pattern B — Mini App with WebSocket](#5-pattern-b--mini-app-with-websocket)
6. [Pattern C — Hybrid (WS + webhook)](#6-pattern-c--hybrid-ws--webhook)
7. [Inbox and navigation](#7-inbox-and-navigation)
8. [Presence and typing UI](#8-presence-and-typing-ui)
9. [Media handling](#9-media-handling)
10. [Connection states and degraded mode](#10-connection-states-and-degraded-mode)
11. [Error handling](#11-error-handling)
12. [Implementation checklists](#12-implementation-checklists)
13. [Appendices](#13-appendices)

---

## 1. Architecture overview

Nahsenas uses a **two-tier model** for messenger integrations:

```mermaid
flowchart LR
  subgraph platformBackend [Your integration backend]
    Secret[platform_secret]
    Webhook[Webhook receiver]
    BFF[BFF for Mini App]
  end
  subgraph messengerClient [Messenger client - THIS GUIDE]
    BotUI[Bot replies]
    MiniApp[Mini App chat UI]
  end
  subgraph core [Nahsenas Core]
    REST[Member REST APIs]
    Reverb[Reverb WebSocket]
  end
  BotUI -->|Pattern A| Webhook
  MiniApp -->|Pattern B/C| Reverb
  Webhook -->|background push| BotUI
  BFF -->|mint bridge token| MiniApp
  Secret --> REST
  Secret --> BFF
```

| Layer | Responsibility |
|-------|----------------|
| **Your integration backend** | Holds `platform_secret`; calls Core REST APIs with `X-Acting-External-User-Id`; receives outbound webhooks; mints member tokens (direct REST) or bridge tokens (WS-only) for Mini Apps |
| **Messenger client** | Bot UI (Pattern A), Mini App chat UI (Pattern B), or both (Pattern C) |
| **Nahsenas Core** | Chat persistence, matching, wallet, Reverb realtime |

Core **never** talks to Telegram/Bale/Rubika directly. There is **no iframe embed SDK** — you build the messenger surface on your platform.

---

## 2. Choose your pattern

| Pattern | When to use | Realtime | Send path | Must update for 2.13.0? |
|---------|-------------|----------|-----------|-------------------------|
| **A — Webhook-only bot** | No custom chat UI; reply via messenger APIs | None | `POST /api/chat/messages` → **202** (HTTP allowlist again in **5.16.0**); inbound via `ChatMessageReceived` webhook | **No** — webhooks still fire after persist with full message |
| **B — Mini App (WS-first)** | Low-latency in-app chat (Telegram/Bale WebView) | Bridge token + Reverb | **Must** whisper `client-send-message` (do not REST-send from Mini App) | **Yes** — ephemeral WS, local cache merge, REST **202** |
| **C — Hybrid** | Mini App when foregrounded + bot push when backgrounded | WS + webhooks | Mini App: WS whisper; bot background: webhook | **Yes** — same as B plus dedup layer |

### Prerequisites (all patterns)

Before a member can chat:

1. **Register/sync** via integration auth (`GET /api/account/me` or `PUT /api/account/platform-sync`) — see [PLATFORM_INTEGRATION.md §4](platform-integration/PLATFORM_INTEGRATION.md#4-inbound-authentication-you--core).
2. **Complete AI onboarding** until `onboarding_completed: true` — see [§2.1](platform-integration/PLATFORM_INTEGRATION.md#21-ai-onboarding-required-for-new-members).
3. **Set active platform** when the user opens your channel:

```http
PUT /api/account/active-platform
Authorization: Bearer {platform_secret}
X-Acting-External-User-Id: {external_user_id}
Content-Type: application/json

{ "platform": "Telegram" }
```

Values: `Bale`, `Telegram`, `Rubika`, `Web`. Core also updates `active_platform` on each integration API call; explicit set is still recommended.

### Do / don't (all patterns)

| Do | Don't |
|----|-------|
| Store `platform_secret` server-side only | Embed `platform_secret` in Mini App or bot client code |
| Generate a UUID `client_message_id` on every send | Expect immediate server `id` from `POST /api/chat/messages` (returns **202** since 2.13.0) |
| Deliver outbound media via send-by-URL APIs | Use platform `copyMessage` for Nahsenas chat (cannot cross platforms) |
| Dedupe webhooks by `event_id` | Assume one delivery per event (core retries up to 3 times) |
| Poll inbox on demand; don't auto-navigate on `MatchFound` | Auto-open a new match thread without user action |

---

## 3. Shared concepts (all patterns)

### Product lines in scope

This guide applies to **`RandomMatch`**, **`DirectRequest`**, and **`DirectChat`** sessions while `status` is `Active`.

**Not covered here:** `AnonymousLink` — see [Appendix G — Anonymous link](platform-integration/PLATFORM_INTEGRATION.md#anonymous-link).

For the first `DirectChat` message, use `POST /api/direct-chat/messages`; subsequent messages use `POST /api/chat/messages` with `session_id`.

### `client_message_id` (required)

Every outbound message must include a **UUID** `client_message_id`. Use it as the local cache primary key until the server assigns a numeric `id`.

### Send response (contract 2.13.0)

`POST /api/chat/messages` returns **202 Accepted** — not **201**:

```json
{
  "client_message_id": "550e8400-e29b-41d4-a716-446655440000",
  "session_id": 7,
  "status": "accepted"
}
```

Obtain the server `id` via `.ChatMessagePersisted` (WS) or `GET /api/chat/messages?after_id=` (poll).

### Ephemeral WebSocket payloads

On the hot path, `.ChatMessageReceived` and `.ChatMessageSent` may carry `id: null` with a required `client_message_id`. Render immediately; bind the server `id` on `.ChatMessagePersisted`.

### Reply before persist

When replying to a message still in the accept/persist pipeline, send `reply_to_client_message_id` (parent's UUID). Use `reply_to_message_id` only when the parent has a persisted server `id`. **Mutually exclusive** — never send both.

### Dedup keys

When mixing WS and webhooks (Pattern C), dedupe by `client_message_id` first, then by server `id` / webhook `message_id`.

---

## 4. Pattern A — Webhook-only bot

Use this when users interact via bot commands and inline replies — no custom WebView chat UI.

### Flow overview

```mermaid
sequenceDiagram
  participant U as User
  participant M as Messenger
  participant Y as Your bot service
  participant C as Nahsenas Core

  U->>M: Send text/media
  M->>Y: Platform update webhook
  Y->>C: POST /api/chat/messages (202)
  Note over Y,C: Your service sends on behalf of user

  U->>M: Partner replies in Nahsenas
  C->>Y: ChatMessageReceived webhook
  Y->>M: sendMessage / sendPhoto / etc.
```

### Inbound (messenger → core)

**Text:**

1. Parse platform update; extract `external_user_id` and message text.
2. Resolve `session_id` from your local state or `GET /api/chat/sessions`.
3. Send with integration auth:

```http
POST /api/chat/messages
Authorization: Bearer {platform_secret}
X-Acting-External-User-Id: {external_user_id}
Content-Type: application/json

{
  "session_id": 7,
  "content_type": "Text",
  "body": "سلام",
  "client_message_id": "550e8400-e29b-41d4-a716-446655440000"
}
```

**Response 202:** `{ "client_message_id", "session_id", "status": "accepted" }`. For bot-only UI you typically do not need the server `id` immediately — the partner receives the message after persist via their delivery channel.

**Media:**

1. Parse update; map attachment to `media_kind` (`Image` | `Voice` | `Video` | `Document`). Reject stickers, locations, polls, contacts, etc.
2. Download file via platform API (`getFile` + file URL for Telegram/Bale-compatible APIs).
3. Upload to core:

```http
POST /api/chat/media
Authorization: Bearer {platform_secret}
X-Acting-External-User-Id: {external_user_id}
Content-Type: multipart/form-data

file=<binary>
media_kind=Image
```

4. Send message:

```json
{
  "session_id": 7,
  "content_type": "Media",
  "media_ref": "chat_media/abc123.jpg",
  "media_kind": "Image",
  "body": "optional caption",
  "client_message_id": "660e8400-e29b-41d4-a716-446655440001"
}
```

### Outbound (core → messenger)

Handle `ChatMessageReceived` on your HTTPS webhook endpoint.

**Envelope:**

```json
{
  "event_id": "evt_01HXYZ…",
  "event_type": "ChatMessageReceived",
  "platform": "Telegram",
  "external_user_id": "123456789",
  "occurred_at": "2026-06-03T12:00:00+00:00",
  "data": { }
}
```

**`data` fields:**

| Field | Type | Notes |
|-------|------|-------|
| `message_id` | integer | Server id (always present in webhook — fires after persist) |
| `session_id` | integer | |
| `content_type` | `Text` \| `Media` \| `System` | |
| `body` | string \| null | Caption for media |
| `media_ref` | string \| null | Storage key |
| `media_kind` | `Image` \| `Voice` \| `Video` \| `Document` \| null | |
| `media_url` | string \| null | Signed HTTPS URL when `media_ref` set |
| `system_event` | string \| null | When `content_type` is `System` |
| `sender_id` | integer | Core user id |
| `created_at` | ISO 8601 | |
| `product_line` | `RandomMatch` \| `DirectRequest` \| `DirectChat` | |

**Not in webhook:** `reply_to_message_id`, `reply_to` — poll `GET /api/chat/messages` if reply UI is needed.

**Delivery mapping:**

| `media_kind` | Messenger API |
|--------------|---------------|
| `Image` | `sendPhoto` |
| `Voice` | `sendVoice` |
| `Video` | `sendVideo` |
| `Document` | `sendDocument` |
| `Text` | `sendMessage` |

Pass `body` as caption when supported. Fetch from `media_url` before expiry (see [§9 Media handling](#9-media-handling)).

### Webhook delivery rules

- `ChatMessageReceived` goes to the recipient's **active platform** only (skipped when `active_platform` is `Web`).
- Core POSTs plain JSON — **no HMAC/signature**. Use TLS and optional IP allowlist.
- Retry: 3 attempts with backoff (10s / 60s / 300s); same `event_id` on retry — store `event_id` for idempotency.
- Fan-out to multiple messenger links uses a **distinct `event_id` per platform POST**.

### Inbox (bot menus)

```http
GET /api/chat/sessions?per_page=30&page=1
```

Show session list from `ChatInboxItem` rows. **Do not** auto-navigate into a new match when `MatchFound` arrives — let the user choose from inbox or a menu.

### Read receipts and reactions (bot)

**v1:** No `ChatMessageRead` or `ChatMessageReacted` webhooks. Poll `GET /api/chat/messages?session_id=` if your bot UI must show partner reads or reactions.

### 2.13.0 compatibility

**Webhook-only bots need no code change for 2.13.0.** Webhooks still fire **after persist** with the full message including `message_id`. The REST **202** change only affects clients that expected an immediate `id` in the send response.

---

## 5. Pattern B — Mini App with WebSocket

Use this for a Telegram/Bale Mini App (WebView) with a live chat thread — low latency, typing indicators, presence.

### 5.1 Backend responsibilities (BFF)

Your integration backend is a **Backend-for-Frontend** between the Mini App and Core.

**Direct Core REST (recommended, contract 2.14.0):** mint a full member token and let the Mini App call Core REST directly — lower latency than proxying every request. Send `X-Platform: telegram` (or `bale`) on every member request. The same token works for Reverb (`/api/broadcasting/auth`). See [PLATFORM_INTEGRATION.md §3.1](platform-integration/PLATFORM_INTEGRATION.md#31-mini-app-member-token-direct-core-rest).

**WS-only bridge token (legacy):** mint via `POST /api/realtime/token` when you still proxy REST through your BFF.

```mermaid
sequenceDiagram
  participant MA as Mini App
  participant Y as Your BFF
  participant C as Nahsenas Core
  participant R as Reverb

  MA->>Y: Messenger identity (e.g. initData)
  Y->>Y: Validate identity
  Y->>C: POST /api/account/member-token
  C-->>Y: token + member
  Y-->>MA: token (never platform_secret)
  MA->>C: GET /api/account/me
  Note over MA,C: Bearer token + X-Platform Telegram
  MA->>C: GET /api/realtime/config
  MA->>C: POST /api/broadcasting/auth
  MA->>R: Echo subscribe channels
```

**Steps (direct REST):**

1. User opens Mini App → your backend validates messenger identity (e.g. Telegram `initData`, Bale equivalent).
2. Optionally call `GET /api/integration/contract` to verify `version` / `realtime_payload_version`.
3. Mint member token (server-to-server only):

```http
POST /api/account/member-token
Authorization: Bearer {platform_secret}
X-Acting-External-User-Id: {external_user_id}
Accept: application/json
```

Optional: `member_sync` in JSON body (same rules as [PLATFORM_INTEGRATION.md §4](platform-integration/PLATFORM_INTEGRATION.md#4-inbound-authentication-you--core)).

**Response 200:** `{ "token": "42|…", "member": { … } }` — same shape as Web OTP login.

4. Return `{ token }` to the Mini App over HTTPS.
5. Mini App calls Core with `Authorization: Bearer {token}` + `X-Platform: telegram` on **every** member REST request.

**Steps (WS-only bridge — if you still proxy REST):**

```mermaid
sequenceDiagram
  participant MA as Mini App
  participant Y as Your BFF
  participant C as Nahsenas Core
  participant R as Reverb

  MA->>Y: Messenger identity (e.g. initData)
  Y->>Y: Validate identity
  Y->>C: POST /api/realtime/token
  C-->>Y: token + realtime config
  Y-->>MA: token + realtime (never platform_secret)
  MA->>C: GET /api/realtime/config
  MA->>C: POST /api/broadcasting/auth
  MA->>R: Echo subscribe channels
```

**Steps:**

1. User opens Mini App → your backend validates messenger identity (e.g. Telegram `initData`, Bale equivalent).
2. Optionally call `GET /api/integration/contract` to verify `version` / `realtime_payload_version`.
3. Mint bridge token (server-to-server only):

```http
POST /api/realtime/token
Authorization: Bearer {platform_secret}
X-Acting-External-User-Id: {external_user_id}
Accept: application/json
```

Optional: `member_sync` in JSON body (same rules as [PLATFORM_INTEGRATION.md §4](platform-integration/PLATFORM_INTEGRATION.md#4-inbound-authentication-you--core)).

**Response 200:**

```json
{
  "token": "42|…",
  "token_type": "Bearer",
  "expires_at": null,
  "realtime": {
    "broadcaster": "reverb",
    "key": "…",
    "host": "api.example.com",
    "port": 443,
    "scheme": "https",
    "auth_endpoint": "https://api.example.com/api/broadcasting/auth",
    "user_channel": "user.15",
    "session_channel_prefix": "private-session.",
    "events": ["ChatMessageReceived", "ChatMessagePersisted", "MemberRpcSucceeded", "…"],
    "client_commands": ["client-send-message", "client-mark-read", "client-member-rpc", "…"],
    "contract_version": "5.3.0",
    "realtime_payload_version": 2
  }
}
```

4. Return `{ token, expires_at: null, realtime }` to the Mini App over HTTPS.
5. Prefer **WS `client-member-rpc`** for member product (contract **5.0.0**). Keep HTTP only for multipart media, payment initiate, **`POST /chat/messages` (bots — contract 5.16.0)**, and other allowlisted surfaces; proxy those via integration auth if needed. **Mini Apps must use WS for all member product** including thread send (`client-send-message`) — do not call REST `POST /chat/messages` from Mini App UIs. Mini Apps **must** send `platform` on every RPC (contract **5.0.1**; same values as `X-Platform`).

**Bridge token scope:**

| Allowed | Denied |
|---------|--------|
| `GET /api/realtime/config` | Retired member REST → **410** `http.member_retired` (or `403` scope on allowlisted HTTP) |
| `POST /api/broadcasting/auth` | |
| Reverb subscribe + client whispers (`client-member-rpc`, chat whispers, bootstrap slices) | |

| Rule | Detail |
|------|--------|
| Who can mint | Integration secret only |
| TTL | **None** — `expires_at` is always `null` (contract **5.0.0**) |
| Rotation | Re-mint deletes prior `realtime-bridge` tokens for that member |

### 5.2 Client connection setup

**Stack:** [Laravel Echo](https://laravel.com/docs/broadcasting#client-side-installation) + `pusher-js` against Reverb.

**Channel auth:** `Authorization: Bearer {bridge_token}` on `realtime.auth_endpoint` (`POST /api/broadcasting/auth`).

**Channels:**

| Channel | When to subscribe | Purpose |
|---------|-------------------|---------|
| `private-{user_channel}` (e.g. `private-user.15`) | On app launch | Inbox updates, sender ack, presence |
| `private-session.{sessionId}` | When chat thread is open | Live messages, typing, read/receipts |

**Connection lifecycle:**

1. Mint bridge token from BFF.
2. Initialize Echo with `realtime.key`, `host`, `port`, `scheme`, `auth_endpoint`.
3. Subscribe to user channel; start presence heartbeat (~20s).
4. On thread open: subscribe to session channel.
5. On thread close: unsubscribe session channel.
6. Remint only on rotation / auth failure — tokens do **not** expire (contract **5.0.0**).

### 5.3 Server events

Listen with a **leading dot** in Echo (e.g. `.ChatMessageReceived`).

| Event | Channel | Purpose |
|-------|---------|---------|
| `.ChatMessageReceived` | session | Inbound message (ephemeral; `id` may be `null`) |
| `.ChatMessagePersisted` | session | Bind `client_message_id` → server `id`; merge content fields (contract **5.17.0**) |
| `.ChatMessageSent` | user | Sender ack (optional fast path) |
| `.ChatReadReceiptUpdated` | session | Read state changes |
| `.ChatReactionUpdated` | session | Reaction changes — `reactions` is post-action count summary on WS hot path; derive per-viewer `reacted` from `actor_user_id`, `action`, and `emoji` |
| `.ChatMessageUpdated` | session | Media state changes (view-once, expiry) **and** text/caption edits (`edited_at` / `is_edited`, contract 3.10.0) |
| `.ChatMessageDeleted` | session | Message removed for everyone — purge local cache |
| `.ChatSessionDeleted` | user | Chat soft-deleted from inbox (contract **5.1.0**) — remove row; honor history cutoff |
| `.TypingUpdated` | session | `{ session_id, user_id, is_typing }` |
| `.UserPresenceUpdated` | user | `{ user_id, presence }` |
| `.ChatInboxUpdated` | user | Inbox row refresh |
| `.ChatInboxFetched` | user | Correlated reply to `client-fetch-inbox` |
| `.MemberRpcSucceeded` / `.MemberRpcFailed` | user | Correlated reply to `client-member-rpc` (contract **5.0.0**) |
| `.MemberBootstrapSliceFetched` | user | Correlated reply to `client-bootstrap-*` (`profile` includes ordered `photos[]`) |
| `.AiMatchListUpdated` | user | AI Match list ready after `202 generating` |
| `.ChatMessagesFetched` | session | Correlated reply to `client-fetch-messages` |
| `.ChatMessagesDeletedFetched` | session | Correlated reply to `client-fetch-deleted-messages` |
| `.ChatMessagesEditedFetched` | session | Correlated reply to `client-fetch-edited-messages` |
| `.ChatFetchFailed` | user or session | Correlated fetch error |
| `.MemberNotificationReceived` | user | Match found, requests, etc. |

**Ignore:** `client-client-send-message` — raw Pusher whisper echo, not an application event.

Use full `client-*` whisper names when sending (see [§5.4](#54-client-whispers)). The server normalizes legacy short names via `RealtimeClientEventName`.

### 5.4 Client whispers

Send on the appropriate channel via Echo `channel.whisper('client-send-message', payload)` (or equivalent).

| Whisper | Channel | Payload |
|---------|---------|---------|
| `client-send-message` | session | Same JSON as REST send (see [Appendix A](#appendix-a-json-schemas)) |
| `client-mark-read` | session | `{ "last_read_message_id": 42 }` |
| `client-set-reaction` | session | `{ "message_id": 42, "emoji": "👍" }` |
| `client-remove-reaction` | session | `{ "message_id": 42 }` |
| `client-delete-message` | session | `{ "message_id": 42 }` and/or `{ "client_message_id": "uuid" }` |
| `client-delete-chat` | user | `{ "session_id": 7, "for_both": false }` — soft-delete inbox (contract **5.1.0**) |
| `client-edit-message` | session | `{ "message_id": 42, "body": "…" }` and/or `{ "client_message_id": "uuid", "body": "…" }` |
| `client-open-media-view` | session | `{ "message_id": 42 }` |
| `client-close-media-view` | session | `{ "message_id": 42, "elapsed_ms": 3200 }` |
| `client-typing` | session | `{ "is_typing": true }` |
| `client-fetch-messages` | session | `{ "request_id": "uuid", "page": 1, "per_page": 20 }` or `before_id` / `after_id` |
| `client-fetch-deleted-messages` | session | `{ "request_id": "uuid", "since": 0 }` — unix ms cursor |
| `client-fetch-edited-messages` | session | `{ "request_id": "uuid", "since": 0 }` — unix ms cursor |
| `client-presence-heartbeat` | user | `{}` — every ~20s while connected |
| `client-fetch-inbox` | user | `{ "request_id": "uuid", "page": 1, "per_page": 30 }` |
| `client-member-rpc` | user | `{ "request_id", "method", "path", "params"?, "platform"? }` — Mini Apps **must** set `platform` (`telegram`/`bale`/`rubika`); omit → Web (contract **5.0.1**) |
| `client-bootstrap-{slice}` | user | `{ "request_id" }` — slices: `profile`, `wallet`, `coin_costs`, `likes`, `realtime` |

**WS fetch (contract 2.18.0 / 2.18.1) + member RPC (5.0.0 / 5.0.1):** correlate replies by `request_id`. Success → `.ChatInboxFetched` / `.ChatMessagesFetched` / `.MemberRpcSucceeded` (same REST list/body shape + `request_id`). Errors → `.ChatFetchFailed` / `.MemberRpcFailed`. Most member product REST is **retired** (410); use WS. **Exception (5.16.0):** `POST /chat/messages` is allowlisted HTTP for webhook bots (Mini Apps must still whisper `client-send-message`; RPC `POST chat/messages` → `rpc.http_only`). Server replies **inline on the same socket**. Signed media URLs remain `POST /api/chat/media/urls`. On every `client-member-rpc`, Mini Apps send `platform` (= REST `X-Platform`); omitting resets `active_platform` to Web. **Replay guard (contract 5.18.0):** for `POST` / `PUT` / `PATCH` / `DELETE`, a `request_id` already claimed for that member is never invoked twice — the recorded response frame is re-sent instead (5 min). Use a fresh `request_id` per new attempt, and reuse one only when re-whispering the same attempt after a lost reply.

**Delete message (contract 2.23.0):** sender-only delete for everyone. On `.ChatMessageDeleted`, remove the bubble (Telegram-style exit animation) and purge IndexedDB by `message_id` / `client_message_id`. On thread open, call `client-fetch-deleted-messages` in parallel with entry window — **do not** keep “Updating…” pending on that reply. Store `next_since`. Pre-persist deletes must include `client_message_id` so the server tombstone blocks resurrection. If `reply_to` is null after a parent delete, render the child without a quote. No delete webhook.

**Soft-delete chat (contract 5.1.0):** whisper `client-delete-chat` on the user channel with `{ session_id, for_both }`. Optimistically remove the inbox row and toast; listen `.ChatSessionDeleted` — if `deleted_by_user_id` is self, ignore; otherwise remove the partner’s inbox row. After delete (or on restore via a new message), honor `history_cleared_before_message_id` so older messages stay hidden for cleared viewers. No REST route.

**Edit message (contract 3.10.0):** sender-only edit of Text `body` or Media caption within 48h. Non-empty body required on the API; empty composer should confirm delete instead. On `.ChatMessageUpdated`, merge `body` / `edited_at` / `is_edited` and show an “edited” label. On thread open, call `client-fetch-edited-messages` in parallel — **do not** keep “Updating…” pending on that reply. Pre-persist edits use `client_message_id` (queued until persist). No edit webhook.

**Allowed reaction emoji:** `👍`, `❤️`, `😂`, `😮`, `😢`, `😡`, `🔥`, `👏`. One reaction per user per message (set replaces). Not allowed on `System` messages.

**Reaction UX (WS hot path):** apply an optimistic local patch when the user picks an emoji (before the whisper round-trip). On `.ChatReactionUpdated`, replace the message's `reactions` array from `payload.reactions` (post-action counts). For the viewer who acted, set `reacted` on the matching emoji group when `action === 'set'` and clear it when `action === 'remove'`. When the reacted message is the session's last message, optional `last_message_reactions_summary` updates the inbox preview.

Queue `client-mark-read`, reactions, and media-view commands until the target message has `id > 0`.

### 5.5 Message lifecycle

#### WS-first send (preferred)

```mermaid
sequenceDiagram
  participant MA as Mini App
  participant WS as Reverb
  participant C as Nahsenas Core

  MA->>MA: Generate client_message_id (UUID)
  MA->>MA: Insert optimistic row (pending)
  MA->>WS: whisper client-send-message
  WS->>C: RealtimeClientEventHandler
  C->>WS: ephemeral .ChatMessageReceived / .ChatMessageSent (id null)
  MA->>MA: Mark sent in UI
  C->>C: DB insert (inline in Reverb handler)
  C->>WS: .ChatMessagePersisted
  MA->>MA: Rebind client_message_id to server id
```

#### Outbound (sender)

| Step | Action |
|------|--------|
| 1 | Generate `client_message_id` (UUID) |
| 2 | Insert optimistic row in local cache |
| 3 | Whisper `client-send-message` on `private-session.{sessionId}` (or POST **202** if WS unavailable) |
| 4 | Mark **sent** immediately after accept — do not wait for DB `id` |
| 5 | On `.ChatMessagePersisted`, set `id`; remove temp key for same `client_message_id` |
| 6 | Queue read / reaction / media-view until `id > 0` |

**Reply to own pending message:** use `reply_to_client_message_id`, not a temp `reply_to_message_id`.

#### Inbound (recipient)

| Step | Action |
|------|--------|
| 1 | On `.ChatMessageReceived`, append to UI even if `id` is `null` |
| 2 | Store keyed by `client_message_id` |
| 3 | On `.ChatMessagePersisted`, rebind to server `id` |
| 4 | Ignore `client-client-send-message` |

### 5.6 Local cache merge

Mirror the Web SPA contract ([`chat-message-store.ts`](../resources/js/lib/chat-message-store.ts) `syncEntryWindow`):

| When | Action |
|------|--------|
| Thread open | One `GET /api/chat/messages?page=1&per_page=20` |
| WS reconnect | Same one-shot entry sync |
| User scrolls up | `GET /api/chat/messages?before_id={oldest}&per_page=30` |
| Thread open (live) | **No** continuous `after_id` tail polling — rely on WS |

**Merge rules:**

1. Never replace the full message list if unpersisted `client_message_id` rows exist.
2. Merge server rows by `id`; dedupe by `client_message_id`.
3. If a server row matches an unpersisted local row by `client_message_id`, rebind instead of duplicating.
4. Poll results contain **persisted** rows only (`id > 0`).

**Outbox (disconnected send):**

1. Queue outbound messages locally when WS is down.
2. Replay whispers on reconnect with exponential backoff.
3. Do not mark failed until persist timeout (accept ≠ failed).

See [Appendix C](#appendix-c-local-cache-merge-pseudocode) for pseudocode.

---

## 6. Pattern C — Hybrid (WS + webhook)

Combine Pattern B (foreground Mini App) with Pattern A webhooks (background push).

```mermaid
sequenceDiagram
  participant MA as Mini App
  participant Y as Your service
  participant C as Core
  participant M as Messenger push

  Note over MA: Foreground - thread open
  MA->>C: WS subscribe private-session.{id}
  C->>MA: ephemeral .ChatMessageReceived

  Note over MA: Background - app closed
  MA->>MA: Unsubscribe session channel
  C->>Y: ChatMessageReceived webhook
  Y->>M: Bot push notification
```

### Rules

1. **Subscribe** `private-session.{sessionId}` only while the thread is visible in the Mini App.
2. **Unsubscribe** when the user backgrounds the app or navigates away.
3. **Background delivery:** rely on `ChatMessageReceived` webhook → messenger push (bot notification or platform push API).
4. **Dedup:** the same message may arrive on WS (ephemeral, before/around persist) and webhook (after persist). Dedupe by `client_message_id` first, then by `message_id` / server `id`.
5. **Active platform:** ensure `PUT /api/account/active-platform` routes webhooks to the correct messenger when the user is not on Web.

### Future optimization (do not depend on yet)

Core may skip `ChatMessageReceived` webhooks when the recipient is subscribed to the session channel. Build your hybrid client to handle **both** paths until this is announced in release notes.

---

## 7. Inbox and navigation

### List sessions

```http
GET /api/chat/sessions?per_page=30&page=1
```

Returns paginated `ChatInboxItem` rows:

| Field | Description |
|-------|-------------|
| `session_id` | Use for messages and WS subscribe |
| `product_line` | `RandomMatch`, `DirectRequest`, `DirectChat` |
| `last_message_preview`, `last_message_at` | Sort key |
| `partner` | Display name, visibility, `presence` |
| `unread_count` | |
| `is_pinned`, `pinned_at` | Pinned sessions sort first |
| `is_muted`, `muted_at` | Per-member mute; suppresses chat-message alerts |
| `last_message_is_mine`, `last_message_read_state` | Own-message read state |
| `last_message_reactions_summary` | Top emoji on last message |

Sort: pinned first, then `last_message_at` descending.

### Open thread

```http
GET /api/chat/sessions/{sessionId}
```

Returns `ChatSession` with `partner`, `status`, `product_line`.

### Continue chat

```http
GET /api/chat/active
```

Returns the most recently messaged thread or `{ "session": null }`.

### Pin / unpin

```http
POST /api/chat/sessions/{id}/pin
DELETE /api/chat/sessions/{id}/pin
```

### Mute / unmute notifications

Per-member on the inbox row. Suppresses `ChatMessageReceived` alerts (notification feed, web push, platform webhook) for that member only. Messages and unread still update.

```http
POST /api/chat/sessions/{id}/mute
DELETE /api/chat/sessions/{id}/mute
```

### Online indicator (inbox)

Show a **green online dot** only when partner presence is exact-online: `visibility: "Everybody"` and `is_online: true`. Fuzzy buckets (`Recently`, `WeekAgo`, `LongAgo`) do not get a green dot.

### Navigation rules

- Do **not** auto-navigate into new matches on `MatchFound` — show inbox or notification; let user open thread.
- Members **cannot end** chat sessions; threads persist in inbox.

---

## 8. Presence and typing UI

### Partner presence object

On session and inbox `partner.presence`:

```json
{
  "visibility": "Everybody",
  "is_online": true,
  "last_seen_at": null,
  "last_seen_bucket": null,
  "online_expires_at": "2026-07-12T15:30:00+00:00"
}
```

| Field | When set |
|-------|----------|
| `visibility` | Viewer's resolved visibility (`Everybody` \| `Nobody`) |
| `is_online` | Exact online (only when visibility allows) |
| `last_seen_at` | ISO 8601 exact last seen (Everybody only) |
| `last_seen_bucket` | `Recently` \| `WeekAgo` \| `LongAgo` (Nobody privacy) |
| `online_expires_at` | When `is_online` is true — heartbeat TTL hint |

### Settings

```http
GET /api/settings
PUT /api/settings
GET /api/account/deletion-survey
POST /api/account/delete

{ "preferences": { "online_status_visibility": "Everybody" } }
```

Values: `Everybody` (default) \| `Nobody`. Controls what **others** see about this member.

Proxied via your BFF for Mini Apps (bridge token cannot call settings).

### Presence heartbeat

Whisper `client-presence-heartbeat` on the user channel every **~20s** while WS connected. Broadcast auth on `private-user.*` also marks the member online (Redis TTL **30s**).

### Typing

- **Outbound:** debounce `client-typing` whispers from the composer (300–500ms client debounce recommended).
- **Inbound:** listen for `.TypingUpdated` on the session channel.
- **Server debounce:** ~3s TTL per user per session.

### Header subtitle priority (thread view)

When WS is connected and entry sync is idle:

1. **Connection state** — "Connecting…" / "Reconnecting…" / "Updating…"
2. **Partner typing** — "typing…"
3. **Online** — exact online
4. **Last seen** — relative time (Everybody) or fuzzy bucket (Nobody)
5. **Offline** — when applicable

Hide partner presence subtitles when WS is disconnected.

---

## 9. Media handling

### Upload limits

| `media_kind` | Max size | MIME examples |
|--------------|----------|---------------|
| `Image` | 50 MiB | jpeg, png, webp, gif |
| `Voice` | 50 MiB | ogg, opus, mpeg, mp4 |
| `Video` | 50 MiB | mp4, webm, quicktime |
| `Document` | 50 MiB | pdf, doc/docx, plain, mpeg/mp4 |

Profile / onboarding photos: **25 MiB** per file. Images are compressed on store (max edge 2048, quality ~80); see [Appendix F](platform-integration/PLATFORM_INTEGRATION.md#appendix-f-media-limits).

Full list: [PLATFORM_INTEGRATION.md Appendix F](platform-integration/PLATFORM_INTEGRATION.md#appendix-f-media-limits).

### Inbound (messenger → core)

1. Download from platform API.
2. `POST /api/chat/media` (multipart) via your BFF/integration backend.
3. Send message with `content_type: "Media"`, `media_ref`, `media_kind`, optional `body` caption.

### Outbound (core → messenger UI)

**Webhook / WS:** read `media_kind` and `media_url` from payload. Deliver via send-by-URL before URL expiry.

**Progressive image preview (v2.12.1+):** WS `.ChatMessageReceived` may include `thumbnail_url` (WebP, max width 480) for allowed image messages. Show blurred thumbnail first; load full `media_url` on tap.

**Batch URL resolve** when list rows omit inline URLs:

```http
POST /api/chat/media/urls
Content-Type: application/json

{
  "session_id": 7,
  "media_refs": ["chat_media/abc.jpg", "chat_media/def.ogg"]
}
```

Max 50 refs. Returns `{ "urls": { "<ref>": { "media_url", "thumbnail_url" } } }`. Omits refs not in session or when `media_state` is `locked` / `expired`.

### Signed URL expiry

Default TTL: **1 hour** (admin-configurable; can be disabled). Refresh via `POST /api/chat/media/urls` or re-fetch message if URL expired.

### Timed / view-once media

Use `client-open-media-view` when the user opens the viewer; `client-close-media-view` with `elapsed_ms` when they close. Listen for `.ChatMessageUpdated` for `media_state` changes (`locked`, `expired`).

---

## 10. Connection states and degraded mode

| State | Inbox | Open thread — receive | Open thread — send | Read / reactions |
|-------|-------|----------------------|-------------------|------------------|
| `connected` | `.ChatInboxUpdated` WS | `.ChatMessageReceived` WS | `client-send-message` whisper | WS whispers |
| `connecting` / `reconnecting` | Show connection label | Queue; entry sync after connect | Outbox pending | Queue until connected |
| `disconnected` | Poll every 5–15s | Entry sync on open only; no tail poll | Outbox pending; replay on reconnect | Queue until connected |

**Pattern A (bot):** no WS — poll inbox on user action; webhooks for inbound messages.

**Pattern B (Mini App):** prefer WS for all live-thread commands. REST send (**202**) is fallback when WS is unavailable; still handle ephemeral + persist binding.

---

## 11. Error handling

### HTTP status codes

| Code | Meaning | Client action |
|------|---------|---------------|
| `202` | Send accepted (not an error) | Show sent; wait for `.ChatMessagePersisted` |
| `401` | Invalid/expired token | Re-mint bridge token or re-auth |
| `402` | Insufficient coins | Show wallet UX (`required`, `available` in body) |
| `403` | Access denied / insufficient token scope | Check bridge token scope; use BFF for member APIs |
| `422` | Validation / business rule | Read `code` and `errors` — see [Appendix E of PLATFORM_INTEGRATION.md](platform-integration/PLATFORM_INTEGRATION.md#appendix-e-error-catalog) |

### Chat-specific behaviors

| Situation | Behavior |
|-----------|----------|
| Invalid reply target | Dropped on **persist** — message stored without reply; no HTTP error |
| Session not `Active` | `422` on send |
| Blocked partner | `422` `safety.blocked` (or `chat.cannot_send` once the session is Ended after Global block — contract **5.19.0**) |
| Bridge token expired | Disconnect Echo; re-mint from BFF |
| Media `locked` / `expired` | No URL in batch resolve; show locked UI |
| WS whisper while disconnected | Queue in outbox; do not mark sent until accept |

### Webhook handling

- Return **2xx** quickly; process async if needed.
- Store `event_id`; ignore duplicate deliveries.
- On failure, core retries — your handler must be idempotent.

---

## 12. Implementation checklists

### Pattern A — Webhook-only bot

- [ ] HTTPS webhook endpoint; idempotent `event_id` handling
- [ ] `ChatMessageReceived` handler with media send-by-URL mapping
- [ ] Inbound text/media → `POST /api/chat/messages` with `client_message_id`
- [ ] Media download + `POST /api/chat/media` pipeline
- [ ] `PUT /api/account/active-platform` on user session start
- [ ] Inbox via `GET /api/chat/sessions` (no auto-navigate on match)
- [ ] Poll messages for reply/read UI if needed
- [ ] Do not expect `id` in send **202** response

### Pattern B — Mini App (WS-first)

- [ ] BFF validates messenger identity
- [ ] `POST /api/account/member-token` mint (recommended) **or** `POST /api/realtime/token` for WS-only; never expose `platform_secret`
- [ ] Send `X-Platform: telegram` (or `bale`) on every Core allowlisted member REST call
- [ ] Send `platform: "telegram"` (or `bale`) on every `client-member-rpc` (contract **5.0.1**)
- [ ] Echo + pusher-js initialized from `GET /api/realtime/config` (same member token works for `/api/broadcasting/auth`)
- [ ] User channel subscribed on launch; presence heartbeat ~20s
- [ ] Session channel subscribed when thread opens
- [ ] Handle ephemeral `.ChatMessageReceived` (`id: null`)
- [ ] Rebind on `.ChatMessagePersisted`
- [ ] Local cache merge on entry/reconnect (not full replace)
- [ ] Outbox + replay on reconnect
- [ ] `client-send-message` preferred over REST
- [ ] Typing + presence UI
- [ ] Re-mint member token on re-login (prior tokens remain valid); re-mint bridge token before expiry if using WS-only path

### Pattern C — Hybrid

- [ ] All Pattern B items
- [ ] Subscribe/unsubscribe session channel on foreground/background
- [ ] Webhook push when backgrounded
- [ ] Dedup layer: `client_message_id` then `message_id`
- [ ] `active_platform` set correctly for webhook routing

---

## 13. Appendices

### Appendix A: JSON schemas

#### Send body (REST or `client-send-message` whisper)

```json
{
  "session_id": 7,
  "client_message_id": "550e8400-e29b-41d4-a716-446655440000",
  "content_type": "Text",
  "body": "hello",
  "reply_to_message_id": null,
  "reply_to_client_message_id": null
}
```

Media send — omit `session_id` in whisper (channel implies session); include in REST:

```json
{
  "session_id": 7,
  "client_message_id": "660e8400-e29b-41d4-a716-446655440001",
  "content_type": "Media",
  "media_ref": "chat_media/abc.jpg",
  "media_kind": "Image",
  "body": "caption"
}
```

#### WS `ChatMessage` (payload v2, ephemeral)

```json
{
  "realtime_payload_version": 2,
  "id": null,
  "client_message_id": "550e8400-e29b-41d4-a716-446655440000",
  "session_id": 7,
  "sender_id": 15,
  "content_type": "Text",
  "body": "hello",
  "media_ref": null,
  "media_kind": null,
  "media_url": null,
  "thumbnail_url": null,
  "reply_to_message_id": null,
  "reply_to": null,
  "reactions": [],
  "created_at": "2026-07-12T12:00:00+00:00"
}
```

#### `.ChatMessagePersisted`

```json
{
  "client_message_id": "550e8400-e29b-41d4-a716-446655440000",
  "id": 842,
  "session_id": 7,
  "sender_id": 42,
  "content_type": "Text",
  "body": "hello",
  "media_ref": null,
  "media_kind": null,
  "media_view_mode": "Normal",
  "media_view_duration_seconds": null,
  "reply_to_message_id": 41,
  "reply_to": { "id": 41, "body": "parent", "content_type": "Text" },
  "created_at": "2026-07-12T12:00:01+00:00",
  "edited_at": null,
  "is_edited": false
}
```

Patch local cache by `client_message_id` — merge `body` / `content_type` / `sender_id` / media identity from this payload (contract **5.17.0**). Do not invent an empty Text stub when the local row is missing; run entry sync instead.

#### `.TypingUpdated`

```json
{
  "session_id": 7,
  "user_id": 99,
  "is_typing": true
}
```

#### `.UserPresenceUpdated`

```json
{
  "user_id": 99,
  "presence": {
    "visibility": "Everybody",
    "is_online": true,
    "last_seen_at": null,
    "last_seen_bucket": null,
    "online_expires_at": "2026-07-12T12:00:30+00:00"
  }
}
```

#### Webhook `ChatMessageReceived.data`

See [§4 Outbound](#outbound-core--messenger) — full message after persist; always includes `message_id`.

---

### Appendix B: Echo initialization example

TypeScript pseudocode — adapt to your Mini App framework.

```typescript
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

interface RealtimeConfig {
  key: string;
  host: string;
  port: number;
  scheme: 'http' | 'https';
  auth_endpoint: string;
  user_channel: string; // e.g. "user.15"
}

function createEcho(bridgeToken: string, realtime: RealtimeConfig): Echo<'reverb'> {
  return new Echo({
    broadcaster: 'reverb',
    key: realtime.key,
    wsHost: realtime.host,
    wsPort: realtime.port,
    wssPort: realtime.port,
    forceTLS: realtime.scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    authEndpoint: realtime.auth_endpoint,
    auth: {
      headers: {
        Authorization: `Bearer ${bridgeToken}`,
        Accept: 'application/json',
      },
    },
  });
}

// User channel (on app launch)
const userChannelName = `private-${realtime.user_channel}`;
const userChannel = echo.private(userChannelName);

userChannel.listen('.ChatInboxUpdated', handleInboxUpdate);
userChannel.listen('.UserPresenceUpdated', handlePresence);
userChannel.listen('.ChatMessageSent', handleSenderAck);

// Presence heartbeat
setInterval(() => {
  userChannel.whisper('client-presence-heartbeat', {});
}, 20_000);

// Session channel (when thread opens)
function openThread(sessionId: number) {
  const sessionChannel = echo.private(`private-session.${sessionId}`);

  sessionChannel.listen('.ChatMessageReceived', handleInbound);
  sessionChannel.listen('.ChatMessagePersisted', handlePersistBind);
  sessionChannel.listen('.TypingUpdated', handleTyping);
  sessionChannel.listen('.ChatReadReceiptUpdated', handleRead);
  sessionChannel.listen('.ChatReactionUpdated', handleReaction);

  return sessionChannel;
}

// Send message
function sendMessage(sessionChannel: Channel, sessionId: number, body: string) {
  const clientMessageId = crypto.randomUUID();
  sessionChannel.whisper('client-send-message', {
    client_message_id: clientMessageId,
    content_type: 'Text',
    body,
  });
  // Show sent in UI immediately after whisper accept
  return clientMessageId;
}
```

Fetch fresh config anytime via `GET /api/realtime/config` with the bridge token.

---

### Appendix C: Local cache merge pseudocode

```typescript
function isUnpersisted(row: Message): boolean {
  return row.client_message_id != null && (row.id == null || row.id <= 0);
}

function syncEntryWindow(cache: Message[], serverWindow: Message[]): Message[] {
  const persisted = serverWindow.filter((m) => m.id != null && m.id > 0);
  const byClientId = new Map(cache.filter((m) => m.client_message_id).map((m) => [m.client_message_id, m]));
  const byId = new Map(cache.filter((m) => m.id && m.id > 0).map((m) => [m.id, m]));

  for (const serverRow of persisted) {
    if (serverRow.client_message_id) {
      const local = byClientId.get(serverRow.client_message_id);
      if (local && isUnpersisted(local)) {
        // Rebind: keep local content, apply server id
        byClientId.set(serverRow.client_message_id, { ...local, ...serverRow });
        continue;
      }
      byClientId.set(serverRow.client_message_id, serverRow);
    }
    byId.set(serverRow.id, serverRow);
  }

  // Keep unpersisted locals not yet on server
  for (const [cid, row] of byClientId) {
    if (isUnpersisted(row)) byId.set(row.id ?? -hash(cid), row);
  }

  return sortByCreatedAt([...byId.values()]);
}

function dedupeHybrid(wsRow: Message, webhookRow: WebhookMessage): boolean {
  if (wsRow.client_message_id && webhookRow.client_message_id) {
    return wsRow.client_message_id === webhookRow.client_message_id;
  }
  return wsRow.id != null && wsRow.id === webhookRow.message_id;
}
```

---

### Appendix D: Testing scenarios

| Scenario | Expected behavior |
|----------|-------------------|
| Send while WS connected | Ephemeral receive on partner; `.ChatMessagePersisted` on both sides; UI shows sent before `id` |
| Send while WS disconnected | Message stays pending in outbox; replays on reconnect; no duplicate if same `client_message_id` |
| WS reconnect mid-thread | One-shot `GET …?page=1&per_page=20` merge; unpersisted rows preserved |
| Duplicate WS + webhook (hybrid) | Single UI row after dedup by `client_message_id` |
| Reply to unpersisted parent | `reply_to_client_message_id` set; parent gets `reply_to` on persist |
| Invalid reply target | Message persists without reply; no error shown to sender |
| Bridge token expiry | Echo auth fails; re-mint from BFF; resubscribe channels |
| Media URL expired | Batch resolve via `POST /api/chat/media/urls` or re-fetch message |
| Partner typing | `.TypingUpdated` within ~3s of whisper; clears on `is_typing: false` or timeout |
| Presence Nobody privacy | Partner sees `last_seen_bucket` only; no exact `last_seen_at` |
| Webhook retry | Same `event_id`; handler idempotent; one user-visible delivery |

---

### Appendix E: Reference implementation (Web SPA)

The Nahsenas Web SPA is a **reference WS-first chat client** (full Sanctum token, not bridge token). Mirror these modules in your Mini App:

| File | Purpose |
|------|---------|
| [`resources/js/hooks/useSessionRealtime.ts`](../resources/js/hooks/useSessionRealtime.ts) | Session channel subscribe; WS event handlers |
| [`resources/js/lib/realtime-commands.ts`](../resources/js/lib/realtime-commands.ts) | Outbound whispers (send, read, reaction, typing, presence) |
| [`resources/js/lib/chat-message-store.ts`](../resources/js/lib/chat-message-store.ts) | Local cache merge, outbox, `syncEntryWindow` |
| [`resources/js/hooks/usePartnerPresence.ts`](../resources/js/hooks/usePartnerPresence.ts) | Presence + typing subtitle resolution |
| [`resources/js/lib/chat-connection-status.ts`](../resources/js/lib/chat-connection-status.ts) | Connection state labels |
| [`resources/js/providers/RealtimeProvider.tsx`](../resources/js/providers/RealtimeProvider.tsx) | Echo lifecycle, user channel, heartbeat |

**Differences for Mini Apps:**

| Web SPA | Mini App |
|---------|----------|
| Full Sanctum token in localStorage | Scoped bridge token from BFF |
| Reverb config from Vite env | Reverb config from `realtime` in bridge token response |
| WS-only send (no REST fallback) | REST **202** fallback acceptable when WS down |
| Phone OTP auth | Messenger identity via BFF |

---

## Related documents

| Document | Purpose |
|----------|---------|
| [PLATFORM_INTEGRATION.md](platform-integration/PLATFORM_INTEGRATION.md) | Full integration guide (auth, APIs, webhooks, coins, discovery) |
| [CONTRACT.md](platform-integration/CONTRACT.md) | Versioning and compatibility matrix |
| [releases/v2.13.0.md](platform-integration/releases/v2.13.0.md) | WS-first breaking changes and ops notes |
| [TECHNICAL.md](engineering/TECHNICAL.md) | Engineering detail on bridge tokens and chat pipeline |
| [swagger.yaml](openapi/swagger.yaml) | HTTP request/response schemas |
