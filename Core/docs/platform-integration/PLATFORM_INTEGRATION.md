# Nahsenas — Platform Integration Guide

| | |
|---|---|
| **Audience** | Teams building **integration services** (Bale, Telegram, future messengers) |
| **Core architecture** | [SYSTEM_DESIGN.md](../engineering/SYSTEM_DESIGN.md) |
| **HTTP schemas** | [swagger.yaml](../openapi/swagger.yaml) |
| **Product rules** | [BUSINESS.md](../business/BUSINESS.md) |
| **Contract versioning** | [CONTRACT.md](CONTRACT.md) · [RELEASE_NOTES.md](RELEASE_NOTES.md) |

**Contents:** [§0 Contract](#0-integration-contract-versioning) · [AI onboarding](#21-ai-onboarding-required-for-new-members) · [Tag restart (profile)](#22-tag-onboarding-restart-profile--mini-app) · [Admin forced re-onboarding](#23-admin-forced-full-re-onboarding) · [Auth](#4-inbound-authentication-you--core) · [Webhooks](#9-flow-d--outbound-webhooks-core--you) · [Plans](#12-plans--purchase) · [Chat](#13-chat-messaging-contract) · [Random match](#14-random-match-queue) · [API catalog](#16-complete-member-api-catalog) · [Appendix A: Enums](#appendix-a-domain-enums) · [Appendix B: Webhooks](#appendix-b-webhook-catalog) · [Appendix C: system_event](#appendix-c-system_event-strings) · [Appendix D: member_sync](#appendix-d-member_sync-validation) · [Appendix E: Errors](#appendix-e-error-catalog) · [Appendix F: Media](#appendix-f-media-limits) · [Appendix G: Recipes](#appendix-g-feature-integration-recipes) · [Appendix H: Ops](#appendix-h-environment-and-ops)

Integrator-critical contracts (auth, onboarding, tags, webhooks, **contract v2 chat delivery**) are **fully specified in this document**. Other HTTP field shapes may also appear in [swagger.yaml](../openapi/swagger.yaml) (not always kept in sync).

---

## 0. Integration contract versioning

**Current contract:** `11.2.0` · **WS payload:** `realtime_payload_version: 2`

| Resource | Purpose |
|----------|---------|
| [CONTRACT.md](CONTRACT.md) | Semver rules, compatibility matrix, `X-Contract-Version` |
| [RELEASE_NOTES.md](RELEASE_NOTES.md) | When you must update your integration |
| [releases/v11.2.0.md](releases/v11.2.0.md) | Contract 11.2.0 — Member device geo storage (`geo/me` via client-member-rpc) |
| [releases/v11.1.0.md](releases/v11.1.0.md) | Contract 11.1.0 — Admin Locations catalog (cities + provinces; admin SPA only) |
| [releases/v11.0.0.md](releases/v11.0.0.md) | Contract 11.0.0 — Profile completion badge v2; no reward (breaking for reward UX) |
| [releases/v10.0.0.md](releases/v10.0.0.md) | Contract 10.0.0 — Referral milestone plan rewards (breaking) |
| [releases/v9.0.0.md](releases/v9.0.0.md) | Contract 9.0.0 — Plan policy overhaul + 24h Discovery clocks |
| [releases/v8.0.0.md](releases/v8.0.0.md) | Contract 8.0.0 — Discovery ranking + per-user cooldown; required `POST /discovery/seen` |
| [releases/v7.4.0.md](releases/v7.4.0.md) | Contract 7.4.0 — Random diversified match preview; remove onboarding `match_score` |
| [releases/v7.3.0.md](releases/v7.3.0.md) | Contract 7.3.0 — Primary-face photo policy |
| [releases/v7.2.0.md](releases/v7.2.0.md) | Contract 7.2.0 — Optional profile more_info (job/education/lifestyle) + options catalog |
| [releases/v7.1.0.md](releases/v7.1.0.md) | Contract 7.1.0 — Looking for onboarding + profile field |
| [releases/v7.0.0.md](releases/v7.0.0.md) | Contract 7.0.0 — Coins → subscription plans (breaking) |
| [releases/v6.9.0.md](releases/v6.9.0.md) | Contract 6.9.0 — Profile Views (who viewed me) |
| [releases/v6.7.0.md](releases/v6.7.0.md) | Contract 6.7.0 — Member self-delete + dynamic exit survey |
| [releases/v6.6.0.md](releases/v6.6.0.md) | Contract 6.6.0 — Desired / partner-preference tags edit APIs |
| [releases/v6.5.0.md](releases/v6.5.0.md) | Contract 6.5.0 — profile `own_tags` include AI Self + `source` (PUT replaces all collectable Self) |
| [releases/v6.4.0.md](releases/v6.4.0.md) | Contract 6.4.0 — async catalog-only tag extract (complete before LLM; tags may lag) |
| [releases/v6.3.0.md](releases/v6.3.0.md) | Contract 6.3.0 — AI location extract-only (internal; no client UX change) |
| [releases/v6.2.0.md](releases/v6.2.0.md) | Contract 6.2.0 — 3 static onboarding tag questions + titles; drop `single_question_only` |
| [releases/v6.1.0.md](releases/v6.1.0.md) | Contract 6.1.0 — AdminLoginOtp + admin OTP auth / admin management |
| [releases/v6.0.0.md](releases/v6.0.0.md) | Contract 6.0.0 — Static tag catalog (breaking: `tag_id === id`) |
| [releases/v5.32.0.md](releases/v5.32.0.md) | Contract 5.32.0 — Admin Tags catalog (admin SPA only) |
| [releases/v5.31.0.md](releases/v5.31.0.md) | Contract 5.31.0 — Discovery photo priority + hard cooldown |
| [releases/v5.30.1.md](releases/v5.30.1.md) | Contract 5.30.1 — Admin orphan avatar_path scan + purge |
| [releases/v5.30.0.md](releases/v5.30.0.md) | Contract 5.30.0 — Admin face-detection gallery scan + hard purge |
| [releases/v5.29.0.md](releases/v5.29.0.md) | Contract 5.29.0 — Deterministic Self Appearance onboarding (`own_tag_ids`) |
| [releases/v5.28.0.md](releases/v5.28.0.md) | Contract 5.28.0 — Face-detect-only API (no persist) |
| [releases/v5.27.0.md](releases/v5.27.0.md) | Contract 5.27.0 — Appearance own-tag groups |
| [releases/v5.26.0.md](releases/v5.26.0.md) | Contract 5.26.0 — Free Discovery feed |
| [releases/v5.25.0.md](releases/v5.25.0.md) | Contract 5.25.0 — Admin engagement leaderboard |
| [releases/v5.24.0.md](releases/v5.24.0.md) | Contract 5.24.0 — Customer 360 Analytics tab |
| [releases/v5.23.0.md](releases/v5.23.0.md) | Contract 5.23.0 — Customer 360 Interaction likes |
| [releases/v5.22.0.md](releases/v5.22.0.md) | Contract 5.22.0 — Local MediaPipe face gate |
| [releases/v5.21.0.md](releases/v5.21.0.md) | Contract 5.21.0 — DirectChat acceptance gate |
| [releases/v5.20.0.md](releases/v5.20.0.md) | Contract 5.20.0 — Incomplete onboarding Mini App reminders |
| [releases/v5.19.1.md](releases/v5.19.1.md) | Contract 5.19.1 — Inbox `status` / `ended_at`; freeze signal fix |
| [releases/v5.19.0.md](releases/v5.19.0.md) | Contract 5.19.0 — Global block Ends shared chats + `Blocked` system message |
| [releases/v5.18.0.md](releases/v5.18.0.md) | Contract 5.18.0 — WS RPC replay guard + one open report per reporter/target |
| [releases/v6.8.0.md](releases/v6.8.0.md) | Contract 6.8.0 — Min signup age 16; admin age buckets |
| [releases/v6.9.0.md](releases/v6.9.0.md) | Contract 6.9.0 — Profile Views (who viewed me) |
| [releases/v6.9.0.md](releases/v6.9.0.md) | Contract 6.9.0 — Profile Views (who viewed me) |
| [releases/v5.17.0.md](releases/v5.17.0.md) | Contract 5.17.0 — Enriched `.ChatMessagePersisted` (empty-bubble fix) |
| [releases/v5.16.0.md](releases/v5.16.0.md) | Contract 5.16.0 — Restore `POST /chat/messages` HTTP allowlist for webhook bots |
| [releases/v5.15.0.md](releases/v5.15.0.md) | Contract 5.15.0 — Discovery blended ranking + slate mix |
| [releases/v5.14.0.md](releases/v5.14.0.md) | Contract 5.14.0 — Embed viewer `liked` on discovery + PublicProfile; remove like-status probe |
| [releases/v11.0.1.md](releases/v11.0.1.md) | Contract 11.0.1 — Live Discovery PaidBoost (no appear lottery / max cap) |
| [releases/v5.13.0.md](releases/v5.13.0.md) | Contract 5.13.0 — Break + paid Discovery Boost (`PaidBoost`, bootstrap costs) |
| [releases/v5.12.0.md](releases/v5.12.0.md) | Contract 5.12.0 — Quiz Battle (`quiz_battle`), Game chat line, catalog spend-quote, match/turn events |
| [releases/v5.11.0.md](releases/v5.11.0.md) | Contract 5.11.0 — LikesMatched, Unmatch, AI Match reminder interval, search max 1M |
| [releases/v5.10.0.md](releases/v5.10.0.md) | Contract 5.10.0 — Display name minimum length (3) on write paths |
| [releases/v5.9.0.md](releases/v5.9.0.md) | Contract 5.9.0 — Discovery likes-today / long-offline global demotion |
| [releases/v5.3.0.md](releases/v5.3.0.md) | Contract 5.3.0 — admin member analytics KPIs expansion |
| [releases/v5.2.0.md](releases/v5.2.0.md) | Contract 5.2.0 — admin forced full re-onboarding (`admin_forced`) |
| [releases/v5.1.1.md](releases/v5.1.1.md) | Contract 5.1.1 — AI Match unlock cooldown + hard geo buckets |
| [releases/v5.1.0.md](releases/v5.1.0.md) | Contract 5.1.0 — Soft-delete chat session (inbox) |
| [releases/v5.0.1.md](releases/v5.0.1.md) | Contract 5.0.1 — WS RPC `platform` (= `X-Platform`) |
| [releases/v5.0.0.md](releases/v5.0.0.md) | Contract 5.0.0 — member product over WebSocket RPC |
| [releases/v4.2.1.md](releases/v4.2.1.md) | Contract 4.2.1 — safe Docker disk hygiene (ops; no API change) |
| [releases/v4.2.0.md](releases/v4.2.0.md) | Contract 4.2.0 — upload limits 25/50 MiB + image compression on store |
| [releases/v4.1.0.md](releases/v4.1.0.md) | Contract 4.1.0 — `has_chat` from daily Redis never-chatted SET |
| [releases/v4.0.0.md](releases/v4.0.0.md) | Contract 4.0.0 — drop member `tags`; slim `own_tags` + onboarding texts |
| [releases/v3.13.0.md](releases/v3.13.0.md) | Contract 3.13.0 — versioned `profile_completed` flag (superseded reward semantics by **11.0.0**) |
| [releases/v3.12.0.md](releases/v3.12.0.md) | Contract 3.12.0 — PublicProfile Desired tags + profile cache invalidation |
| [releases/v3.11.0.md](releases/v3.11.0.md) | Contract 3.11.0 — discovery card tags + profile texts |
| [releases/v3.10.0.md](releases/v3.10.0.md) | Contract 3.10.0 — edit message (body/caption + WS sync) |
| [releases/v3.9.0.md](releases/v3.9.0.md) | Contract 3.9.0 — Discovery Default impression demotion |
| [releases/v3.7.0.md](releases/v3.7.0.md) | Contract 3.7.0 — bootstrap `province`/`city` + forever warm bootstrap/profile caches |
| [releases/v3.6.0.md](releases/v3.6.0.md) | Contract 3.6.0 — AI onboarding `choice_options` multi-select chips |
| [releases/v3.5.0.md](releases/v3.5.0.md) | Contract 3.5.0 — HTTP `presence` on discovery + PublicProfile |
| [releases/v3.4.0.md](releases/v3.4.0.md) | Contract 3.4.0 — viewer `chat_session_id` on discovery + public profile |
| [releases/v4.1.0.md](releases/v4.1.0.md) | Contract 4.1.0 — `has_chat` Redis never-chatted SET |
| [releases/v3.3.0.md](releases/v3.3.0.md) | Contract 3.3.0 — discovery + public profile `has_chat` |
| [releases/v3.2.0.md](releases/v3.2.0.md) | Contract 3.2.0 — bootstrap DM coin costs + LikedYou display name |
| [releases/v3.1.0.md](releases/v3.1.0.md) | Contract 3.1.0 — bootstrap like coin costs |
| [releases/v3.0.0.md](releases/v3.0.0.md) | Contract 3.0.0 — slim Mini App bootstrap (breaking) |
| [releases/v2.31.0.md](releases/v2.31.0.md) | Contract 2.31.0 — bootstrap `likes.received_count` |
| [releases/v2.30.1.md](releases/v2.30.1.md) | Contract 2.30.1 — likes `already_chatting` UX |
| [releases/v2.30.0.md](releases/v2.30.0.md) | Contract 2.30.0 — Member Likes |
| [releases/v2.25.0.md](releases/v2.25.0.md) | Contract 2.25.0 — hardcoded-step `ok` quick reply (باشه) |
| [releases/v2.24.0.md](releases/v2.24.0.md) | Contract 2.24.0 — expose `max_photos` on onboarding status + profile gallery |
| [releases/v2.23.0.md](releases/v2.23.0.md) | Contract 2.23.0 — delete message (soft delete + WS sync) |
| [releases/v2.20.0.md](releases/v2.20.0.md) | Contract 2.20.0 — AI onboarding tag restart (profile screen + Mini App parity) |
| [releases/v2.19.0.md](releases/v2.19.0.md) | Contract 2.19.0 — AI Match active-chat exclusion, chat lock guard, profile API |
| [releases/v2.18.2.md](releases/v2.18.2.md) | Contract 2.18.2 — settings + bootstrap read-cache bugfixes |
| [releases/v2.18.1.md](releases/v2.18.1.md) | Contract 2.18.1 — fast WS fetch (direct socket reply) |
| [releases/v2.18.0.md](releases/v2.18.0.md) | Contract 2.18.0 — WS fetch inbox/messages + bootstrap `realtime` |
| [releases/v2.17.4.md](releases/v2.17.4.md) | Contract 2.17.4 — read API latency + optional `GET /miniapp/bootstrap` |
| [releases/v2.17.2.md](releases/v2.17.2.md) | Contract 2.17.2 — AI Match free-slot policy (first list rank #1 free) |
| [releases/v2.16.2.md](releases/v2.16.2.md) | Contract 2.16.2 — AI onboarding step progression + Web SPA fix |
| [releases/v2.16.1.md](releases/v2.16.1.md) | Contract 2.16.1 — AI onboarding location → static first Self tag (superseded by 2.16.2) |
| [releases/v2.16.0.md](releases/v2.16.0.md) | Contract 2.16.0 checklist — AI Match async list (202 + poll) + Redis cache |
| [releases/v2.14.0.md](releases/v2.14.0.md) | Contract 2.14.0 — Mini App member token + direct Core REST + `X-Platform` |
| [releases/v2.13.0.md](releases/v2.13.0.md) | Contract 2.13.0 checklist — WS-first send, ephemeral WS, local cache merge, REST 202 |
| [releases/v2.12.1.md](releases/v2.12.1.md) | Contract 2.12.1 checklist — chat photo thumbnails + batch media URLs (no integrator change) |
| [releases/v2.12.0.md](releases/v2.12.0.md) | Contract 2.12.0 checklist — chat send hot-path performance (no integrator change) |
| [releases/v2.8.1.md](releases/v2.8.1.md) | Contract 2.8.1 checklist — admin-configurable chat media signed URL expiry |
| [releases/v2.8.0.md](releases/v2.8.0.md) | Contract 2.8.0 checklist — referral deep links + award trigger |
| [releases/v2.7.0.md](releases/v2.7.0.md) | Contract 2.7.0 checklist — AI Match daily reminders + first-list-free |
| [releases/v2.6.0.md](releases/v2.6.0.md) | Contract 2.6.0 checklist — post-onboarding profile photo gallery + `photos[]` on discovery |
| [releases/v2.4.0.md](releases/v2.4.0.md) | Contract 2.4.0 checklist — cancel an abandoned pending coin purchase |
| [releases/v2.3.0.md](releases/v2.3.0.md) | Contract 2.3.0 checklist — optional onboarding photo analysis |
| [releases/v2.2.0.md](releases/v2.2.0.md) | Contract 2.2.0 checklist — coin purchases + dynamic coin plans |
| [releases/v2.0.0.md](releases/v2.0.0.md) | Contract 2.0.0 WS chat migration checklist |

```http
GET /api/integration/contract
```

Returns `{ version, min_supported, realtime_payload_version, release_notes_url, required_actions }` — no auth. `required_actions.plan_purchase` describes the optional plan purchase surface ([§12.1](#121-buying-a-plan-payment-gateway)); `required_actions.profile_photo_management` describes the optional post-onboarding photo gallery surface ([§16 Profile](#profile)); `required_actions.onboarding_tag_restart` describes the optional one-time tag re-onboarding control on the profile screen ([§2.2](#22-tag-onboarding-restart-profile--mini-app)).

Optional header on integration API calls:

```http
X-Contract-Version: 2.8.1
```

Also returned in `GET /api/realtime/config` and bridge token mint (`contract_version`).

**Quick rule:** Webhook-only bots → no change for **2.12.1** (additive photo thumbnails + batch media URLs; see [releases/v2.12.1.md](releases/v2.12.1.md)). Mini Apps using WebSocket for chat UI → **must** follow [§13.1](#131-websocket-payload-v2-mini-app) and [releases/v2.0.0.md](releases/v2.0.0.md). Optional referral deep links → [releases/v2.8.0.md](releases/v2.8.0.md). The **2.8.1** addition makes normal media `media_url` TTL admin-configurable (or disabled with `expires=0`) — see [releases/v2.8.1.md](releases/v2.8.1.md) and [Appendix F](#appendix-f-media-limits). **Contract 7.0.0** replaces coins/wallet with subscription plans — see [§12](#12-plans--purchase) and [releases/v7.0.0.md](releases/v7.0.0.md) (historical coin purchase: [releases/v2.2.0.md](releases/v2.2.0.md) / cancel [releases/v2.4.0.md](releases/v2.4.0.md)). The 2.6.0 addition adds a post-onboarding profile photo gallery (`/profile/photos*`) and an ordered `photos[]` on discovery cards ([§16 Profile](#profile)). The 2.7.0 addition adds daily AI Match reminders (`AiMatchDailyReady`) and a first-list-free policy. The 2.8.0 addition adds per-platform referral share URLs, `member_sync.referral_code` on register, and admin-configurable referral award timing. The **2.20.0** addition adds one-time self-serve tag re-onboarding from the **profile screen** — Mini Apps should mirror the Web SPA UX ([§2.2](#22-tag-onboarding-restart-profile--mini-app), [releases/v2.20.0.md](releases/v2.20.0.md)). All are additive — no required integrator action unless you adopt referral sharing from bots, cache `media_url` with a fixed TTL, or expose tag restart in profile/settings. **7.0.0 is breaking** for any client that sold coins or read `wallet` / `coin_costs`.

---

## 1. Your responsibility

You operate a **standalone service** that:

1. Receives webhooks/events from a messenger (Telegram, Bale, …).
2. Authenticates end users **on your side** (commands, deep links, etc.).
3. Calls **Nahsenas Core** HTTP APIs on behalf of each user.
4. Exposes an **HTTPS webhook** so core can push product events back to you.
5. Delivers messages/notifications to users via the messenger APIs.

Core never talks to Telegram/Bale directly.

---

## 2. Onboarding checklist

Before production:

- [ ] After `PlatformSync` **register**, drive **`AiOnboarding.*`** endpoints until `onboarding_completed` is true (discovery and random match are blocked until then). Send `Accept-Language: fa` (or `en`) on AI onboarding requests for localized replies. Flow: **base data** (`display_name` → `gender` → `birth_date` as `YYYY-MM-DD`; each step skipped when already set via `member_sync`) → location (yes/no confirm) → optional privacy ack → **Self Appearance** chips (`own_tag_ids`) → **Self soft tags** (`self_tags_life_values`) → **Desired Appearance** (`desired_tags_appearance`) → **Desired soft tags** (`desired_tags_preferences`) → **photo** (only when `photo_step_active: true` — multi-photo upload with per-photo face check; optional skip when `photo_skippable`) → match preview (editable estimate + diversified random sample profiles + `match-feedback` on **every** candidate; default 3; `reason` optional; no `match_score`; feedback stored as extract evidence — Desired tags chosen later by AI under caps) → complete immediately; catalog tag extract + profile-text synthesis run in the background. When the photo step is admin-disabled, `match_preview` runs immediately after the last Desired tag block. Tag-collection chat turns use fixed questions and advance on any answer; catalog tags are assigned asynchronously after complete. Full guide: [§2.1](#21-ai-onboarding-required-for-new-members).
- [ ] **Mini App / profile screen:** expose the one-time **tag restart** control on the profile screen per [§2.2](#22-tag-onboarding-restart-profile--mini-app) — always visible, disabled when unavailable, confirm dialog before `POST /api/ai-onboarding/restart`, then route to the onboarding chat UI (reuse §2.1 with `session_kind: tag_restart`; hide photo UI).
- [ ] Receive `platform_secret` and register your `webhook_url` with the core team.
- [ ] Implement `POST {webhook_url}` with TLS; respond **2xx** to acknowledge.
- [ ] Store `event_id` for idempotency (core may retry up to 3 times).
- [ ] Never embed `platform_secret` in mobile/web clients — server-side only.
- [ ] Use a **staging** secret and base URL for integration tests.
- [ ] Read [BUSINESS.md](../business/BUSINESS.md), sections [12–16](#12-plans--purchase), and [Appendices A–H](#appendix-a-domain-enums) (enums, webhooks, recipes).

---

## 2.1 AI Onboarding (required for new members)

After first register (`GET /api/account/me` or any integration-authenticated route), check `onboarding_completed` on the member JSON. When `false`, drive the AI onboarding APIs before discovery, random match, or other gated features.

Discovery (`GET /api/discovery/*`) and random match (`POST /api/random-match/join`) return **422** `matching.onboarding_required` until onboarding is complete.

### Flow overview

```mermaid
sequenceDiagram
  participant U as Messenger user
  participant Y as Your service
  participant C as Nahsenas Core

  U->>Y: /start
  Y->>C: GET /api/account/me
  C-->>Y: onboarding_completed false
  Y->>C: POST /api/ai-onboarding/start
  C-->>Y: AiOnboardingStatus
  loop Until complete
    U->>Y: Reply or photo
    alt conversation_phase is match_preview
      Y->>C: POST /api/ai-onboarding/match-feedback
    else photo step
      Y->>C: POST /api/ai-onboarding/photos
    else chat turn
      Y->>C: POST /api/ai-onboarding/messages
    end
    C-->>Y: AiOnboardingStatus + last_reply
  end
  Y->>C: POST /api/ai-onboarding/complete
  C-->>Y: onboarding_completed true
  Y->>U: Main menu
```

**Phases** (track via `conversation_phase` on status responses):

| Step | Phase examples | Integrator action |
|------|----------------|-------------------|
| 1. Base data | `base_data_display_name`, `base_data_gender`, `base_data_birth_date` | User sends a free-text reply with their display name (**3–64** characters after trim, contract **5.10.0+**), gender (`Male` / `Female` / `Other`), or `birth_date` in `YYYY-MM-DD` (**at least 16 years old**, contract **6.8.0**). Steps already filled by `member_sync` are skipped automatically. |
| 2. Location | `location`, `location_confirm` | User sends city text; on `awaiting_location_confirmation: true`, show `quick_replies` yes/no (hide confirm UI immediately on tap). After confirm, the same response may open a hardcoded ack step (e.g. «بگو باشه») with `quick_replies: ["ok"]` — show a باشه/OK button and `POST /messages` with that label. Otherwise the next step opening arrives in `last_reply` / `pending_replies`. Animate `pending_replies` sequentially; if the turn is empty, poll `GET /status` once. |
| 2.4. Looking for | `looking_for` | Contract **7.1.0+**. Chip UI from `looking_for_options` (single-select); submit `POST /messages` with `{ looking_for }` enum id. Required for onboarding completion. |
| 2.5. Self Appearance | `self_appearance` (`own_tag_appearance`) | When present: chip UI from `appearance_selection`; submit `POST /messages` with `{ own_tag_ids }` (no free text). Gender-filtered groups. |
| 3. Self soft tags | `self_tags_life_values` | One fixed question covering Personality+Habits+Lifestyle+Interests+Values. Advances on any non-empty answer. Catalog extract runs after complete. |
| 4. Desired Appearance | `desired_tags_appearance` | One fixed question about preferred partner look/style. |
| 5. Desired soft tags | `desired_tags_preferences` | One fixed question covering Desired Personality+Habits+Lifestyle+Interests+Values. |
| 6. Photo | `photo` | **Only when `photo_step_active: true`.** User uploads one or more photos via `POST /api/ai-onboarding/photos` (multipart `photos[]`). When the face gate is on, each photo is **soft-detected** and **always stored** (contract **7.3.0**): `rejected[]` stays empty for face misses; the first photo with `face_detected=true` becomes primary; if none have a face, there is **no** primary. Complete requires ≥1 gallery photo (`profile_photo`), not face. Skip is **never** allowed (`photo_skippable` always false). When the admin disabled the face gate, uploads are stored as-is with `face_detected` null. Appearance Self tags are **never** extracted from photos. |
| 7. Match preview | `match_preview` | Backend shows the editable `nearby_match_estimate` (100–2000) **then** returns diversified random sample profiles in `match_preview.candidates` (default **3** via `extraction_config.candidate_count`; no `match_score`; one same-city slot when possible). For each candidate, submit like/dislike via `POST /api/ai-onboarding/match-feedback` — **not** free-text `/messages`. `reason` is optional. Feedback is **stored only** (no immediate Desired tag copy/detach). After completion, both Desired Appearance and Desired soft catalog extracts receive the rated candidates' Self tags + verdicts/reasons as evidence; the LLM chooses tags under caps. The step completes only after **every** shown candidate is rated. When `match_preview.feedback.no_candidates` is true (empty pool), the estimate is still shown in `pending_replies`; the user continues with one free-text `/messages` turn, then onboarding can complete. Runs **after photo** when the photo step is in the session snapshot; otherwise **immediately after** the last Desired tag block. |
| 8. Behavior synthesis | `behavior_synthesis` | **Automatic** backend step — queues catalog tag extract (then profile-text); member is completed in the same turn with **no LLM wait** |
| 9. Complete | `confirm` | `POST /api/ai-onboarding/complete` when `missing_requirements` is empty |

Match preview runs **after** the photo step when `photo_step_active: true` (candidates must have `has_face_in_profile`). When the photo step is absent from the session snapshot (admin-disabled for new sessions), match preview runs **after the last Desired tag block** instead. After match preview, Core marks onboarding complete immediately. Three catalog-select LLM calls then assign active `tag_id`s in the background (`extract_self_soft`, `extract_desired_appearance`, `extract_desired_soft`); both Desired extracts include rich match-preview evidence. Profile texts follow. Tags are adjectival/verbal descriptors, stored canonically in Persian with runtime `translations`. Desired Appearance groups that were not mentioned are omitted. Location is not part of this extract.

The same onboarding flow applies to **all integration platforms** (Bale, Telegram, Rubika, etc.) — there is no per-messenger step gating. Phone OTP registration remains Web-only; messenger members register via `PlatformSync` and then drive the same `AiOnboarding.*` endpoints.

### Endpoints

All routes use integration auth (§4). Send `Accept-Language: fa` or `en` on every call (defaults to `fa`).

| Method | Path | Request | Response |
|--------|------|---------|----------|
| POST | `/api/ai-onboarding/start` | — | `AiOnboardingStatus` |
| POST | `/api/ai-onboarding/restart` | — | `AiOnboardingStatus` — tag-only restart (completed members; one-time self-serve) |
| POST | `/api/ai-onboarding/messages` | `{ "message": "..." }` | `AiOnboardingStatus` (includes `last_reply`) |
| GET | `/api/ai-onboarding/status` | — | `AiOnboardingStatus` |
| POST | `/api/ai-onboarding/complete` | — | `AiOnboardingStatus`; `completed: true` on success |
| POST | `/api/ai-onboarding/match-feedback` | `{ "candidate_id": int, "liked": bool, "reason"?: "..." }` | `AiOnboardingStatus`; updates `match_preview.feedback` only — Desired tags are chosen later by catalog-select LLM using this evidence |
| POST | `/api/ai-onboarding/photos` | multipart: `photos[]` (1..10 images) **or** `photo` (single, legacy); `is_primary` ignored for auto-primary selection | `{ "photos": UserProfilePhoto[], "rejected": [], "status": AiOnboardingStatus }` — soft-accept (contract **7.3.0**): all files stored; first face becomes primary |
| POST | `/api/ai-onboarding/photos/skip` | — | Always `422 onboarding.photo_not_skippable` (contract **7.3.0**) |
| DELETE | `/api/ai-onboarding/photos/{photo}` | — | `{ "status": AiOnboardingStatus }` |
| POST | `/api/ai-onboarding/photos/{photo}/primary` | — | `{ "photo": UserProfilePhoto, "status": AiOnboardingStatus }` |
| POST | `/api/ai-onboarding/photos/skip` | — | `AiOnboardingStatus` with `photo_skipped: true` when skippable |

Routes are throttled (`throttle:ai-onboarding`). On **429**, backoff and retry.

`POST /api/profile/complete-onboarding` is a legacy alias when all gates already pass — prefer the flow above.

AI onboarding complete sets **`onboarding_completed`** only. It does **not** set `profile_completed` and does **not** grant any reward. Optional enrichment badge **`profile_completed`** uses versioned requirements (contract **11.0.0**: v2 checklist; **no** plan-day reward) — see [§16 Profile](#profile) and [releases/v11.0.0.md](releases/v11.0.0.md).

### `AiOnboardingStatus` object

Returned by start, messages, status, and complete; nested under `status` on photo endpoints.

| Field | Type | Notes |
|-------|------|-------|
| `session_id` | integer \| null | Active session id |
| `status` | `AiOnboardingSessionStatus` | `InProgress`, `Completed`, `Abandoned` |
| `onboarding_completed` | boolean | Member-level flag (also on `GET /api/account/me`) |
| `completed` | boolean | `true` after successful complete in this response |
| `conversation_phase` | string \| null | Current step — see phase table above |
| `missing_requirements` | string[] | Machine keys e.g. `city_id`, `self_tags_Personality`, `primary_photo`, `match_feedback`. `behavior_tags` is **not** a completion gate (contract **6.0.0**). |
| `messages` | array | `{ "role": "user"\|"assistant", "content": "..." }` transcript |
| `last_reply` | string \| null | Latest assistant text (messages/complete responses) |
| `pending_location` | object \| null | `{ city_name, province_name, country_name? }` awaiting yes/no |
| `awaiting_location_confirmation` | boolean | Show yes/no quick replies when true |
| `quick_replies` | string[] | `["yes", "no"]` during location confirm; `["ok"]` on hardcoded ack steps configured with `extraction_config.quick_replies` (e.g. post-location «باشه»); empty otherwise |
| `choice_options` | `{ id, label }[]` | Multi-select reply chips during `tag_collection` phases when the step has `extraction_config.choice_options` (admin-editable). Empty by default for Self/Desired free-text blocks. |
| `appearance_selection` | object \| null | Contract **5.29.0+**. When `conversation_phase` is `self_appearance`, chip payload for the current Appearance own-tag group (`group_slug`, `selection_mode`, `min_selections`, `max_selections`, `free_text_allowed: false`, `options: [{ own_tag_id, label }]`). `null` otherwise. Submit via `POST /messages` with `{ own_tag_ids: number[] }` (no free text). |
| `looking_for_options` | object \| null | Contract **7.1.0+**. When `conversation_phase` is `looking_for`, single-select chip payload (`selection_mode: single`, `min_selections`/`max_selections`: 1, `free_text_allowed: false`, `options: [{ id, label }]`). `id` is one of `Marriage` \| `LongTerm` \| `ShortTerm` \| `Casual` \| `Friendship` \| `Undecided`. Submit via `POST /messages` with `{ looking_for: id }`. `null` otherwise. |
| `nearby_match_estimate` | integer \| null | 100–2000; set when the member reaches `match_preview` (after photo when enabled, otherwise after desired tags). Mirrored as `match_preview.estimate`. |
| `photos` | `UserProfilePhoto[]` | Gallery state |
| `self_text` | string \| null | AI blurb on the member (contract 4.0.0+) |
| `desired_text` | string \| null | AI blurb on the member (contract 4.0.0+) |
| `photo_step_active` | boolean | `true` only while `conversation_phase` is `photo` (ask for uploads on this turn). `false` during match_preview and every other phase, and when the photo step is absent from the session snapshot |
| `photo_skippable` | boolean | Always `false` (contract **7.3.0**; admin skip toggle is a no-op) |
| `primary_face_ready` | boolean | `true` when primary gallery photo has a detectable face (or any primary when face gate is off) |
| `photo_skipped` | boolean | `true` after `POST /api/ai-onboarding/photos/skip` |
| `max_photos` | integer | Gallery cap from `ai_onboarding_max_photos` (default 6); same limit enforced on upload |
| `session_kind` | `initial` \| `tag_restart` \| `admin_forced` | `tag_restart` after self-serve restart (hide photo UI); `admin_forced` after admin force (full initial snapshot) |
| `tag_restart_available` | boolean | Self-serve restart still available (`onboarding_completed` and quota unused) |
| `profile_text_synthesis_pending` | boolean | `true` while `self_text` / `desired_text` synthesis is queued but not yet finished |
| `match_preview` | object \| null | `{ estimate, candidates[], feedback }` — see phase 6 above; present once the member reaches match preview (poll `GET /api/ai-onboarding/status` until populated) |
| `tags` | object | `{ "self": Tag[], "desired": Tag[] }` — **onboarding status only** (Self/Desired collection UI). Each tag `{ id, name, localized_name, translations, type }`; `id` is the **static catalog** id (same space as `own_tags[].id`, contract **6.0.0**). Canonical `name` is Persian. Not returned on Profile / PublicProfile / Discovery (contract 4.0.0+) |
| `own_tags` | array | Slim collectable **Self** chips `{ id, name, category, tag_id, source }` (contract **6.5.0+**; includes AI defaults). **`tag_id === id`** (contract **6.0.0**; deprecated alias). `source` is the `tag_user` pivot (`UserOwn`, `AiOnboarding`, …); `null` only on catalog list endpoints. Member catalog is `is_active=true` only. |
| `ai_provider` | string \| null | `openai`, `iranrouter`, `deepseek`, or `log`; **non-production only** |

### `UserProfilePhoto` object

| Field | Type | Notes |
|-------|------|-------|
| `id` | integer | Photo id (for delete/primary routes) |
| `url` | string | Public HTTPS URL |
| `sort_order` | integer | Gallery order |
| `is_primary` | boolean | Primary profile photo |
| `face_detected` | boolean \| null | `true` when the MediaPipe gate accepted the photo; `null` when the face gate was off at upload |
| `analysis_pending` | boolean | Legacy field — with sync MediaPipe, new gated uploads set `face_detected` immediately (`analysis_pending` is effectively `false`). Remains `true` only for legacy rows with `face_detected = null` while the gate setting is on. |

Appearance **Self** tags come from chat `tag_collection` only (not from photos). Onboarding uploads use **synchronous** MediaPipe with **partial reject** (`photos` + `rejected[]`). Post-onboarding gallery/avatar failures return `profile.no_face_detected` and store nothing for that request. When the admin disabled the face gate (`ai_onboarding_photo_analysis_enabled = false`), uploads are stored without detection. Ops: after migrate, run `php artisan profile:backfill-face-detection` with the `face-detector` Compose service healthy. Onboarding match preview excludes candidates with `users.has_face_in_profile = false`.

### Mock AI provider (`NAHSENAS_AI_PROVIDER=log`)

Set `NAHSENAS_AI_PROVIDER=log` in `.env` (default in `.env.example` and Docker) to run the full onboarding flow without external LLM calls. The active provider is echoed as `ai_provider: "log"` on `AiOnboardingStatus` in non-production environments.

| Area | Mock behavior |
|------|----------------|
| Location chat | Tehran/تهران → Iran; `London` → UK; literal `asdf` → invalid city |
| Tag extraction | Deterministic Persian/English labels per tag type |
| Behavior synthesis | Fixed behavior labels; completes inline (no queue worker required) |
| Photo face gate | MediaPipe sidecar (default on). Filename containing `no_face` rejects under the test stub. Skipped entirely when `ai_onboarding_photo_analysis_enabled` is off (photo stored, no face check). |
| Irrelevant answers | Profanity, `asdf`, or `"میخوام بگامت"` → no tags assigned |

Production: `NAHSENAS_AI_PROVIDER=openai` plus valid `OPENAI_API_KEY` (or admin Settings → AI token).

For **IranRouter** (OpenAI-compatible, [docs](https://iranrouter.net/docs)): set `NAHSENAS_AI_PROVIDER=iranrouter`, `IRANROUTER_API_KEY=ir-…`, and optionally `IRANROUTER_MODEL=deepseek-flash`. Or pick the IranRouter preset under Admin → Settings → AI and paste the same key. DeepSeek works the same way with `NAHSENAS_AI_PROVIDER=deepseek` / `DEEPSEEK_API_KEY`.

### Bot UX notes

- Drive a **state machine** from `conversation_phase`, `quick_replies`, `looking_for_options`, `choice_options`, `missing_requirements`, and `photo_step_active`.
- When `looking_for_options` is non-null, hide free-text composer and submit `{ looking_for }` only (mirror `appearance_selection` / `own_tag_ids`).
- Base-data phases (`base_data_*`) expect plain text input: a name (2..64 chars), a gender word, or a `YYYY-MM-DD` date (**at least 16 years old**, contract **6.8.0**). Backend re-asks on invalid input — keep showing `last_reply` to the user.
- Tag-collection phases (`self_tags_life_values`, `desired_tags_appearance`, `desired_tags_preferences`): use `POST /api/ai-onboarding/messages` only. If tag extraction fails, the same block stays active — do not expect `match_preview` until `missing_requirements` no longer lists that block’s tag types.
- For the photo step (`photo_step_active: true`): download messenger files → `POST /api/ai-onboarding/photos` with `photos[]` (preserve order: e.g. Telegram files first, then gallery). Response always includes both `photos` (accepted / persisted) and `rejected[]`. For each `rejected[].index`, delete that messenger copy and prompt retry for those indices only — keep accepted photos. The face check is synchronous. If the admin disabled photo analysis, `rejected[]` is always empty. When `photo_step_active: false`, skip photo routes entirely.
  - **Do not confuse with** `POST /profile/photos` (post-onboarding gallery): there a face failure returns **`422 profile.no_face_detected`** and **nothing** from that request is stored (atomic). Onboarding uses **partial reject** instead.
- **Match preview** (`conversation_phase === match_preview`): render `match_preview.candidates` (PublicProfile cards; **no** `match_score`) and submit like/dislike (optional reason) via `POST /api/ai-onboarding/match-feedback` for **every** candidate — not free-text `/messages`. Do not short-circuit after the first rating. When `match_preview.feedback.no_candidates` is true, only the estimate is shown; accept one free-text `/messages` turn to complete the step. Poll until `match_preview.feedback.completed` is true or `match_feedback` drops out of `missing_requirements`. **Behavior synthesis does not start until match preview completes.**
- **End drain** (`behavior_synthesis` phase) runs server-side only after match preview completes: enqueue catalog tag extract, then **complete immediately**. Profile texts (`self_text` / `desired_text`) are queued after extract finishes (including after `onboarding_completed`). Poll `/ai-onboarding/status` if you wait on `profile_text_synthesis_pending`; do not block enter-app on it. Catalog tags may appear on the profile shortly after complete.
- Minimum collectable tag counts per type are admin-configurable (`ai_onboarding_min_tags_per_type`, default 1).
- Recipe for Telegram-style bots: [Appendix G — AI onboarding](#ai-onboarding-for-bots).
- **Tag restart (completed members):** profile-screen UX for Mini Apps — [§2.2](#22-tag-onboarding-restart-profile--mini-app) and [Appendix G — Mini App tag restart](#mini-app--tag-onboarding-restart-profile-screen).

---

## 2.2 Tag onboarding restart (profile / Mini App)

**Contract 2.20.0** · Optional · Discover via `GET /api/integration/contract` → `required_actions.onboarding_tag_restart`

After initial onboarding, a member may redo **tag collection only** once (free, self-serve). Base profile fields and photos are kept; onboarding-derived tags are cleared; the photo step is omitted even when globally enabled; match preview feedback still runs.

The **Web SPA** and **Mini Apps** should implement the **same profile-screen UX** (reference implementation: profile page with always-visible control, disabled states, confirm dialog, then onboarding chat).

### Data sources

| Field | Type | Where |
|-------|------|-------|
| `onboarding_tag_restart_available` | boolean | `GET /api/account/me`, `GET /api/profile` |
| `onboarding_tag_restart_used_at` | ISO8601 \| null | Same — set when self-serve quota is consumed |
| `session_kind` | `initial` \| `tag_restart` \| `admin_forced` | `AiOnboardingStatus` (`GET /status`, restart response, message turns) |

`onboarding_tag_restart_available === true` when **`onboarding_completed`** is true **and** `onboarding_tag_restart_used_at` is null.

### Recommended profile UI (Mini App parity)

1. **Placement:** profile screen (same section as bio/location/settings links — not buried in admin-only menus).
2. **Always show** the control — do not hide it when the member cannot use it.
3. **Enabled** only when `onboarding_tag_restart_available === true`.
4. **Disabled** otherwise — show a one-line reason:

| Condition | UX |
|-----------|-----|
| `onboarding_completed === false` and `onboarding_tag_restart_used_at === null` | Disabled — initial onboarding not finished yet |
| `onboarding_completed === true` and `onboarding_tag_restart_used_at !== null` | Disabled — one-time quota already used; direct to support if they need another restart |
| `onboarding_completed === false` and `onboarding_tag_restart_used_at !== null` | Disabled — tag restart already in progress; offer navigation to the **onboarding chat screen** instead of calling restart again |

5. **Confirm dialog** (enabled tap only): warn that self-serve restart is **one-time only**; existing onboarding tags will be cleared; profile photo and basic info (name, location, etc.) will **not** change.
6. **On confirm:**
   - `POST /api/ai-onboarding/restart` with member auth + `Accept-Language: fa` or `en`
   - Refresh member/profile state (`GET /account/me`, `GET /profile`, or re-fetch bootstrap)
   - Navigate to the **onboarding chat screen** — reuse the same UI as [§2.1](#21-ai-onboarding-required-for-new-members)
7. **Do not** call `POST /api/ai-onboarding/start` after restart — the restart response returns an `InProgress` session with `session_kind: tag_restart`. Resume with `GET /status` and the normal message / match-feedback loop.
8. When `session_kind === "tag_restart"`: **hide all photo upload UI**; `photo_step_active` is false and photo routes return `onboarding.photo_not_active`.
9. While restart is in progress, `onboarding_completed` is false — keep discovery, random match, and other gated features blocked until `POST /api/ai-onboarding/complete`.
10. After complete, return to the main app and refresh profile so updated tags render.

### Flow

```mermaid
sequenceDiagram
  participant U as Member
  participant M as Mini App
  participant C as Core

  U->>M: Open profile
  M->>C: GET /profile (or /miniapp/bootstrap)
  C-->>M: onboarding_tag_restart_available true
  U->>M: Tap restart → confirm
  M->>C: POST /ai-onboarding/restart
  C-->>M: AiOnboardingStatus session_kind=tag_restart
  M->>M: Navigate to onboarding chat
  loop Self/Desired tags + match preview
    alt match_preview
      M->>C: POST /ai-onboarding/match-feedback
    else chat turn
      M->>C: POST /ai-onboarding/messages
    end
    C-->>M: AiOnboardingStatus
  end
  M->>C: POST /ai-onboarding/complete
  C-->>M: onboarding_completed true
  M->>U: Main app
```

### Resume after app reload

If the member closes the Mini App mid-restart (`onboarding_completed === false`, `onboarding_tag_restart_used_at` set):

- Route them to onboarding on next launch (same as incomplete initial onboarding).
- Call `GET /api/ai-onboarding/status` — if `status === InProgress`, resume without `start` or `restart`.
- Keep photo UI hidden while `session_kind === tag_restart`.

### Errors

| Code | When |
|------|------|
| `onboarding.tag_restart_not_available` | Quota already used (stale UI or race) |
| `onboarding.tag_restart_not_completed` | Initial onboarding not finished |
| `onboarding.photo_not_active` | Photo upload/skip during `tag_restart` session |

Support can restore self-serve quota via admin (`POST /api/admin/members/{user}/allow-onboarding-tag-restart`) — outside Mini App scope.

Recipe: [Appendix G — Mini App tag restart](#mini-app--tag-onboarding-restart-profile-screen) · Release notes: [releases/v2.20.0.md](releases/v2.20.0.md)

---

## 2.3 Admin forced full re-onboarding

**Contract 5.2.0** · Admin-only · Mini App must branch on `session_kind: admin_forced`

Operators can force a completed member through a **full** onboarding pass again (same step snapshot as initial — including photo when enabled).

| | |
|---|---|
| Trigger | `POST /api/admin/members/{user}/force-reonboarding` with required `reason` |
| Session | `session_kind: admin_forced`, `status: InProgress` |
| Tags | All `tag_user` rows cleared **except** `source=UserOwn` |
| Texts | `self_text` / `desired_text` set to `null` (re-synthesized at last stage) |
| Preserved | Photos, chats, discovery, subscription, base profile, own-tags catalog |
| Quota | Does **not** set `onboarding_tag_restart_used_at` |

### Mini App behavior

1. Treat like **initial** — allow base data / photo when active; do **not** apply `tag_restart` photo-hide rules.
2. Show the FA forced-re-onboarding notice once when `session_kind === "admin_forced"`.
3. Do **not** render existing gallery photos as chat bubbles; only newly selected / session uploads. Uploads **append** (`existingCount` still counts toward `max_photos`).
4. Resume with `GET /status` — do not call `POST /start` when already `InProgress`.
5. After `POST /complete`, hard-reload into the main shell (same as initial).

### Errors

| Code | When |
|------|------|
| `onboarding.forced_reonboarding_not_completed` | Member has not finished initial onboarding |
| Validation `reason` | Missing / empty reason on admin call |

Release notes: [releases/v5.2.0.md](releases/v5.2.0.md)

---

## 3. Concepts

| Term | Meaning |
|------|---------|
| `external_user_id` | Stable user id in **your** messenger (chat id, user id string). |
| Acting user | Every core API call is on behalf of one member — sent in headers. |
| Register | First time core sees `(platform, external_user_id)` → creates `users` + `user_platforms`. |
| Sync | Later visits update **only** the platform row (+ `active_platform`). |
| `profile_snapshot` | Known fields that may map to core DB (name, gender, …). |
| `metadata` | Free-form JSON for fields **not** in core schema (usernames, locale, raw ids). |
| `active_platform` | Last platform the member used; drives **chat** webhook routing. |

### Member JSON (`GET /api/account/me`)

| Field | Type | Notes |
|-------|------|-------|
| `id` | integer | Core user id — store after first register |
| `display_name` | string \| null | |
| `gender` | `Gender` \| null | See [Appendix A](#appendix-a-domain-enums) |
| `birth_date` | date string \| null | `YYYY-MM-DD` |
| `province_id`, `city_id` | integer \| null | |
| `bio` | string \| null | |
| `avatar_path` | string \| null | |
| `verification_status` | `VerificationStatus` | |
| `active_platform` | `Platform` \| null | |
| `referral_code` | string | |
| `onboarding_completed` | boolean | |
| `onboarding_tag_restart_used_at` | datetime \| null | When the member consumed their one-time self-serve tag restart (`null` if never) |
| `onboarding_tag_restart_available` | boolean | `true` when `onboarding_completed` and quota unused — drive profile restart UI ([§2.2](#22-tag-onboarding-restart-profile--mini-app)) |
| `profile_completed` | boolean | Optional enrichment badge; meets current `nahsenas.profile_completion` requirements (contract **11.0.0**: v2 bio + height + all more_info + Self tag per type + primary photo). Not required for Discovery. |
| `profile_completion_version` | int \| null | Last version that stamped the badge (null until first versioned complete). No reward. |
| `is_admin` | boolean | Always `false` for normal members |
| `is_beta` | boolean | `true` when the member is on the admin beta list (feature/game bypass + privileged full re-onboarding) |
| `platforms[]` | array | `platform`, `linked_at` per linked messenger |

Enum values: [Appendix A](#appendix-a-domain-enums). For richer profile shape (`photos`, `tags`, nested location), use `GET /api/profile` — [§16 Profile](#profile).

**Mini App member token (direct Core REST — contract 2.14.0):** integration backends mint a **full Sanctum member token** for messenger users — same lifecycle as Web OTP (`api` name, no expiry, re-mint does not revoke prior tokens). Mini Apps call Core member APIs directly; see [§3.1](#31-mini-app-member-token-direct-core-rest).

Web members use phone OTP and receive long-lived bearer tokens for the Web SPA.

### 3.1 Mini App member token (direct Core REST)

**Recommended** for lower Mini App latency — removes the REST proxy hop through your integration service. **Never expose `platform_secret` in the Mini App client.**

**Mint (server-to-server only):**

```http
POST /api/account/member-token
Authorization: Bearer {platform_secret}
X-Acting-External-User-Id: {external_user_id}
Accept: application/json
```

Optional: `member_sync` in JSON body (same rules as §4).

**Response 200** (`AccountLoginResource`):

```json
{
  "token": "42|…",
  "member": { "id": 15, "platforms": […], … }
}
```

| Rule | Detail |
|------|--------|
| Who can mint | Integration secret only — `403` `auth.integration_required` for Sanctum callers |
| Token scope | Full member API (same as Web OTP) + Reverb (`GET /api/realtime/config`, `POST /api/broadcasting/auth`) |
| Client header | Mini App sends `X-Platform: Telegram` (or `Bale`, `Rubika`) on every member request — see [§4.1](#41-x-platform-header-mini-app-clients) |
| Re-mint | Does **not** revoke prior `api` tokens (Web parity) |

**Mini App flow:** validate messenger identity on your backend → mint member token → return `{ token }` to the Mini App over HTTPS → call Core with `Authorization: Bearer {token}` + `X-Platform` → optionally use the same token for Laravel Echo (no separate bridge mint required).

**Proxy auth (§4) remains supported** for gradual migration.

### 3.2 Mini App bootstrap (contract 7.0.0)

**Optional** aggregate endpoint for Mini App cold start. Contract **3.2.0+** returns a **slim** payload (home / badges / gate only). Contract **3.7.0** adds nested location on slim `profile`. **Contract 7.0.0** replaces `wallet` / `coin_costs` with `subscription` / `entitlements` / `remaining_quotas` (overlaid live on every serve). Full account, full profile (photos/tags/edit fields), match status, verification, and incoming requests remain on their individual routes.

```http
GET /api/miniapp/bootstrap
Authorization: Bearer {member_token}
X-Platform: Telegram
Accept: application/json
```

**Response 200** — single JSON object with keys: `profile` (slim + location + `break_enabled` / `boost_expires_at` from **5.13.0**), `subscription`, `scheduled`, `entitlements`, `remaining_quotas` (**7.0.0**), `likes.received_count`, `profile_views.received_count` (**6.9.0**), `realtime` (same shape as `GET /api/realtime/config`).

```json
{
  "subscription": {
    "plan": { "id": 1, "code": "free", "name": "Free", "is_free_tier": true, "sort_order": 0 },
    "starts_at": null,
    "ends_at": null,
    "source": null,
    "status": null,
    "duration": null
  },
  "scheduled": null,
  "entitlements": {},
  "remaining_quotas": {
    "discovery_profiles": 50,
    "like_send": 10
  }
}
```

Paid members have `starts_at` / `ends_at` / `source` (`purchase` \| `admin` \| `reward`). `scheduled` is set when a downgrade is queued until current `ends_at`. `remaining_quotas` values are integers, or `null` for unlimited/binary features.

**Slim `profile` fields:** `id`, `display_name`, `gender`, `avatar_path`, **`photos[]`** (ordered `UserProfilePhotoResource`: `id`, `url`, `sort_order`, `is_primary`, `face_detected`, `analysis_pending` — contract **5.0.0**), `onboarding_completed`, `profile_completed`, `profile_completion_version`, `verification_status`, `province`, `city` (nullable nested location objects; same shape as `GET /profile` province/city), **`break_enabled`**, **`boost_expires_at`** (nullable ISO datetime when an active Discovery Boost exists — contract **5.13.0**). Prefer `photos[]` over `avatar_path` when present.

**Not included (use dedicated routes):** top-level `account`, `incoming_chat_requests`, `random_match_status`, `verification`, `tags`, `own_tags`, `bio`, `height`, `birth_date`, tag-restart fields. Load `GET /profile` (or WS RPC) for edit / tag-restart; `GET /profile/{id}` for view; `GET /account/me` for member summary; `GET /chat-requests/incoming` for pending requests; `GET /random-match/status` for queue; `GET /verification/status` for full verification blob; `GET /plans` / `GET /plans/me` for catalog vs snapshot. Gallery **upload** remains `POST /profile/photos` (multipart HTTP).

| Expectation | Detail |
|-------------|--------|
| Latency | One round-trip; forever per-user Redis cache (`miniapp:bootstrap:{userId}`) with warm-on-write; `subscription` / `entitlements` / `remaining_quotas` always overlaid live from the plan gate |
| Location | `profile.province` / `profile.city` sourced from forever-warmed `profile:own` — enough for near-me filters without a deferred `GET /profile` |
| Plan quotas | Same snapshot as `GET /plans/me`. Likes / like unlock / profile-view unlock / DM / boost / discovery volume consume quotas — open the plans screen on `plan.quota_exceeded` (429) or `plan.access_denied` (403) |
| Discovery Boost | `POST /discovery/boost` consumes `discovery_boost_days`; profile carries live `break_enabled` / `boost_expires_at` (contract **5.13.0**) |
| Likes count | `likes.received_count` = items visible on `GET /likes/received` (same as `meta.received_visible_count`; excludes blocked + unlocked likes already in a DirectChat); `0` when likes feature is off (never `503`) |
| Profile views count | `profile_views.received_count` = items visible on `GET /profile-views/received` (same visibility rules; excludes blocked + unlocked views already in a DirectChat); `0` when `profile_views` feature is off (never `503`) (contract **6.9.0**) |
| Realtime | Host/key/port/events/commands are env-static; only `user_channel` is per-user |
| WS slices | `profile`, `subscription`, `entitlements`, `remaining_quotas`, `likes`, `profile_views`, `realtime` |
| Historical | Clients on contract 2.x–6.x `wallet` / `coin_costs.*` **must** update for **7.0.0** |

**Latency note:** even with &lt;100ms per Core endpoint, client e2e bootstrap from Iran may remain ~300–800ms with 7+ parallel calls due to RTT. Adopting this endpoint is the Core-side prerequisite for sub-150ms bootstrap e2e.

### Mini App realtime bridge token

Mini Apps may connect **directly to core Reverb** using a **scoped short-lived token** minted by your integration backend. **Never expose `platform_secret` in the Mini App client.**

**Mint (server-to-server only):**

```http
POST /api/realtime/token
Authorization: Bearer {platform_secret}
X-Acting-External-User-Id: {external_user_id}
Accept: application/json
```

Optional: `member_sync` in JSON body (same rules as §4).

**Response 200:**

```json
{
  "token": "42|…",
  "token_type": "Bearer",
  "expires_at": null,
  "realtime": {
    "broadcaster": "reverb",
    "key": "…",
    "host": "…",
    "port": 8080,
    "scheme": "https",
    "auth_endpoint": "https://api.example.com/api/broadcasting/auth",
    "user_channel": "user.15",
    "session_channel_prefix": "private-session.",
    "events": ["MemberNotificationReceived", "ChatMessageReceived", "…"],
    "client_commands": ["client-mark-read", "client-set-reaction", "…"]
  }
}
```

| Rule | Detail |
|------|--------|
| Who can mint | Integration secret only — `403` `auth.integration_required` for Sanctum callers |
| Token scope | Realtime only: `GET /api/realtime/config`, `POST /api/broadcasting/auth`, Reverb subscribe + client whispers |
| REST member APIs | **Denied** with bridge token (`403` `auth.insufficient_token_scope` on allowlisted HTTP, or **410** `http.member_retired` for retired product routes). Use **WS `client-member-rpc`** (contract **5.0.0**) for member product; §3.1 member token only if you still need HTTP allowlist surfaces |
| TTL | **None** (contract **5.0.0**) — `expires_at` is always `null`. Remint revokes prior bridge tokens. Admin `realtime_bridge_token_ttl_hours` is ignored |
| Rotation | Re-mint deletes prior `realtime-bridge` tokens for that member |

**Mini App flow:** validate messenger identity on your backend (e.g. Telegram `initData`) → mint bridge token → return `{ token, realtime }` to the Mini App over HTTPS → initialize Laravel Echo with `Authorization: Bearer {token}` on `/api/broadcasting/auth` → subscribe to `private-{user_channel}` and `private-session.{sessionId}`.

See [Appendix G — Mini App realtime](#mini-app-realtime-bridge-token-recipe).

---

## 4. Inbound authentication (you → core)

### Required headers

```http
Authorization: Bearer {platform_secret}
X-Acting-External-User-Id: {external_user_id}
Accept: application/json
```

Optional: `X-Acting-User-Id: {core_user_id}` if you already stored the internal id and the user is **already linked** to your platform. If the internal id exists but has no `user_platforms` row for your platform, core returns **500** — use `X-Acting-External-User-Id` for normal bot flows.

Reserved: `X-Contract-Version: 2.3.0` — optional; core logs mismatch; see [CONTRACT.md](CONTRACT.md).

### 4.1 `X-Platform` header (Mini App clients)

When a Mini App calls Core with a **Sanctum member token** (from §3.1 or Web OTP), send the active messenger platform on every **allowlisted member HTTP** request:

```http
Authorization: Bearer {member_token}
X-Platform: telegram
Accept: application/json
```

| Rule | Detail |
|------|--------|
| Web SPA | **Omit** header — Core defaults to `Web` |
| Mini App | **Required** — case-insensitive: `telegram`, `bale`, `rubika`, or `web` |
| Integration proxy (§4 secret) | **Omit** — platform implied by `platform_secret` |
| Validation | Non-`Web` values require a linked `user_platforms` row — else `422` `account.platform_not_linked` |
| Effect | Core updates `active_platform` (webhooks, referral share URLs, payment context) |

Invalid value → `422` `account.invalid_platform`.

#### WebSocket equivalent (contract 5.0.1)

Member product over WS uses whisper `client-member-rpc`. Send the same platform identity as field **`platform`** on **every** RPC (not as an HTTP header):

```json
{
  "request_id": "…",
  "method": "GET",
  "path": "plans/me",
  "params": {},
  "platform": "telegram"
}
```

| Rule | Detail |
|------|--------|
| Mini App | **Must** send `platform` (`telegram` / `bale` / `rubika`) on every `client-member-rpc` |
| Web SPA | **Omit** — defaults `active_platform` to `Web` |
| Semantics | Identical to `X-Platform` (link check + `active_platform` update) |
| Errors | `.MemberRpcFailed` with `account.invalid_platform` / `account.platform_not_linked` |

See [releases/v5.0.1.md](releases/v5.0.1.md). Bootstrap slices and chat whispers do not take `platform`.

#### Replay guard on mutating RPC (contract 5.18.0)

A WS frame can reach Core more than once (reconnect replay, proxy retransmit). For `POST` / `PUT` / `PATCH` / `DELETE`, Core claims each `request_id` per member before invoking, so the action runs exactly once.

| Situation | Core behaviour |
|-----------|----------------|
| First frame for a `request_id` | Invoked normally; the response frame is recorded for **5 minutes** |
| Replay after the response was produced | Not invoked again — the recorded `.MemberRpcSucceeded` / `.MemberRpcFailed` frame is re-sent verbatim |
| Replay while the original is still running | Dropped silently; the original response still arrives |
| `GET` / `HEAD` | Not guarded (idempotent by definition) |

| Client rule | Detail |
|-------------|--------|
| **Must** | Generate a **fresh** `request_id` for every new attempt |
| **Must not** | Reuse a `request_id` for a different payload — you will receive the stored response of the first call |
| Optional | Reuse the same `request_id` when re-whispering the *same* attempt after a lost response, to settle without a duplicate write |

See [releases/v5.18.0.md](releases/v5.18.0.md).

### Optional body: `member_sync`

`member_sync` is read from the JSON body on **any** HTTP method (including GET). Prefer POST/PUT with a body for clarity in your client code. Field validation: [Appendix D](#appendix-d-member_sync-validation).

Send on register and whenever messenger profile data changes:

```json
{
  "member_sync": {
    "profile_snapshot": {
      "display_name": "Ali",
      "gender": "Male",
      "birth_date": "1995-03-01",
      "bio": null,
      "avatar_ref": "https://cdn.example/photo.jpg"
    },
    "metadata": {
      "telegram_username": "@ali",
      "language_code": "fa"
    }
  }
}
```

Rules:

- `profile_snapshot` — only documented keys (see §8).
- `metadata` — any keys; core stores but does not return them in member profile APIs (v1).

### Errors

See [Appendix E](#appendix-e-error-catalog) for full shapes. Summary:

| HTTP | Meaning |
|------|---------|
| 401 | Missing/invalid secret or missing acting user header (`code`: `auth.unauthenticated`) |
| 403 | Suspended/banned account (`account.suspended` / `account.banned`) **or** plan does not include the feature (`plan.access_denied`) |
| 429 | Plan quota used up (`plan.quota_exceeded`; `params.feature`, `limit`, `used`, `remaining`) |
| 422 | Validation (`errors` map) or business rule (`code` + `message`; see [Appendix E](#appendix-e-error-catalog)) |
| 500 | `X-Acting-User-Id` without platform link (integrator bug) |

### Dedicated sync route

```http
PUT /api/account/platform-sync
Authorization: Bearer {platform_secret}
Content-Type: application/json

{
  "external_user_id": "123456789",
  "member_sync": { ... }
}
```

Returns member JSON. Same register/sync semantics as member routes with integration auth.

---

## 5. Flow A — First interaction (register)

```mermaid
sequenceDiagram
  participant U as Messenger user
  participant Y as Your service
  participant C as Nahsenas Core

  U->>Y: /start or first message
  Y->>Y: Determine external_user_id
  Y->>C: GET /api/account/me (or any member route)
  Note over Y,C: secret + X-Acting-External-User-Id + optional member_sync
  C->>C: Create users + user_platforms
  C-->>Y: 200 member JSON (id, platforms, ...)
  Y->>U: Show menu via messenger API
```

You may call **any** protected member route as the first call — middleware registers automatically.

---

## 6. Flow B — Return visit (sync)

```mermaid
sequenceDiagram
  participant Y as Your service
  participant C as Nahsenas Core

  Y->>C: API call + member_sync (updated name, metadata)
  C->>C: Update user_platforms only
  C->>C: active_platform = your Platform
  C-->>Y: 200
```

Core **does not** overwrite `users.display_name` (etc.) if already set elsewhere.

---

## 7. Flow C — Product API calls

Use the **same member routes** as the Web SPA (base path `/api`, see [swagger.yaml](../openapi/swagger.yaml) for full schemas).

Always send integration headers on protected routes. JSON bodies and responses match Web clients.

| Topic | Section |
|-------|---------|
| Plans, catalog, purchase | [§12 Plans & purchase](#12-plans--purchase) |
| Send / poll / receive chat messages | [§13 Chat messaging](#13-chat-messaging-contract) |
| Random match queue | [§14 Random match](#14-random-match-queue) |
| Direct chat requests | [§15 Direct requests](#15-direct-chat-requests) |
| Direct chat (instant message) | [§15.1 Direct chat](#151-direct-chat-instant-message) |
| Every member endpoint | [§16 API catalog](#16-complete-member-api-catalog) |

---

## 8. `profile_snapshot` field map

| Snapshot key | Stored in |
|--------------|-----------|
| `display_name` | `user_platforms.platform_display_name`; merged to `users.display_name` on **register** only if null |
| `gender` | `profile_snapshot` JSON; merged to `users.gender` on register if null |
| `birth_date` | snapshot + `users.birth_date` on register if null |
| `bio` | snapshot + `users.bio` on register if null |
| `avatar_ref` | `platform_avatar_ref` + `users.avatar_path` on register if null |

Do **not** duplicate snapshot keys inside `metadata`.

---

## 9. Flow D — Outbound webhooks (core → you)

Core **queues** delivery after the triggering API request commits:

| Path | Queue | Purpose |
|------|-------|---------|
| **Hot (chat WS)** | `core_realtime_broadcast` | `PublishChatMessageRealtimeJob` → immediate Reverb publish |
| **Cold (side effects)** | `core_chat_cold_side_effects` | Inbox WS, notifications, webhook enqueue |
| **Webhook HTTP** | `core_integration_webhook_dispatch` | POST to your URL |

Failed webhook POSTs retry up to **3** attempts (backoff 10s / 60s / 300s) with the **same** `event_id`.

**Send semantics (contract 2.13.0 / 5.16.0):** `POST /api/chat/messages` returns **202 Accepted** with `{ client_message_id, session_id, status: "accepted" }` only. Ephemeral WS broadcast is synchronous. **WS whisper** persists inline in the Reverb handler (`.ChatMessagePersisted` + inbox/webhook in the same process). **REST** enqueues `PersistChatMessageJob` on `core_chat_cold_side_effects`. Webhooks still fire after persist. See [§13](#13-chat-messaging-contract) and [releases/v2.13.0.md](releases/v2.13.0.md).

**Contract 5.16.0:** `POST /api/chat/messages` is back on the **HTTP allowlist** for webhook bots / integrators (any member auth). Delivery matches Mini App whisper: session WS + partner `active_platform` webhook after persist. **Mini Apps must not use REST send** — use whisper `client-send-message` (and `client-member-rpc` for other product). `GET /chat/messages` and other chat product routes remain **410** on HTTP.

**Performance (contract 2.12.0, still relevant):** session/block checks use Redis read-through when warm. WebSocket events publish with **immediate broadcast** where configured. Webhooks and inbox WS refresh run on the cold queue — they may arrive **after** ephemeral WS.

**Mini Apps (required):** WebSocket for **all** member product (`client-send-message`, `client-member-rpc`, bootstrap slices). **Webhook-only bots:** `POST /api/chat/messages` + inbound webhooks.

The **Web SPA** uses the same Reverb channels as Mini Apps (full Sanctum token instead of bridge token).

```http
POST {your_webhook_url}
Content-Type: application/json
```

### Envelope (all events)

Every webhook POST uses this top-level shape:

| Field | Type | Description |
|-------|------|-------------|
| `event_id` | UUID string | Unique per delivery; store for idempotency |
| `event_type` | string | See catalog below |
| `platform` | `Bale` \| `Telegram` \| `Rubika` | Which integration URL received this POST (`Web` never receives messenger webhooks) |
| `external_user_id` | string | Recipient’s id on **that** platform |
| `occurred_at` | ISO 8601 | Server timestamp |
| `data` | object | Event-specific payload — see [Appendix B](#appendix-b-webhook-catalog) |

Example:

```json
{
  "event_id": "550e8400-e29b-41d4-a716-446655440000",
  "event_type": "ChatMessageReceived",
  "platform": "Telegram",
  "external_user_id": "123456789",
  "occurred_at": "2026-06-03T12:00:00+00:00",
  "data": {
    "message_id": 42,
    "session_id": 7,
    "content_type": "Text",
    "body": "Hello",
    "media_ref": null,
    "media_kind": null,
    "media_url": null,
    "system_event": null,
    "sender_id": 15,
    "sender_display_name": null,
    "created_at": "2026-06-03T12:00:00+00:00",
    "product_line": "RandomMatch"
  }
}
```

When `content_type` is `Media`, `data` also includes `media_kind` (`Image`, `Voice`, `Video`, `Document`) and a signed `media_url` (HTTPS, time-limited). Use `media_url` to deliver via messenger send-by-URL APIs (`sendPhoto`, `sendVoice`, `sendVideo`, `sendDocument`). Do **not** use platform-native `copyMessage` for Nahsenas chat — it cannot cross platforms.

### Delivery contract

- Core POSTs **plain JSON** with no HMAC or signature — verify delivery via network trust (TLS, optional IP allowlist on your side).
- Default HTTP timeout **15s** (`NAHSENAS_INTEGRATION_WEBHOOK_TIMEOUT` on core).
- Fan-out to multiple messenger links uses a **distinct `event_id` per platform POST**; retry jobs reuse the **same** `event_id` as the failed attempt.
- Ops detail: [Appendix H](#appendix-h-environment-and-ops).

### Your response

- **2xx** — success; core stops retrying for that `event_id`.
- **4xx/5xx** or timeout — core retries on `core_integration_webhook_dispatch` (same `event_id`). Chat **send** still returns **201** immediately; delivery status is not included in the response body (poll messages or rely on webhook ack).

### Event catalog (summary)

Full per-event schemas, examples, and follow-up APIs: [Appendix B](#appendix-b-webhook-catalog).

| event_type | Emitted v1? | Fan-out | Notes |
|------------|-------------|---------|-------|
| `ChatMessageReceived` | yes | Active platform only | No `reply_to` in webhook — poll messages if needed |
| `MatchFound` | yes | All messenger links | Then system `ChatMessageReceived` on recipient active platform |
| `ChatRequestReceived` | yes | All messenger links (recipient) | `request_id` = `chat_sessions.id` |
| `ChatRequestUpdated` | yes | All messenger links (**initiator only**) | `Accepted`, `Rejected`, `Cancelled`, `Expired`; includes `chat_session_id` on accept |
| `AnonymousMessageReceived` | yes | All messenger links | Use [Appendix G](#appendix-g-feature-integration-recipes) anonymous-link APIs |
| `ProfileRevealed` | yes | All messenger links (partner) | |
| `ReferralQualified` | yes | All messenger links (referrer) | Progress only (10.0.0) |
| `ReferralMilestoneReached` | yes | All messenger links (referrer) | Plan activated (10.0.0) |
| `AiMatchDailyReady` | yes | All messenger links | AI Match list reminder (interval: `ai_match_reminder_interval_days`, default 3 Tehran days); `data.period_id`, `list_size`, `first_period_free`, `preview` |
| `OnboardingIncompleteReminder` | yes | All messenger links | Incomplete onboarding Mini App nudge; `data.body`, `button_text`, `reminder_index`, `max_repeats`, `preview` |
| `LikedYou` | yes | All messenger links | One-way like only; `data.like_id`, `from_user_id`, `from_display_name` (3.2.0), `preview` |
| `LikesMatched` | yes | All messenger links | Mutual like (second like) to the receiver only (5.11.0); `data.like_id`, `from_user_id`, `from_display_name`, `chat_session_id`, `preview` — not emitted with `LikedYou` |
| `ProfileViewed` | yes | All messenger links | First profile view of the pair only (6.9.0); `data.profile_view_id`, `from_user_id`, anonymous `preview` — no display name in push |
| `AdminMessage` | yes | Active platform only | Admin custom text (+ optional image/video URL); does not bump activity |
| `AdminLoginOtp` | yes | Exact login platform link | Admin panel OTP (`data.code`, `data.expires_at`); contract **6.1.0** |
| `WalletBalanceChanged` | **no** | — | Retired in **7.0.0** — poll `GET /api/plans/me` |
| `DiscoveryListRefreshed` | **no** | — | Poll `GET /api/discovery/meta` and list |

**Notes:**

- `ChatMessageReceived` is **not** sent to messenger webhooks when `active_platform` is `Web` (in-app `member_notifications` only).
- `content_type`: `Text`, `Media`, or `System`. For `System`, read `system_event` — see [Appendix C](#appendix-c-system_event-strings).
- Webhook `data` for chat messages does **not** include `reply_to_message_id` or `reply_to`; use `GET /api/chat/messages` for reply UI.

---

## 10. Flow E — Cross-platform chat

- User **A** uses your Bale integration to send a message.
- Partner **B** has `active_platform = Telegram`.
- Core sends **only** the Telegram integration webhook for B’s `external_user_id`.
- Your Bale service does not receive B’s chat line until B interacts via Bale again.

---

## 11. Flow F — Multi-platform members

One `users.id` may have both Bale and Telegram links.

- You only update **your** `user_platforms` row in `member_sync`.
- Non-chat events (e.g. `MatchFound`) are sent to **every** messenger webhook linked to that user.
- Linking another platform from Web uses `Account.LinkPlatform` (Sanctum) — not your service.

---

## 12. Plans & purchase

### Concepts

- There is **no coin wallet**. Access is a single **account-wide subscription plan**.
- **Free** = no active paid subscription. Admin edits the Free-tier entitlement template (`is_free_tier`). Free is **not** a purchasable SKU.
- Seed catalog: Free / Pro / Plus / Ultra (names are admin-dynamic).
- Purchase durations: `1_month` / `6_months` / `1_year` with **IRR prices** and optional discount per price.
- One active plan; **upgrade is immediate** (remainder discarded); **downgrade is scheduled** until current `ends_at`.
- Manual renew; no recurring billing; no product trial.
- Quota errors: `plan.quota_exceeded` (429) and `plan.access_denied` (403) — open the plans screen.
- Lifecycle / referral / quiz rewards grant **N days** of a configurable reward plan, not coins.
- Out-of-matrix features (AI Match, Random Match, Reveal, Chat Request, Anonymous Link, …) are **free** (FeatureGate only).
- **Member Search is removed.** Discovery filters stay free.
- **Purchase** is through a payment gateway (BluePay). All money/plan logic stays in core; you only list plans, initiate, redirect, and poll status. See [§12.1](#121-buying-a-plan-payment-gateway).

Removed `/wallet/*` routes return **404**. Historical coin purchase (contracts 2.2.0–6.x) is documented in [releases/v2.2.0.md](releases/v2.2.0.md) / [releases/v2.4.0.md](releases/v2.4.0.md).

### Current plan snapshot

```http
GET /api/plans/me
```

Same shape as bootstrap `subscription` / `scheduled` / `entitlements` / `remaining_quotas`. `remaining_quotas` integers are remaining units; `null` means unlimited or binary (not a numeric quota).

### Plan quotas (member API)

| Feature key | Consumed when | Reset |
|-------------|----------------|-------|
| `discovery_profiles` | Soft Discovery list volume cap | `discovery_period` (default **24h**) |
| `discovery_boost_days` | Each `POST /api/discovery/boost` consumes **1** activation (Ultra only in seed) | subscription |
| `like_send` | `POST /api/likes` | `discovery_period` (default **24h**) |
| `like_unlock` | `POST /api/likes/unlock` (denied on Free in seed) | — when unlimited |
| `profile_view_unlock` | `POST /api/profile-views/unlock` (denied on Free in seed) | — when unlimited |
| `direct_message` | New DirectChat pair **or** pending initiator follow-up (Plus/Ultra only in seed) | `discovery_period` (default **24h**) |
| `tag_pair_match` | Successful `POST /api/tag-pair-match/find` | subscription |
| `chat_ai_suggest` | AI composer suggestion (seeded **denied**) | — |
| `truth_or_dare` | TOD start / queue (seeded **denied**) | — |
| `quiz_battle` | Quiz Battle start / queue / power-ups (seeded **denied**) | — |

Seed matrix (contract **9.0.0**): see [releases/v9.0.0.md](releases/v9.0.0.md). Limits may be overridden **by gender**. Refresh UI from `GET /api/plans/me` or bootstrap after a consume.

### Plan errors

**Access denied (403):**

```json
{
  "message": "Your current plan does not include this feature.",
  "code": "plan.access_denied",
  "params": { "feature": "direct_message" }
}
```

**Quota exceeded (429):**

```json
{
  "message": "You have used all of this feature on your current plan.",
  "code": "plan.quota_exceeded",
  "params": { "feature": "like_send", "limit": 10, "used": 10, "remaining": 0 }
}
```

`wallet.insufficient_balance` (HTTP 402) is **no longer returned**.

---

## 12.1 Buying a plan (payment gateway)

> Contract **7.0.0**. The core owns the gateway, pricing, and subscription activation. Your platform
> **must not** implement any business logic — only list plans, initiate, redirect, and poll.

### Step 1 — List plans

Plans are admin-managed; render them live, never hardcode amounts/prices.

```http
GET /api/plans
Authorization: Bearer {platform_secret}
X-Acting-External-User-Id: {external_user_id}
```

**Response 200:** array of purchasable plans (Free is omitted). Each plan includes `prices[]` (duration + IRR + discount) and `entitlements`.

```json
[
  {
    "id": 2,
    "code": "pro",
    "name": "Pro",
    "description": "Pro subscription.",
    "is_free_tier": false,
    "is_active": true,
    "sort_order": 1,
    "prices": [
      {
        "id": 5,
        "duration": "1_month",
        "discount_type": "percentage",
        "discount_value": 10,
        "discount_percent": 10,
        "base_price_irr": 1200000,
        "discount_amount_irr": 120000,
        "price_irr": 1080000,
        "is_purchasable": true,
        "is_active": true,
        "sort_order": 1
      }
    ],
    "entitlements": {
      "like_send": { "access": "quota", "quota_limit": 30, "quota_period": "discovery_period", "limits_by_gender": null }
    }
  }
]
```

| Field | Meaning |
|-------|---------|
| `prices[].id` | **`plan_price_id`** — pass this to initiate |
| `prices[].duration` | `1_month` \| `6_months` \| `1_year` |
| `base_price_irr` | Price before discount — show struck-through if discounted |
| `discount_percent` | Effective discount % (for a badge) |
| `discount_amount_irr` | Rial amount discounted |
| `price_irr` | **Final** amount the user pays |
| `is_purchasable` | `true` only when final amount ≥ gateway minimum — hide buy CTA when `false` |

All amounts are in **Rial**. Display in Toman by dividing by 10 if you prefer.

### Step 2 — Initiate a purchase

```http
POST /api/plans/purchase/initiate
Content-Type: application/json

{ "plan_price_id": 5, "return_url": "https://your-platform.example/plans" }
```

**Response 201:**

```json
{ "payment_id": 88, "redirect_url": "https://blupal.net/payment/123", "status": "Pending" }
```

Redirect the user to `redirect_url`. `return_url` is where **you** want the user to land
afterwards: the core stores it on the payment, and after the gateway finishes it sends the
buyer's browser back to a fixed core URL (`/plans?invoice_id=...`; `/wallet` remains an SPA fallback). The core looks the
payment up by that invoice id and, when a `return_url` is set, transparently redirects the
buyer back to your platform — so the user returns to you, not to the core's web app. Keep
polling status regardless; the redirect only moves the browser and does not activate the subscription.

Possible business errors (`code`): `plan.inactive` (422), `payment.amount_too_low` (422, `params.min_amount_irr`), `payment.gateway_error` (422).

### Step 3 — Poll status

BluePay does not guarantee a browser callback, so poll until terminal:

```http
GET /api/plans/purchase/{payment_id}
```

```json
{ "id": 88, "status": "Paid", "plan_price_id": 5, "amount_irr": 1080000, "paid_at": "2026-06-28T10:30:00Z" }
```

`status`: `Pending` → `Paid` | `Failed` | `Expired` | `Canceled`. On `Paid`, the subscription is
already activated (idempotent); refresh via `GET /api/plans/me`.

### Step 4 — Cancel a pending purchase (optional)

BluePay does **not** call the webhook when a buyer abandons the invoice (closes the tab, taps back),
so without this a purchase would poll as `Pending` forever. Offer a **"Cancel payment"** action while
the status is `Pending` — for example when the buyer returns to your mini app without paying — and
call:

```http
POST /api/plans/purchase/{payment_id}/cancel
Authorization: Bearer {platform_secret}
X-Acting-External-User-Id: {external_user_id}
Accept: application/json
```

**Response 200:** the same `Payment` object as `GET /plans/purchase/{payment_id}`.

```json
{ "id": 88, "status": "Canceled", "plan_price_id": 5, "amount_irr": 1080000, "paid_at": null }
```

The **core decides the outcome** — it re-verifies with the gateway before settling, so your cancel
intent never overrides a real payment:

| Gateway says (on re-verify) | Result | `status` |
|-----------------------------|--------|----------|
| Paid | Subscription **activated** (not cancelled) — refresh `GET /plans/me` | `Paid` |
| Already terminal (`Expired` / `Failed` / `Canceled`) | That exact status is reflected | as reported |
| Still pending (or gateway unreachable) | Marked cancelled locally | `Canceled` |

Rules:

- **Idempotent & terminal-safe:** cancelling an already-terminal payment returns it unchanged and
  never re-hits the gateway.
- **Ownership scoped:** cancelling a payment that is not the acting member's returns **404**.
- **Local status only:** the remote invoice at BluePay is left as-is. If the buyer completes the
  payment later, the authenticated PAID webhook still activates the subscription — so keep treating the
  webhook/poll as the source of truth even after a cancel.
- Throttled the same as initiate (`throttle:payment-initiate`, 10/min per member).

Stop polling once `status` is terminal. Do **not** treat cancel as a refund — it only closes a
**pending** purchase; a paid one stays paid.

### What you must NOT do

- ❌ Do not receive or handle the gateway webhook. BluePay calls **core** at
  `POST /api/payments/webhook/blupay/{token}` (server-to-server). The `{token}` is a core secret.
- ❌ Do not compute prices or activate subscriptions yourself — core does this atomically and idempotently.
- ❌ Do not call `/wallet/*` or `/member-search/*` (404).

---

## 13. Chat messaging contract

Applies to **`RandomMatch`**, **`DirectRequest`**, and **`DirectChat`** sessions while `status` is `Active`. Does **not** apply to **`AnonymousLink`** — see [Appendix G](#appendix-g-feature-integration-recipes). For the first `DirectChat` message (and pending follow-ups), use [§15.1](#151-direct-chat-instant-message); after gate accept, subsequent messages may use `POST /api/chat/messages` with `session_id`. Media upload limits: [Appendix F](#appendix-f-media-limits).

### Delivery model (contract 2.13.0)

```mermaid
sequenceDiagram
  participant U as User
  participant Y as Your service / Mini App
  participant C as Nahsenas Core
  participant WS as Reverb
  participant Q as Persist queue

  U->>Y: Type message (client_message_id)
  alt WS connected
    Y->>WS: whisper client-send-message
    WS->>C: RealtimeClientEventHandler
    C->>WS: ephemeral .ChatMessageReceived / .ChatMessageSent (id may be null)
    C->>C: DB insert message
    C->>WS: .ChatMessagePersisted (client_message_id → id)
    C->>C: inbox sync + inbox WS + webhook enqueue
  else REST fallback
    Y->>C: POST /api/chat/messages
    C-->>Y: 202 accepted
    C->>WS: ephemeral .ChatMessageReceived / .ChatMessageSent (id may be null)
    C->>Q: PersistChatMessageJob
    Q->>C: DB insert + .ChatMessagePersisted + inbox/webhook
    Q->>WS: .ChatMessagePersisted (client_message_id → id)
  end
  WS->>Y: Rebind local cache row
  Note over C: Webhook HTTP remains queued for retry
  C->>Y: ChatMessageReceived webhook (full message, after persist)
```

| Priority | Channel | When |
|----------|---------|------|
| **Primary (open chat)** | `private-session.{sessionId}` · `.ChatMessageReceived` | Ephemeral message (`id` may be `null`) — render immediately |
| **Id binding** | `private-session.{sessionId}` · `.ChatMessagePersisted` | Maps `client_message_id` → server `id` for sender and recipient |
| **Sender ack** | `private-user.{userId}` · `.ChatMessageSent` | Optional fast path; show **sent** after accept even before persist |
| **Send (preferred)** | Session whisper `client-send-message` | Same body as REST send when WS connected |
| **Fallback** | Webhook `ChatMessageReceived` | After persist only (background / bot-only UI) |
| **Backup (open chat)** | `GET /api/chat/messages?page=1&per_page=20` **or** whisper `client-fetch-messages` | Entry/reconnect window merge into local cache; preserve unpersisted rows |

### Recommended flow (contract 2.13.0 / 2.18.0)

1. **Subscribe** `private-session.{sessionId}` when chat opens (mandatory for real-time UI).
2. **Send:** Mini Apps **must** whisper `client-send-message`. Webhook bots / integrators may `POST /api/chat/messages` **202** (contract **5.16.0** allowlist) with required `client_message_id`.
3. **Outbound UI:** show **sent** after accept; bind server `id` on `.ChatMessagePersisted`.
4. **Inbound UI:** render `.ChatMessageReceived` even when `id` is `null`; rebind on `.ChatMessagePersisted`.
5. **Local cache:** merge list results — never wipe unpersisted ephemeral rows. Prefer whisper `client-fetch-messages` / `client-fetch-inbox` when WS connected (contract **2.18.0**); REST when disconnected.
6. **Receive (bot-only):** webhook after persist (unchanged).
7. **Inbox** via `client-fetch-inbox` or `GET /api/chat/sessions` — do not auto-navigate into new matches.

### 13.3 WS fetch (contract 2.18.0 / 2.18.1)

Request/response over Reverb: whisper with `request_id`, wait for correlated broadcast.

| Whisper | Channel | Reply event | Body shape |
|---------|---------|-------------|------------|
| `client-fetch-inbox` | `private-user.{id}` | `.ChatInboxFetched` | Same as `GET /api/chat/sessions` + `request_id` |
| `client-fetch-messages` | `private-session.{id}` | `.ChatMessagesFetched` | Same as `GET /api/chat/messages` + `request_id` |

Params mirror REST (`page`/`per_page`, or `before_id`/`after_id` for messages). Validation/access errors → `.ChatFetchFailed` (`request_id`, `error_code`, `message`). Live push events (`.ChatInboxUpdated`, `.ChatMessageReceived`, …) are unchanged.

**Latency (2.18.1):** fetch replies are sent **inline** on the requesting socket (`RealtimeSocketResponder`) — not enqueued on `core_realtime_broadcast`. This keeps WS list/history faster than a separate REST RTT when Redis list caches hit.

> **Contract 2.12.0 and earlier:** send returned **201** with immediate `id`. See [releases/v2.12.0.md](releases/v2.12.0.md) for the legacy hot-path diagram.

### 13.1 WebSocket payload v2 (Mini App)

Events on session channel (leading dot in Echo): `.ChatMessageReceived`, `.ChatMessagePersisted`. User channel: `.ChatMessageSent`.

| Field | Type | Notes |
|-------|------|-------|
| `realtime_payload_version` | integer | Always `2` |
| `id` | integer \| **null** | **`null` on ephemeral** `.ChatMessageReceived` / `.ChatMessageSent` until `.ChatMessagePersisted` |
| `client_message_id` | UUID string | **Required** on ephemeral send/receive; use as local cache key |
| `session_id`, `sender_id` | integer | |
| `content_type`, `body` | string | |
| `media_ref`, `media_kind`, `media_url`, `thumbnail_url` | optional | Media messages; `thumbnail_url` on image messages when preview is allowed (null when `media_state` is `locked` / `expired`) |
| `reply_to_message_id`, `reply_to` | optional | Minimal reply stub |
| `reactions` | array | **Always `[]` on WS** — refresh via REST/whispers |
| `created_at` | ISO 8601 | |

**`.ChatMessagePersisted`** (session channel only, contract **5.17.0**): `{ client_message_id, id, session_id, sender_id, content_type, body, media_ref?, media_kind?, media_view_mode?, media_view_duration_seconds?, reply_to_message_id?, reply_to?, created_at?, edited_at?, is_edited? }` — rebind local cache by `client_message_id`; **merge** content fields from this payload (do not invent an empty Text stub). If no local row exists, run entry sync (`page=1&per_page=20`) instead of stubbing. Signed `media_url` / `thumbnail_url` are not included — resolve via list enrichment / `POST /chat/media/urls`. Ephemeral Received/Sent are enqueued on `core_realtime_broadcast` before Persisted (FIFO); still treat Persisted as enough to render if Received was missed.

**Diff vs webhook:** Webhooks fire **after persist** with the full `ChatMessage` resource. WS hot path is lean for latency; integrators must handle ephemeral + persist binding.

**Integrator checklist:** [releases/v2.13.0.md](releases/v2.13.0.md) (WS-first), [releases/v2.0.0.md](releases/v2.0.0.md) (bridge token).

### 13.2 WS-first Mini App integration (contract 2.13.0)

#### Outbound (sender)

| Step | Action |
|------|--------|
| 1 | Generate `client_message_id` (UUID) per outbound message |
| 2 | Insert optimistic row in local cache (`send_status: pending` optional) |
| 3 | Whisper `client-send-message` on `private-session.{sessionId}` (or POST **202**) |
| 4 | Mark **sent** in UI immediately after accept (do not wait for DB `id`) |
| 5 | On `.ChatMessagePersisted`, set `id` from payload; merge `body` / `content_type` / `sender_id` / media identity when present; remove any temp key for same `client_message_id`. If no local row, entry-sync — do not invent an empty Text stub (contract **5.17.0**) |
| 6 | Queue read / reaction / media-view until `id > 0` |

**Reply to own pending message:** send `reply_to_client_message_id` (not negative/temp `reply_to_message_id`).

#### Inbound (recipient)

| Step | Action |
|------|--------|
| 1 | On `.ChatMessageReceived`, append to UI even if `id` is `null` |
| 2 | Store in local cache keyed by `client_message_id` (assign a local temp key if your store requires numeric ids) |
| 3 | On `.ChatMessagePersisted`, rebind the same `client_message_id` to server `id` and merge content fields (contract **5.17.0**) |
| 4 | Ignore `client-client-send-message` (raw whisper relay — not an app event) |

#### HTTP poll + local cache

When calling `GET /api/chat/messages`:

- **Entry / reconnect:** fetch `page=1&per_page=20` once when opening a thread and after WS reconnect; apply via `syncEntryWindow`-style merge (preserve unpersisted `client_message_id` rows).
- **Older history:** use `before_id` when the user scrolls up (on demand).
- **Merge** returned rows into local cache (`merge by id` + `dedupe by client_message_id`); **do not replace** the full message list if ephemeral WS rows are still present.
- **Live updates:** rely on WS (`.ChatMessageReceived`, `.ChatMessagePersisted`, etc.) — not continuous `after_id` tail polling while the thread is open.
- **Commands:** send, read, reaction, and media-view require an active WS session channel — queue locally until connected.

#### Send body (whisper or REST)

```json
{
  "client_message_id": "550e8400-e29b-41d4-a716-446655440000",
  "content_type": "Text",
  "body": "hello",
  "reply_to_message_id": 41,
  "reply_to_client_message_id": null
}
```

Use **either** `reply_to_message_id` (persisted parent) **or** `reply_to_client_message_id` (parent still in accept/persist pipeline), never both.

### List sessions (inbox)

```http
GET /api/chat/sessions?per_page=30&page=1
```

Paginated `ChatInboxItem` rows: `session_id`, `product_line`, **`status`** / **`ended_at`** (authoritative `chat_sessions` fields — contract **5.19.1**), `last_message_id`, `last_message_preview`, `last_message_at`, `partner`, `is_active` (legacy denorm — **not** session Active/Ended), `is_pinned`, `pinned_at`, `is_muted`, `muted_at`, plus read/reaction denorm: `unread_count`, `last_message_is_mine`, `last_message_read_state` (`sent` \| `read` on own last message), `last_message_reactions_summary` (top emoji groups on last message). Freeze open threads from `status` / `unmatched`, never from `is_active`.

Sort: pinned first, then `last_message_at` descending.

**Anonymous link titles:** recipient sees `anonymous_alias` (`visibility: Anonymous`); member who sent via someone’s link sees the link owner’s `display_name` (`Revealed`).

Pin: `POST /api/chat/sessions/{id}/pin`, `DELETE /api/chat/sessions/{id}/pin`.

Mute (per-member; suppresses `ChatMessageReceived` alerts only): `POST /api/chat/sessions/{id}/mute`, `DELETE /api/chat/sessions/{id}/mute`.

Unmatch (contract **5.11.0**): `POST /api/chat/sessions/{id}/unmatch` — Global-blocks the partner, Ends all shared non-Support sessions (`metadata.unmatched_at`), soft-deletes the actor’s inbox rows, posts `Unmatched` system message for the partner. Session/inbox resources expose `unmatched` / `unmatched_at`.

Global block (contract **5.19.0**): `POST /api/safety/blocks` — Ends all shared non-Support sessions between the pair (`metadata.blocked_at` / `blocked_by`), posts `Blocked` system message for the partner on each newly ended session, leaves both members’ random-match queues. Actor inbox is **not** soft-deleted. Sessions already Ended or unmatched are skipped (no duplicate `Blocked` after Unmatch). Persist re-checks `Active` + not-blocked before insert.

### Get session (open thread)

```http
GET /api/chat/sessions/{sessionId}
```

Returns `ChatSession` for active or ended threads (same partner visibility rules as active).

### Recent session (continue where you left off)

```http
GET /api/chat/active
```

**Response 200** — the member's most recently messaged thread (`ChatSession`), or `{ "session": null }` if none. Backed by Redis `recent_session` cache with inbox fallback.

Session object:

| Field | Description |
|-------|-------------|
| `id` | `session_id` for messages |
| `product_line` | `RandomMatch`, `DirectRequest`, or `DirectChat` |
| `status` | `Active`, `Ended`, … |
| `partner.id` | Core user id |
| `partner.display_name` | May be null in random match before reveal |
| `partner.visibility` | `Anonymous` or `Revealed` |

### Send message (contract 2.13.0)

```http
POST /api/chat/messages
Content-Type: application/json

{
  "session_id": 7,
  "content_type": "Text",
  "body": "سلام",
  "client_message_id": "550e8400-e29b-41d4-a716-446655440000",
  "reply_to_message_id": 41
}
```

When replying to a message that is accepted on the wire but not yet persisted, send `reply_to_client_message_id` (UUID) instead of `reply_to_message_id` (mutually exclusive).

| `content_type` | Required fields |
|----------------|-----------------|
| `Text` | `body` (max 5000 chars) |
| `Media` | `media_ref` (core storage key from `POST /api/chat/media`; max 500 chars), `media_kind` (`Image`, `Voice`, `Video`, `Document`); optional `body` (caption) |

**Required:** `client_message_id` (UUID) on every send.

**Response 202 Accepted:**

```json
{
  "client_message_id": "550e8400-e29b-41d4-a716-446655440000",
  "session_id": 7,
  "status": "accepted"
}
```

Subscribe to `.ChatMessagePersisted` on `private-session.{sessionId}` (or poll `GET /api/chat/messages?after_id=`) to obtain the server `id`. Ephemeral `.ChatMessageReceived` / `.ChatMessageSent` may carry `id: null` until persist completes.

When WebSocket is connected, Mini Apps **must** whisper `client-send-message` on the session channel (same JSON body). Webhook bots use allowlisted `POST /api/chat/messages` (contract **5.16.0**).

Upload media before sending:

```http
POST /api/chat/media
Content-Type: multipart/form-data

file=<binary>
media_kind=Image   # optional; inferred from MIME when omitted
```

**Response 201:** `{ "media_ref", "media_kind", "mime_type", "size_bytes", "media_url" }` — image uploads may also include `thumbnail_ref` and `thumbnail_url`.

**Batch URLs (v2.12.1):** `POST /api/chat/media/urls` with `{ "session_id", "media_refs": ["chat_media/..."] }` (max 50). Returns `{ "urls": { "<ref>": { "media_url", "thumbnail_url" } } } }`. Omits or nulls URLs when the ref is not in the session or `media_state` is `locked` / `expired`. Use when `GET /chat/messages` lean rows omit inline `media_url`.

`ChatMessageReceived` webhook `data` also includes `media_kind`, optional `media_view_mode` / `media_state`, and a short-lived signed `media_url` for delivery via messenger HTTP URL APIs when the viewer is allowed to see the asset (`media_state` not `locked` or `expired`).

#### Media integration recipe (Telegram, Bale, Rubika)

Core stores one canonical file per message. Each integration service implements the same two flows:

**Inbound (user sends media in your messenger → core)**

1. Parse the platform update; map to `media_kind` (`Image` | `Voice` | `Video` | `Document`). Reject stickers, locations, polls, etc.
2. Download the file via your platform API (`getFile` + file URL for Telegram/Bale-compatible APIs).
3. `POST /api/chat/media` (multipart `file`, optional `media_kind`) with integration auth headers.
4. `POST /api/chat/messages` with `content_type: Media`, `media_ref`, `media_kind`, optional `body` (caption).

**Outbound (core webhook `ChatMessageReceived` → your messenger)**

1. Read `media_kind` and `media_url` from webhook `data`.
2. Deliver using send-by-URL (platform fetches from `media_url`):
   - `Image` → `sendPhoto`
   - `Voice` → `sendVoice`
   - `Video` → `sendVideo`
   - `Document` → `sendDocument`
3. Pass `body` as caption when supported.

**Web recipients:** when `active_platform` is `Web`, core does **not** POST a messenger webhook; the Web SPA receives live chat events over **Reverb** (`GET /api/realtime/config` + Echo). On thread open / WS reconnect it fetches the last 20 messages via `GET /api/chat/messages` to repair local cache; inbox hub may still poll when disconnected.

**Reference implementation:** `telegram-anon-chat` in this monorepo (`TelegramMediaExtractor`, `TelegramMediaService`, `DeliverChatMessageHandler`). Bale and Rubika bots should mirror the same contract; their APIs are Telegram-compatible for file download and send-by-URL.

Optional `reply_to_message_id`: must reference a persisted message in the same session; cannot reply to `System` messages. Optional `reply_to_client_message_id`: reply to an outbound message still in the accept/persist pipeline (same session).

**Errors:** `422` if not a participant, session not `Active`, validation failed, or both reply fields are set.

### List / poll messages

```http
GET /api/chat/messages?session_id=7&after_id=41&per_page=50
```

| Query | Behavior |
|-------|----------|
| *(none)* + `page` | Paginated history, **newest first** (default `per_page=30`) |
| `after_id` | Messages with `id > after_id`, **ascending** by id (polling). Returns `{ "data": [ ... ] }` collection. |
| `before_id` | Up to `per_page` messages with `id < before_id`, newest-first batch (scroll up) |

`after_id` and `before_id` are **mutually exclusive**.

Each `ChatMessage` includes `reactions` (grouped emoji counts), `read_state` on own messages (`sent` \| `read`), and `is_read` on partner messages.

**Local cache (contract 2.13.0):** poll results contain **persisted** rows only (`id > 0`). Merge into your local store; do **not** delete ephemeral WS rows that only have `client_message_id` until `.ChatMessagePersisted` rebinds them or you confirm the message failed. Initial page load should merge with any in-memory/IndexedDB rows from the same `session_id`, not replace wholesale.

### Mark session read

```http
POST /api/chat/sessions/{sessionId}/read
{ "last_read_message_id": 42 }
```

Returns updated `ChatInboxItem` for the viewer. Use when the user has caught up in the thread (e.g. scrolled to bottom). Idempotent if a lower id is sent again.

### Message reactions

```http
PUT /api/chat/messages/{messageId}/reactions
{ "emoji": "👍" }
```

```http
DELETE /api/chat/messages/{messageId}/reactions
```

Allowed emoji: `👍`, `❤️`, `😂`, `😮`, `😢`, `😡`, `🔥`, `👏`. One reaction per user per message (PUT replaces). Not allowed on `System` messages.

**v1:** No `ChatMessageRead` / `ChatMessageReacted` webhooks — integrators should poll message/list endpoints if UI must reflect partner reads or reactions.

### Delete message (contract 2.23.0)

Sender-only **delete for everyone**. Soft-deletes the row (`deleted_at`); member list/fetch never returns it. No delete webhook — WS only for live partners.

```http
DELETE /api/chat/messages/{messageId}
```

Optional: include `client_message_id` when known (tombstone / local cache purge).

```http
DELETE /api/chat/messages/by-client
{ "session_id": 7, "client_message_id": "uuid" }
```

**WS whisper:** `client-delete-message` with `{ "message_id" }` and/or `{ "client_message_id" }`.

**Live event:** `.ChatMessageDeleted` on the session channel.

**Missed sync:** on thread open, whisper `client-fetch-deleted-messages` `{ "request_id", "since" }` (unix ms). Reply `.ChatMessagesDeletedFetched` is **Redis-only** (no DB). Apply deletions to local cache; store `next_since`. Do **not** keep the UI “Updating…” state waiting on this fetch.

**Errors:** `chat.cannot_delete_others`, `chat.cannot_delete_system`, `chat.message_not_found`.

**Reply UI:** when parent is deleted, `reply_to` is `null` — render the child bubble without a quote.

### Soft-delete chat session (contract 5.1.0)

Remove a conversation from the member inbox without hard-deleting the session. **WS-only** (no REST).

**WS whisper** on `private-user.{id}`: `client-delete-chat` with `{ "session_id", "for_both"? }` (`for_both` default `false`).

| Mode | Effect |
|------|--------|
| One-sided | Soft-delete actor inbox; set `history_cleared_before_message_id`; partner unchanged |
| Two-sided | Soft-delete both inboxes + same cutoff; set `chat_sessions.deleted_at` / `deleted_by` |

**Live event:** `.ChatSessionDeleted` on each affected `private-user.{id}`. Actor may ignore (optimistic UI). Partner must remove the inbox row when `for_both` is true.

**Revive:** next message restores soft-deleted inbox row(s) but keeps the history cutoff — `listMessages` / `client-fetch-messages` only return `id > history_cleared_before_message_id` for that viewer.

See [releases/v5.1.0.md](releases/v5.1.0.md).

### Edit message (contract 3.10.0)

Sender-only edit of Text `body` or Media caption within **48 hours**. Media files are immutable. Empty body is rejected — clients should confirm delete instead. No edit webhook — WS only for live partners.

```http
PATCH /api/chat/messages/{messageId}
{ "body": "Updated text" }
```

```http
PATCH /api/chat/messages/by-client
{ "session_id": 7, "client_message_id": "uuid", "body": "Updated text" }
```

**WS whisper:** `client-edit-message` with `{ "message_id" }` and/or `{ "client_message_id" }` plus required non-empty `body`.

**Live event:** `.ChatMessageUpdated` on the session channel (full message with `edited_at` / `is_edited`).

**Missed sync:** on thread open, whisper `client-fetch-edited-messages` `{ "request_id", "since" }` (unix ms). Reply `.ChatMessagesEditedFetched` is **Redis-only** (no DB). Apply edits to local cache; store `next_since`. Do **not** keep the UI “Updating…” state waiting on this fetch.

**Errors:** `chat.cannot_edit_others`, `chat.cannot_edit_system`, `chat.cannot_edit_content_type`, `chat.edit_window_expired`, `chat.edit_body_required`, `chat.message_not_found`.

Members **cannot end** chat sessions. Threads persist; use the inbox and `GET /api/chat/active` for navigation.

### Share profile (random chat)

```http
POST /api/chat/share-profile
{ "session_id": 7 }
```

Creates a chat line with extended profile. Returns `201` message resource.

### Set active platform (delivery target)

When the user opens your bot, set where chat webhooks go:

```http
PUT /api/account/active-platform
{ "platform": "Telegram" }
```

Values: `Bale`, `Telegram`, `Rubika`, `Web`. Core also updates `active_platform` on each integration API call; explicit set is still recommended when the user chooses your channel.

---

## 14. Random match queue

Server-side matching only. Your service calls join/leave/status; core runs `ProcessRandomQueueJob` on `core_matching_random_match_process` and pairs members.

### Join queue

**Default join (no filters):**

```http
POST /api/random-match/join
Content-Type: application/json

{}
```

Omits every filter field → opposite-gender matching only. Profile `gender` is required.

**Join with filters:**

```http
POST /api/random-match/join
Content-Type: application/json

{
  "match_preference": "Anyone",
  "age_min": 20,
  "age_max": 35,
  "filter_province_id": null,
  "filter_city_id": null,
  "desired_tag_ids": [1, 5, 12]
}
```

| Field | Rules |
|-------|--------|
| `match_preference` | Optional: `Anyone`, `MaleOnly`, `FemaleOnly` (free). Omit with all other filters for default opposite-gender matching. |
| `age_min` / `age_max` | Optional; requires member `birth_date` on profile |
| `filter_province_id` | Optional location filter (free) |
| `filter_city_id` | Requires `filter_province_id`; city must belong to province |
| `desired_tag_ids` | Optional **tag preference** filter (free); array of **catalog** ids from `GET /own-tags` → `data[].id` (or profile `own_tags[].id`). **Do not** send the pre-6.0.0 matching-vocabulary `tag_id`. Partner must meet configured Self-tag overlap (`random_match_tag_overlap_percent`, default 80%). |

**Response 200:**

```json
{
  "queue": {
    "id": 10,
    "status": "Searching",
    "match_preference": "Anyone",
    "joined_at": "2026-06-03T12:00:00+00:00"
  },
  "filter_charges": [],
  "total_charged": 0
}
```

**Business rules (422):** see [Appendix E](#appendix-e-error-catalog) — e.g. `matching.already_in_queue`, `matching.onboarding_required`, `matching.gender_required_no_filters`, eligibility field codes.

Join and filters are **free** (FeatureGate only). `filter_charges` / `total_charged` remain in the payload and are always `[]` / `0`.

### Leave queue

```http
POST /api/random-match/leave
```

**Response 200:** `RandomMatchStatus` (see below).

### Queue status

```http
GET /api/random-match/status
```

**Response 200:**

```json
{
  "state": "searching",
  "queue": { "id": 10, "match_preference": "Anyone", "joined_at": "..." },
  "session": null
}
```

| `state` | Meaning |
|---------|---------|
| `none` | Not searching and no active random session |
| `searching` | In queue |
| `matched` | Active `RandomMatch` session exists |

When matched, `session` includes `id`, `status`, and `partner` with `visibility` (`Anonymous` until reveal).

### Match notification

On pair, core sends **`MatchFound`** webhook to **all** messenger links:

```json
{
  "session_id": 12,
  "partner_user_id": 99
}
```

Then a **system** message is created; partner receives **`ChatMessageReceived`** on their active platform with `content_type: "System"`, `system_event: "MatchFound"`.

Call `GET /api/chat/sessions` for inbox, `GET /api/chat/active` for an active-thread banner, and `GET /api/random-match/status` for queue state. Do not force-open a new match — wait for the user to open the session.

### Reveal partner profile

```http
POST /api/random-match/reveal
{ "session_id": 12 }
```

**Free** (FeatureGate only). Partner gets **`ProfileRevealed`** webhook. Status response updates `partner.visibility` to `Revealed`.

---

## 15. Direct chat requests

Discovery or public profile → request → accept → shared `Active` session (`product_line: DirectRequest`).

> **Naming:** This section covers **direct chat requests** (`DirectRequest`). For DirectChat messaging with acceptance gate, see [§15.1](#151-direct-chat-instant-message) (`DirectChat`).

| Action | Method | Path |
|--------|--------|------|
| Send request | POST | `/api/chat-requests` — `{ "target_user_id": 99 }` |
| List pending | GET | `/api/chat-requests/pending` — active incoming `Pending` + outgoing `Pending`/`Waiting` + limit metadata |
| List incoming | GET | `/api/chat-requests/incoming` |
| List outgoing | GET | `/api/chat-requests/outgoing` |
| Detail | GET | `/api/chat-requests/{id}` |
| Accept | POST | `/api/chat-requests/{id}/accept` — **free**; returns `chat_session_id` |
| Reject | POST | `/api/chat-requests/{id}/reject` |
| Cancel | POST | `/api/chat-requests/{id}/cancel` (sender only) |

**Request resource:** `id` (request row / webhook `request_id`), `status`, `session_status`, `chat_session_id` (unified DM when `Accepted`), `initiator_id`, `recipient_id`, `expires_at`, `role`.

**Pending response** (`GET /pending`): `incoming[]`, `outgoing[]`, `limits` — `max_outgoing_pending` (default 3), `outgoing_pending_count`, `can_send`. Send returns **422** `chat_request.pending_limit` (with `params.max`) when `outgoing_pending_count >= max_outgoing_pending`.

**Self-request:** `POST /api/chat-requests` with `target_user_id` equal to the authenticated member returns **422** `chat_request.self`. Core also rejects self at the DB layer (`initiator_id <> recipient_id` CHECK). Discovery / AI Match / onboarding match preview never return the viewer as a candidate.

**Webhooks:** recipient gets `ChatRequestReceived` on all linked messengers. **Initiator only** gets `ChatRequestUpdated` on accept, reject, cancel, or expire. See [Appendix B](#appendix-b-webhook-catalog).

After **Accepted**, message using `chat_session_id` from the accept response (unified `DirectChat` thread).

### 15.1 Direct chat (instant message)

Discovery profile (Web) or any valid `target_user_id` (API) → `Active` session (`product_line: DirectChat`) with an **acceptance gate** (contract **5.21.0**). New sessions that consume `direct_message` quota start `pending` until the recipient accepts; free opens (chat-request accept, mutual like, game convert) and grandfathered sessions are `accepted`.

| Action | Method | Path |
|--------|--------|------|
| Send message | POST | `/api/direct-chat/messages` — `{ "target_user_id": 99, "content_type": "Text", "body": "Hello" }` |
| Accept (recipient) | POST | `/api/direct-chat/sessions/{session}/accept` |
| Reject (recipient) | POST | `/api/direct-chat/sessions/{session}/reject` |

**Media** (upload via `POST /api/chat/media` first):

```json
{
  "target_user_id": 99,
  "content_type": "Media",
  "media_ref": "chat_media/uuid.jpg",
  "media_kind": "Image",
  "body": "optional caption"
}
```

**Business rules:** no self-message; global blocks rejected; one persistent `DirectChat` session per member pair; members may hold unlimited concurrent threads; partner always `Revealed`.

**Gate (pending):** Initiator consumes `direct_message` quota on create and on each follow-up via `POST /direct-chat/messages` only. Composer / `POST /chat/messages` / WS send return `direct_chat.awaiting_acceptance`. Recipient sees the thread and may accept (free) or reject (Ends session, hides recipient inbox; further DMs → `direct_chat.declined`). Accept posts `system_event: DirectChatAccepted` without `matched_via_like`.

**Session UI flags:** `ChatSession.direct_chat_gate` — `can_compose`, `show_resend_cta`, `show_accept_prompt`, etc. See [releases/v5.21.0.md](releases/v5.21.0.md).

**Response:** `202` `ChatMessageAccepted` (`client_message_id`, `session_id`, `status: accepted`). Continue with [§13](#13-chat-messaging-contract) using that `session_id` **after** gate accept (or when already accepted).

**Webhooks:** `ChatMessageReceived` with `product_line: DirectChat`.

---

## 16. Complete member API catalog

All paths are under `/api`. **Integration:** §4 headers. **Web:** Sanctum bearer. **Mini App (direct):** Sanctum bearer + `X-Platform` (§4.1).

Legend: **M** = member auth via Sanctum **or** platform integration secret + acting headers (same routes). **I** = integration secret only (`PUT /account/platform-sync`). **P** = public (no auth).

### Account & platform

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| PUT | `/account/platform-sync` | I | Register/sync + `member_sync` |
| POST | `/account/member-token` | I + acting user | Mint full Sanctum member token for Mini App direct REST (§3.1) |
| GET | `/account/me` | M | Profile, platforms |
| PUT | `/account/active-platform` | M | Set message delivery platform |
| POST | `/account/link-platform` | M | Link messenger (usually Web) |
| POST | `/account/logout` | M | Revoke Sanctum (Web) |
| POST | `/realtime/token` | I + acting user | Mint scoped realtime bridge token for Mini App WS |

### Mini App (aggregate)

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| GET | `/miniapp/bootstrap` | M | Slim cold-start: profile summary (**incl. `photos[]`**), `subscription` / `entitlements` / `remaining_quotas`, `likes.received_count`, realtime (§3.2); WS: `client-bootstrap-*` |

*Not for bots:* `POST /account/login`, `POST /auth/phone/*`.

### Profile

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| GET | `/profile` | M | Own profile (photos, own_tags, height, `more_info`, nested location) |
| PUT | `/profile` | M | Update text/scalar fields (`height`, `own_tag_ids`, optional more-info fields) — when `display_name` is sent it must be trimmed length **≥ 3** (contract **5.10.0+**); **`own_tag_ids` is an authoritative collectable-Self list** (contract **6.5.0+**: stamps `UserOwn`, deletes omitted AI Self); optional more-info keys (`job`, `education`, `field_of_study`, `exercise`, `drinking`, `smoking`) are partial + nullable (contract **7.2.0+**); cannot set `onboarding_completed`; may set `profile_completed` when current enrichment requirements are met (contract **11.0.0**: **no** plan-day reward); **does not** manage photos (use `/profile/photos*`) |
| GET | `/profile/desired-tags` | M | Partner-preference (**Desired**) chips for the dedicated edit page — `{ desired_tags: OwnTag[], partner_gender, max_per_user }` (contract **6.6.0+**) |
| PUT | `/profile/desired-tags` | M | Authoritative collectable-Desired replace — `{ desired_own_tag_ids: number[] }` stamps `UserOwn`, deletes omitted AI Desired; empty array clears all; Appearance multi-select (min 0) filtered by partner gender (contract **6.6.0+**) |
| GET | `/profile/more-info/options` | M | Catalog for optional more-info enums + text limits (FA labels) — contract **7.2.0+**; platforms must not hardcode option ids. **HTTP allowlisted** (auth) for SPA; Mini Apps may also use WS `client-member-rpc` (`GET` + path `profile/more-info/options`) |
| GET | `/own-tags` | M | Active own-tags catalog — `{ data, groups, max_per_user, categories }`. Optional `?assignment=desired` rewrites Appearance group min/max for Desired UI and adds `assignment` + `partner_gender` (contract **6.6.0+**) |
| POST | `/profile/avatar` | M | Upload a single avatar (multipart); for the multi-photo gallery use `/profile/photos` |
| GET | `/profile/photos` | M | List gallery → `{ "photos", "max_photos", "primary_face_ready" }` |
| POST | `/profile/photos` | M | **Secondaries only** (multipart `photos[]` / `photo`) — no face gate (contract **7.3.0**) → `201 { "photos", "max_photos", "primary_face_ready" }` |
| POST | `/profile/photos/primary` | M | Create or **replace** primary (multipart `photo`); face required when gate on → `201 { "photo", "photos", "max_photos", "primary_face_ready" }` |
| POST | `/profile/photos/detect-faces` | M | **Non-persisting** face check (contract **5.28.0**): multipart `photos[]` 1..30 → `200 { "results": [{ "index", "face_detected", "error"? }] }` |
| PUT | `/profile/photos/reorder` | M | Persist gallery order — `{ "order": [photoId, …] }` |
| DELETE | `/profile/photos/{photo}` | M | Delete **secondary** only; primary → `422 profile.primary_photo_not_deletable` |
| POST | `/profile/photos/{photo}/primary` | M | Promote photo with `face_detected=true` (when gate on) |
| POST | `/profile/complete-onboarding` | M | Idempotent completion alias; prefer [§2.1](#21-ai-onboarding-required-for-new-members) |
| POST | `/ai-onboarding/start` | M | Start or resume AI onboarding session (`Accept-Language` optional) |
| POST | `/ai-onboarding/restart` | M | Tag-only re-onboarding for completed members (one-time self-serve) — see [§2.1](#21-ai-onboarding-required-for-new-members) |
| POST | `/ai-onboarding/messages` | M | Send user message; receive AI reply + progress (`Accept-Language` optional) |
| GET | `/ai-onboarding/status` | M | Progress — see [§2.1](#21-ai-onboarding-required-for-new-members) |
| POST | `/ai-onboarding/complete` | M | Validate gates and set `onboarding_completed` |
| POST | `/ai-onboarding/match-feedback` | M | Record like/dislike (optional reason) for a match-preview candidate — see [§2.1](#21-ai-onboarding-required-for-new-members) |
| POST | `/ai-onboarding/photos` | M | Upload profile photo(s) (multipart `photos[]` 1..10 or legacy `photo`; optional `is_primary`) |
| DELETE | `/ai-onboarding/photos/{photo}` | M | Remove gallery photo |
| POST | `/ai-onboarding/photos/{photo}/primary` | M | Set primary photo |
| GET | `/profile/{userId}` | M | Public card — query `context=Discovery\|RandomReveal\|DirectChat` (`PublicProfileContext`) |

**`GET /api/profile` response** (own profile):

| Field | Type | Notes |
|-------|------|-------|
| `id`, `display_name`, `gender`, `looking_for`, `birth_date`, `height`, `bio`, `avatar_path` | | Same semantics as member JSON; `height` is optional cm (100–250), not from onboarding; `looking_for` contract **7.1.0+** |
| `more_info` | object | Contract **7.2.0+**. Nested optional lifestyle fields `{ job, education, field_of_study, exercise, drinking, smoking }` (all nullable). Catalog: `GET /profile/more-info/options`. Partial update via `PUT /profile` with the same keys **top-level** and/or nested under `more_info`; `null` clears. |
| `province`, `city` | object \| null | Nested `Province` / `City` resources (not just ids) |
| `photos` | array | `UserProfilePhoto` — see [§2.1](#21-ai-onboarding-required-for-new-members) |
| `own_tags` | array | Collectable **Self** chips `{ id, name, category, tag_id, is_active, sort_order, source }` (contract **6.5.0+**; includes AI Self defaults). **`tag_id === id`** (contract **6.0.0**). `source === "UserOwn"` means member-confirmed. |
| `desired_tags` | array | Collectable **Desired** chips — same shape as `own_tags` (contract **6.6.0+**; includes AI Desired defaults). Own profile only; not on PublicProfile/Discovery. Prefer dedicated `GET /profile/desired-tags` for the edit page (`desired_own_tag_ids` helper). |
| `own_tags_max_per_user` | int | Cap from product setting `own_tags_max_per_user` (default 10; currently unlimited / null server-side for soft types) |
| `self_text`, `desired_text` | string \| null | AI blurbs |
| `verification_status`, `onboarding_completed` | | |
| `profile_completed` | boolean | Optional enrichment badge. Contract **11.0.0** v2: bio + height + all `more_info` + ≥1 Self tag per collectable type + primary gallery photo. Not a Discovery gate. |
| `profile_completion_version` | int \| null | Last completion version that stamped the badge (null until first versioned complete). No reward (11.0.0+). |
| `onboarding_tag_restart_used_at` | datetime \| null | Self-serve tag restart quota consumption time |
| `onboarding_tag_restart_available` | boolean | Profile-screen restart control enabled when `true` ([§2.2](#22-tag-onboarding-restart-profile--mini-app)) |

**Desired / partner-preference tags (contract 6.6.0+)** — dedicated edit page (+ `desired_tags` on own `GET /profile` for seeding):

| Method | Body / query | Response |
|--------|--------------|----------|
| `GET /own-tags?assignment=desired` | optional `category` | Catalog with Appearance groups rewritten to optional multi-select + `partner_gender` |
| `GET /profile/desired-tags` | — | `{ desired_tags: OwnTag[], desired_own_tag_ids: number[], partner_gender, max_per_user }` — **includes AI Desired** (`source: AiOnboarding`) |
| `PUT /profile/desired-tags` | `{ desired_own_tag_ids: number[] }` | Same as GET after authoritative Desired replace (`UserOwn`) |
| `GET /profile` | — | Also includes `desired_tags[]` (same chips; own profile only) |

Seed selected chips from `desired_own_tag_ids` or `desired_tags[].id` (not from Self `own_tags`). Filter Appearance groups client-side with `visible_to_gender` vs `partner_gender` (`null` → show all). Errors: `profile.desired_tags_invalid`, `profile.desired_tags_group_invalid`. Tag restart clears all Desired (including `UserOwn`); Self `UserOwn` is kept. See [releases/v6.6.0.md](releases/v6.6.0.md).

**`GET /api/profile/{userId}?context=...`** returns a context-specific public card (`Discovery`, `RandomReveal`, or `DirectChat`). Field visibility differs by context — use the appropriate `context` before chat request, reveal, or direct message flows.

**`GET /api/profile/{userId}` response** (public card):

| Field | Type | Notes |
|-------|------|-------|
| `id`, `display_name`, `gender`, `looking_for` | | Public identity; `looking_for` contract **7.1.0+** |
| `age` | int \| null | Derived from birth date |
| `height` | int \| null | cm when set |
| `more_info` | object | Contract **7.2.0+**. Same nested shape as own profile (all keys present; null when unset) |
| `province`, `city` | string \| null | Names (not nested objects) |
| `bio` | string \| null | Null in contexts that hide it |
| `avatar_url` | string \| null | Absolute URL; null when photos are hidden |
| `photos` | array | `UserProfilePhoto`; empty when hidden for the context |
| `own_tags` | array | Slim collectable **Self** chips `{ id, name, category, tag_id, source }` (always when loaded; contract **6.5.0+**; includes AI Self defaults). **`tag_id === id`** (contract **6.0.0**). Prefer these over legacy Self/Desired chips. |
| `self_text`, `desired_text` | string \| null | AI blurbs when bio is visible for the context |
| `verification_status`, `context` | | `context` echoes the `PublicProfileContext` |
| `has_chat` | boolean | Daily snapshot (contract **4.1.0+**): `false` when the member id is in Redis SET `chat:never_chatted` (onboarded + zero `chat_sessions` rows of any product_line/status at last rebuild). `true` otherwise, including when the SET key is missing. Rebuilt at 05:00 Asia/Tehran; mid-day chat does not flip until rebuild. **Not** the same as discovery `slot_type: Newcomer`. Optional UI: badge when `false`. |
| `chat_session_id` | integer\|null | Viewer’s **DirectChat** session with this member (`Active` or `Ended`), or `null`. Prefer Active if both exist. Distinct from `has_chat`. Re-resolved every fetch. Optional UI: open-conversation CTA instead of start-DM. |
| `liked` | boolean | Whether the authenticated viewer already liked this member (contract **5.14.0+**). Re-resolved every fetch (including cached). Prefer this over any dedicated status probe (removed). |
| `presence` | object | `PartnerPresence` — HTTP snapshot at fetch time (same privacy as chat). `Everybody`: exact `is_online` + `last_seen_at` when offline. `Nobody`: fuzzy `last_seen_bucket` only. Re-resolved every fetch (including cached). Optional UI: online dot / last seen. **Not** the same as `is_active_now` on discovery cards. |
| `ai_match` | object | Only on AI Match surfaces — `{ rank, match_score, photo_visible, unlocked, active_chat_backfill? }` |

`GET /profile/{user}` no longer returns **422** for locked AI Match candidates. Sending a chat request or opening an Active DirectChat session with a locked list candidate free-unlocks both directions.

**Photo gallery — two surfaces (contract 2.6.0):** a profile can hold multiple photos
(`ai_onboarding_max_photos`, default 6) with one `is_primary` and an explicit `sort_order`.

- **During onboarding**, drive `/ai-onboarding/photos*`. Uploads analyze **synchronously** with **partial reject**: face-passing photos are persisted in `photos[]`; failures appear only in `rejected[]` with the original request `index` (platforms delete those messenger files and keep accepted). `is_primary` marks the **first accepted** photo. The photo gate still needs one accepted primary with a face when the face gate is on.
- **After onboarding** (`onboarding_completed = true`), `/ai-onboarding/photos*` is closed
  (`onboarding.already_completed`). Manage the same gallery from the edit-profile screen with
  `/profile/photos*` instead. Gallery/avatar uploads use the **same sync MediaPipe face gate** as
  onboarding when enabled (contract **5.22.0+**), but failures are **atomic**: `422 profile.no_face_detected`
  and **nothing** is stored for that request (no `rejected[]`). Every mutating `/profile/photos*`
  endpoint (except detect-faces) returns the full ordered `photos[]` plus `max_photos`. Exceeding the
  cap is rejected atomically (`profile.max_photos_reached`); ownership and reorder integrity errors are
  `profile.photo_not_found` and `profile.photo_order_invalid`.
- **Preflight only (contract 5.28.0):** `POST /profile/photos/detect-faces` runs MediaPipe on
  `photos[]` (1..30) **without persist**. Soft sidecar failures return HTTP 200 with per-item
  `error` (`timeout` / `detector_unavailable`). When the face gate is off, every result is
  `face_detected: true`.

Both the single public profile and discovery cards ([§Discovery](#discovery)) return the ordered
`photos[]` array with `is_primary` flagged — prefer it over the single `avatar_url` / `avatar_path`
for a gallery UI.

**Tag restart (contract 2.20.0):** after initial onboarding, expose a profile-screen control per [§2.2](#22-tag-onboarding-restart-profile--mini-app). Read `onboarding_tag_restart_*` from `GET /profile` or bootstrap; call `POST /ai-onboarding/restart` only after user confirmation; then drive the onboarding chat flow with `session_kind: tag_restart` (no photo step).

### Location

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| GET | `/location/provinces` | P | Provinces/states; optional `?country_id=` filter |
| GET | `/location/cities?province_id=` | P | Cities |

### Verification

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| POST | `/verification/start` | M | Start KYC |
| POST | `/verification/submit` | M | Submit; may grant verification **plan days** on success (admin-configured, once per member) |
| GET | `/verification/status` | M | Status |

### Safety

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| POST | `/safety/blocks` | M | Block user |
| GET | `/safety/blocks` | M | List blocks |
| DELETE | `/safety/blocks/{userId}` | M | Unblock |

### Plans

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| GET | `/plans` | M | Purchasable catalog (durations, IRR + discount, entitlements) |
| GET | `/plans/me` | M | Current subscription / scheduled / entitlements / remaining quotas |
| POST | `/plans/purchase/initiate` | M | Start gateway purchase `{ plan_price_id }` → `redirect_url` |
| GET | `/plans/purchase/{paymentId}` | M | Poll payment status (owner-scoped) |
| POST | `/plans/purchase/{paymentId}/cancel` | M | Cancel an abandoned pending purchase; core re-verifies with the gateway first (owner-scoped) |

Removed `/wallet/*` routes return **404**. See [§12](#12-plans--purchase).

### Discovery

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| GET | `/discovery/meta` | M | Frozen-feed meta + `exhausted` + `filters` (contract **8.0.0**). Active: `expires_at` null, `refresh_in_seconds` 0. Exhausted: remaining per-user cooldown. |
| GET | `/discovery/list?page=` | M | Browse — **free** for every page (contract **5.31.0**). Optional query filters `age_min`/`age_max`/`province_id` (override stored; contract **6.10.0**). Organic feed ranked once per viewer + filter fingerprint (default max **200**); later pages slice that feed until `POST /exhausted`. When `exhausted`, returns empty `items`. Candidates require primary+face; organic ranking hard-excludes this viewer's `POST /discovery/seen` ids until the unseen pool is empty; newcomers then fewer Discovery impressions then recency; **no** city/province order (contract **8.0.0**). Each card carries an ordered `photos[]` (`UserProfilePhoto`, `is_primary` flagged) alongside `avatar_path` — prefer `photos[]`; also `slot_type` (`PaidBoost` \| `Newcomer` \| `ActiveNow` \| `Organic`), `is_active_now`, **`has_chat`**, **`chat_session_id`** (viewer’s DirectChat with this member, or null), **`presence`** (HTTP snapshot — online / last seen; **not** the same as `is_active_now`), **`liked`** (viewer already liked this member — contract **5.14.0+**; re-resolved every fetch), **`self_text`** / **`desired_text`**, and slim **`own_tags`** `{ id, name, category, tag_id }` (contract 4.0.0+; no `tags.self`/`tags.desired`). Page 1 **live-prepends** all eligible `slot_type: PaidBoost` members (contract **11.0.1**; filter-aware; seen does not block boost). Members with `break_enabled` are never listed. |
| PUT | `/discovery/filters` | M | Persist free Discovery filters (`age_min`/`age_max`/`province_id`; all null clears). Contract **6.10.0**. Does not clear exhausted cooldown. |
| POST | `/discovery/exhausted` | M | Mark this viewer's deck finished; subsequent list/meta empty until per-user cooldown ends (default **1440** min / 24h). Contract **8.0.0** / **9.0.0**. |
| POST | `/discovery/seen` | M | Record a viewed card `{ user_id }`. Discovery-only impressions; not `profile_views`. Throttle 60/min. Self → `discovery.cannot_seen_self`. Contract **8.0.0**. |
| POST | `/discovery/boost` | M | Consume **1** `discovery_boost_days` activation (Ultra-only in seed **9.0.0**); returns `boost_expires_at`, `boost_days_spent`, `boost_days_remaining`, `duration_hours` |
| POST | `/discovery/report` | M | Report profile. One `Open` report per reporter/target — a second one returns 422 `discovery.already_reported` until an admin reviews or dismisses the first (contract **5.18.0**). Throttled to 20/min |

### Member search

**Removed in contract 7.0.0.** `/member-search/*` returns **404**. Use free Discovery filters (`PUT /discovery/filters`, `GET /discovery/list`). Historical recipe: [releases/v5.11.0.md](releases/v5.11.0.md) (search max) and earlier member-search notes.

### Likes

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| GET | `/likes/meta` | M | Send/unlock remaining quotas + received counts |
| GET | `/likes/received` | M | Received likes (Redis-cached; client blurs locked cards). Embedded profiles include top-level `liked` (viewer already liked that liker — contract **5.14.0+**) |
| POST | `/likes` | M | Send like (`{ user_id }`); consumes `like_send`; mutual → DirectChat + `MatchedViaLike` + webhook `LikesMatched` (not `LikedYou`); one-way → `LikedYou`; response includes `already_chatting` when the DirectChat already existed |
| POST | `/likes/unlock` | M | Unlock a received like (`{ like_id }`); consumes `like_unlock`; stamps `chat_session_id` / `has_direct_chat` when a DirectChat already exists |

> **Removed in 5.14.0:** `GET /likes/to/{user}`. Read `liked` from discovery cards / PublicProfile instead.

Requires feature flag `likes`. Webhooks: `LikedYou` (one-way), `LikesMatched` (mutual, 5.11.0).
Web SPA reference: Like CTA on Discover public profiles, AI Match sheets (even before unlock), and revealed chat partners; BottomNav is Games · Discover · Chat · Likes · Profile; Plans is under Profile.
When `already_chatting` (or unlock with `has_direct_chat`), Web SPA shows a profile dialog and a button to the existing session instead of auto-navigating or clearing the likes list.

### Profile views

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| GET | `/profile-views/meta` | M | Unlock remaining quota + received counts |
| GET | `/profile-views/received` | M | Who viewed me (Redis-cached; client blurs locked cards) |
| POST | `/profile-views` | M | Record a single-profile view (`{ user_id }`); first visit emits `ProfileViewed`; revisit bumps `last_viewed_at` only |
| POST | `/profile-views/unlock` | M | Unlock a received view (`{ profile_view_id }`); consumes `profile_view_unlock`; stamps `chat_session_id` / `has_direct_chat` when a DirectChat already exists |

Requires feature flag `profile_views`. Webhook: `ProfileViewed` (first insert only; anonymous preview).
**Platforms must call `POST /profile-views` explicitly when opening the single profile screen** — `GET /profile/{id}` does **not** record a view. Do not record from Discovery / AI Match / Likes list cards.
Web SPA: `/profile-views` inbox + home card; record on public profile sheet open; Profile menu entry.

### Direct chat

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| POST | `/direct-chat/messages` | M | Send DM (find-or-create `DirectChat`; pending follow-ups consume `direct_message` quota) |
| POST | `/direct-chat/sessions/{session}/accept` | M | Recipient accepts pending gate (free) |
| POST | `/direct-chat/sessions/{session}/reject` | M | Recipient declines pending gate (Ends session) |

### Chat requests

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| POST | `/chat-requests` | M | Send request |
| GET | `/chat-requests/pending` | M | Active pending + limits |
| GET | `/chat-requests/incoming` | M | Incoming |
| GET | `/chat-requests/outgoing` | M | Outgoing |
| GET | `/chat-requests/{id}` | M | Detail |
| POST | `/chat-requests/{id}/accept` | M | Accept |
| POST | `/chat-requests/{id}/reject` | M | Reject |
| POST | `/chat-requests/{id}/cancel` | M | Cancel |

### Random match

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| POST | `/random-match/join` | M | Join queue |
| POST | `/random-match/leave` | M | Leave queue |
| GET | `/random-match/status` | M | Status |
| POST | `/random-match/reveal` | M | Reveal partner |

### Chat

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| POST | `/chat/media` | M | Upload chat media (multipart) |
| POST | `/chat/media/urls` | M | Batch signed `media_url` + `thumbnail_url` for session refs |
| GET | `/chat/media/{encodedRef}` | P | Signed media download |
| GET | `/chat/active` | M | Most recent session |
| GET | `/chat/sessions` | M | Inbox list |
| GET | `/chat/sessions/{session}` | M | Session detail |
| POST | `/chat/sessions/{session}/pin` | M | Pin inbox row |
| DELETE | `/chat/sessions/{session}/pin` | M | Unpin inbox row |
| POST | `/chat/sessions/{session}/read` | M | Mark thread read |
| GET | `/chat/messages` | M | List / poll (**410** on HTTP when retired — use `client-fetch-messages`) |
| POST | `/chat/messages` | M | Send (optional reply) — **HTTP allowlist** (contract **5.16.0**); Mini Apps must use whisper |
| PUT | `/chat/messages/{message}/reactions` | M | Set reaction |
| DELETE | `/chat/messages/{message}/reactions` | M | Remove reaction |
| POST | `/chat/share-profile` | M | Share profile |

### Referral

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| GET | `/referral/code` | M | Code |
| POST | `/referral/apply` | M | Apply code |
| GET | `/referral/invites` | M | Invites |
| GET | `/referral/rewards-summary` | M | Milestone progress (`qualified_count`, `milestones`, `next_milestone`) — contract **10.0.0** |

### Anonymous link

Integration flow: [Appendix G](#appendix-g-feature-integration-recipes) — not §13 chat APIs.

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| GET | `/anonymous-link/resolve?slug=` | P | Resolve slug |
| POST | `/anonymous-link/send` | P | Send (throttled) |
| GET | `/anonymous-link/my-link` | M | Own slug |
| GET | `/anonymous-link/inbox` | M | Inbox |
| GET | `/anonymous-link/outbox` | M | Outbox |
| GET | `/anonymous-link/threads/{id}` | M | Thread |
| POST | `/anonymous-link/messages/{id}/view` | M | View |
| POST | `/anonymous-link/messages/{id}/like` | M | Like |
| POST | `/anonymous-link/threads/{id}/reply` | M | Reply |
| POST | `/anonymous-link/blocks` | M | Block sender |
| GET | `/anonymous-link/blocks` | M | List blocks |
| DELETE | `/anonymous-link/blocks/{senderKey}` | M | Unblock |

### Notifications & settings

| Method | Path | Auth | Purpose |
|--------|------|------|---------|
| GET | `/notifications` | M | Feed |
| POST | `/notifications/{id}/read` | M | Mark read |
| GET | `/notifications/preferences` | M | Preferences |
| PUT | `/notifications/preferences` | M | Update |
| GET | `/settings` | M | Settings |
| PUT | `/settings` | M | Update (`preferences.online_status_visibility`: `Everybody` \| `Nobody`, default `Everybody`) |
| GET | `/geo/me` | M | Device geo status (`has_geo`, `is_active`, `updated_at`, `stale`, `source`) — no lat/lng (contract **11.2.0**) |
| PUT | `/geo/me` | M | Upsert approximate device geo (`lat`, `lng`, optional `accuracy`, `recorded_at`) |
| DELETE | `/geo/me` | M | Revoke / clear device geo |
| GET | `/account/deletion-survey` | M | Active exit-survey questions + `confirmation_phrase` (`حذف`) — contract **6.7.0** |
| POST | `/account/delete` | M | Self soft-delete after mandatory survey answers + confirmation — contract **6.7.0** |

### Admin (not for integrations)

`/api/admin/*` — admin Sanctum. See [swagger.yaml](../openapi/swagger.yaml).

---

## 17. Adding a new platform (Eitaa, Rubika, …)

Supported messenger platforms today: `Bale`, `Telegram`, `Rubika` (plus `Web` for the SPA — not an integration service).

1. Agree with core team on `Platform` enum value and env keys.
2. Core adds `NAHSENAS_{PLATFORM}_INTEGRATION_SECRET` and `NAHSENAS_{PLATFORM}_WEBHOOK_URL`.
3. You implement the same two flows (inbound API + outbound webhook), including **media** per [§13 Media integration recipe](#media-integration-recipe-telegram-bale-rubika).
4. **No** new controllers in core.

Rubika is already registered in core (`Platform::Rubika`, `NAHSENAS_RUBIKA_*` env keys). Implement your service using the Telegram reference pattern above. Environment checklist: [Appendix H](#appendix-h-environment-and-ops).

---

## 18. Anti-patterns

| Do not | Why |
|--------|-----|
| Call `POST /api/account/login` for bots | Web/local dev only; no bot tokens |
| Require phone/gender at register | Core allows sparse profiles |
| Return 500 on webhooks to “ignore” | Triggers retry storm |
| Map two messenger ids to one user without core link | Use `Account.LinkPlatform` via Web |
| Store secrets in bot client apps | Server-side only |

---

## 19. Example curl

### Register + me

`member_sync` can be sent on any method; below uses GET with a body (supported). Prefer POST/PUT with JSON body in production clients.

```bash
curl -sS -X GET "https://api.example.com/api/account/me" \
  -H "Authorization: Bearer ${PLATFORM_SECRET}" \
  -H "X-Acting-External-User-Id: 12345" \
  -H "Content-Type: application/json" \
  -d '{"member_sync":{"profile_snapshot":{"display_name":"Test"}}}'
```

### Platform sync

```bash
curl -sS -X PUT "https://api.example.com/api/account/platform-sync" \
  -H "Authorization: Bearer ${PLATFORM_SECRET}" \
  -H "Content-Type: application/json" \
  -d '{"external_user_id":"12345","member_sync":{"metadata":{"locale":"fa"}}}'
```

---

### Current plan snapshot

```bash
curl -sS "https://api.example.com/api/plans/me" \
  -H "Authorization: Bearer ${PLATFORM_SECRET}" \
  -H "X-Acting-External-User-Id: 12345"
```

### Join random queue + send chat

```bash
curl -sS -X POST "https://api.example.com/api/random-match/join" \
  -H "Authorization: Bearer ${PLATFORM_SECRET}" \
  -H "X-Acting-External-User-Id: 12345" \
  -H "Content-Type: application/json" \
  -d '{}'

curl -sS -X POST "https://api.example.com/api/chat/messages" \
  -H "Authorization: Bearer ${PLATFORM_SECRET}" \
  -H "X-Acting-External-User-Id: 12345" \
  -H "Content-Type: application/json" \
  -d '{"session_id":7,"content_type":"Text","body":"Hello"}'
```

### Poll new messages

```bash
curl -sS "https://api.example.com/api/chat/messages?session_id=7&after_id=41" \
  -H "Authorization: Bearer ${PLATFORM_SECRET}" \
  -H "X-Acting-External-User-Id: 12345"
```

---

## 20. Testing

See [TESTING.md](../engineering/TESTING.md). Test secrets in PHPUnit:

- Bale: `test-bale-secret`
- Telegram: `test-telegram-secret`
- Rubika: `test-rubika-secret`

Helpers: `baleHeaders()`, `telegramHeaders()`, `rubikaHeaders()` in [`IntegrationTestHelpers`](tests/Concerns/IntegrationTestHelpers.php).

Run integration contract tests: `make test` or `php artisan test --filter=Integration`

AI onboarding flow (same routes, Sanctum in tests): `php artisan test --filter=AiOnboarding`

---

## 21. Observability (integrator view)

Core records **outbound webhook** HTTP metrics (`nahsenas_integration_webhook_http_*` by `platform`), dispatch attempts (`nahsenas_integration_webhook_dispatched_total`), queue depth on `core_integration_webhook_dispatch`, and **realtime** publishes (`nahsenas_realtime_events_published_total`). Integrators should mirror **delivery latency and success** on the messenger side for the full omnichannel SLI.

See [MONITORING.md](../engineering/MONITORING.md) and [SYSTEM_DESIGN.md](../engineering/SYSTEM_DESIGN.md) §9.

---

## 22. Support

- Product rules: [BUSINESS.md](../business/BUSINESS.md)
- Engineering details: [TECHNICAL.md](../engineering/TECHNICAL.md)
- Monitoring: [MONITORING.md](../engineering/MONITORING.md)
- API schemas: [swagger.yaml](../openapi/swagger.yaml)

---

## Appendix A: Domain enums

Canonical string values integrators see in API JSON and webhooks. Onboarding and tag shapes are specified in [§2.1](#21-ai-onboarding-required-for-new-members); other HTTP field shapes may appear in [swagger.yaml](../openapi/swagger.yaml).

| Enum | Values |
|------|--------|
| `Platform` | `Bale`, `Telegram`, `Rubika`, `Web` |
| `Gender` | `Male`, `Female`, `Other` |
| `LookingFor` | `Marriage`, `LongTerm`, `ShortTerm`, `Casual`, `Friendship`, `Undecided` — contract **7.1.0+**; FA labels via onboarding `looking_for_options` |
| `Education` | `HighSchool`, `TradeTechSchool`, `InCollege`, `UndergraduateDegree`, `InGradSchool`, `GraduateDegree`, `PhdOrHigher` — contract **7.2.0+**; FA labels via `GET /profile/more-info/options` |
| `Exercise` | `EveryDay`, `Frequently`, `Sometimes`, `AlmostNever` — contract **7.2.0+** |
| `Drinking` | `Frequently`, `Socially`, `Rarely`, `Never`, `Sober` — contract **7.2.0+** |
| `Smoking` | `Socially`, `Never`, `Regularly` — contract **7.2.0+** |
| `VerificationStatus` | `Unverified`, `Verified` |
| `AccountStatus` | `Active`, `Suspended`, `Banned` |
| `MessageContentType` | `Text`, `Media`, `System` |
| `MediaKind` | `Image`, `Voice`, `Video`, `Document` |
| `ChatProductLine` | `AnonymousLink`, `RandomMatch`, `DirectRequest`, `DirectChat` |
| `ChatSessionStatus` | `Searching`, `Active`, `Ended` |
| `ProfileVisibility` | `Anonymous`, `Revealed` |
| `MatchPreference` | `Anyone`, `MaleOnly`, `FemaleOnly` |
| `RandomMatchQueueStatus` | `Searching`, `Left`, `Matched` |
| `RandomMatchState` | `none`, `searching`, `matched` (derived; `GET /api/random-match/status`) |
| `RandomMatchFilterType` | `MatchPreference`, `AgeRange`, `Province`, `City`, `TagPreference` |
| `TagType` | `Appearance`, `Personality`, `Habits`, `Lifestyle`, `Interests`, `Values`, `Behavior` — member APIs: collectable types only (`Behavior` admin-only, synthesized at onboarding end) |
| `TagAssignmentType` | `Self`, `Desired` — used internally and on **AiOnboardingStatus** `tags.self` / `tags.desired` only (contract 4.0.0+; not on Profile / PublicProfile / Discovery) |
| `AiOnboardingSessionStatus` | `InProgress`, `Completed`, `Abandoned` — `AiOnboardingStatus.status` |
| `ChatRequestStatus` | `Pending`, `Waiting`, `Accepted`, `Rejected`, `Cancelled`, `Expired` |
| `ChatRequestRole` | `sender`, `recipient` |
| `PlanAccess` | `denied`, `binary`, `quota`, `unlimited` |
| `PlanDuration` | `1_month`, `6_months`, `1_year` |
| `PlanQuotaPeriod` | `discovery_period`, `subscription`, `none` |
| `SubscriptionSource` | `purchase`, `admin`, `reward` |
| `SubscriptionStatus` | `active`, `scheduled`, `expired`, `canceled` |
| `ReferralStatus` | `Invited`, `Qualified`, `Rewarded` |
| `BlockScope` | `Global`, `AnonymousLink` |
| `PublicProfileContext` | `Discovery`, `RandomReveal`, `DirectChat` (query `context` on `GET /api/profile/{userId}` where applicable). Historical `MemberSearch` context is removed in **7.0.0**. |
| `ChatReactionEmoji` | `👍`, `❤️`, `😂`, `😮`, `😢`, `😡`, `🔥`, `👏` |
| `DiscoveryListSlot` | `Newcomer`, `Organic`, `VerifiedBoost`, `ActiveNow`, `Saturated` (request-load fairness: `Newcomer` = no received requests → top, `Saturated` = received ≥ threshold → bottom) |
| `has_chat` (discovery + public profile) | `boolean` on each `GET /discovery/list` card and on `GET /profile/{userId}` (`PublicProfile`) — Redis SET snapshot (contract **4.1.0+**): `false` when id ∈ `chat:never_chatted`; `true` otherwise or when the key is missing. Any `chat_sessions` row removes the member on next rebuild. **Not** equivalent to `slot_type: Newcomer`. |
| `chat_session_id` (discovery + public profile) | `integer\|null` on each `GET /discovery/list` card and on `GET /profile/{userId}` — viewer’s DirectChat with this member (`Active`/`Ended`), else `null`. Distinct from `has_chat`. Re-resolved every fetch. |
| `presence` (discovery + public profile) | `PartnerPresence` on each discovery card and every `PublicProfile`. HTTP snapshot at fetch time; same privacy as chat (`Everybody` \| `Nobody`). Re-resolved every fetch (including cached). Use `presence.is_online` for online UI — **not** `is_active_now`. |
| `liked` (discovery + public profile) | `boolean` on each discovery card and every `PublicProfile` (contract **5.14.0+**): viewer already liked this member. Re-resolved every fetch (including cached). Replaces removed `GET /likes/to/{user}`. Distinct from nested `like: { like_id, … }` on received-like cards. |
| `own_tags` / `self_text` / `desired_text` (discovery list) | On each `GET /discovery/list` card: slim `own_tags` `{ id, name, category, tag_id, source }` (contract **6.5.0+**; includes AI Self defaults). `self_text` / `desired_text` are AI blurbs. Baked into rendered page cache at period build (not re-enriched every fetch). Member Profile / PublicProfile no longer return `tags.{self,desired}`. |

### Quiz Battle (contract 5.12.0)

Optional until a platform ships game UI. Reference client: Core Web SPA (`/games/quiz-battle/*`).

| Surface | Notes |
|---------|--------|
| Queue | `POST/GET /api/quiz-battle-match/{join,leave,status}` — body `opponent_gender` = `Male`\|`Female` |
| Sessions | `GET /api/games/quiz-battle/sessions` (in-progress first); `GET/POST .../sessions/{id}` / `action` |
| In-chat start | `POST /api/chat/sessions/{id}/games/quiz-battle/start` |
| Prices | `GET /api/plans/me` → `remaining_quotas` / `entitlements.quiz_battle` (binary). Historical spend-quote `QuizBattle` catalog is removed. |
| WS | `.GameSessionUpdated` (viewer-redacted); `.QuizBattleMatchStatusUpdated` on user channel |
| Webhooks | `QuizBattleMatchFound`, `QuizBattleYourTurnToAnswer`, `QuizBattleYourTurnToPickCategory`, plus `GameStarted` / `GameEnded` |
| Chat line | Queue matches use `product_line=Game` (stop + `QbEndCta` on end; rematch reactivates; like/DM converts to `DirectChat`) |

### `MemberEventType` (webhook `event_type`)

| Value | Emitted in v1? |
|-------|----------------|
| `ChatMessageReceived` | yes |
| `MatchFound` | yes |
| `ChatRequestReceived` | yes |
| `ChatRequestUpdated` | yes |
| `AnonymousMessageReceived` | yes |
| `ProfileRevealed` | yes |
| `ReferralQualified` | yes |
| `ReferralMilestoneReached` | yes (10.0.0) |
| `AiMatchDailyReady` | yes |
| `OnboardingIncompleteReminder` | yes (5.20.0) |
| `LikedYou` | yes |
| `LikesMatched` | yes |
| `ProfileViewed` | yes |
| `AdminMessage` | yes |
| `AdminLoginOtp` | yes (6.1.0) |
| `GameStarted` / `GameEnded` | yes |
| `TruthOrDareMatchFound` | yes |
| `QuizBattleMatchFound` | yes (5.12.0) |
| `QuizBattleYourTurnToAnswer` | yes (5.12.0) |
| `QuizBattleYourTurnToPickCategory` | yes (5.12.0) |
| `WalletBalanceChanged` | **no** — retired in 7.0.0; poll `GET /api/plans/me` |
| `DiscoveryListRefreshed` | **no** — poll discovery APIs |

**Note:** Invalid `profile_snapshot.gender` strings on register are ignored (`Gender::tryFrom` → null, no error).

`TagSource` (`AiOnboarding`, `AiOnboardingCrossTopic`, `PhotoAnalysis`, `BehaviorSynthesis`, `UserOwn`) is stored on tag assignments internally but **not** returned in member `Tag` JSON (only `id`, `name`, `localized_name`, `translations`, `type`). `AiOnboardingCrossTopic` marks traits captured under a different tag type than the active question (Customer 360 metric). `UserOwn` marks Self tags mirrored from the admin-curated own-tags catalog when the member assigns them on profile edit.

---

## Appendix B: Webhook catalog

Per-event contract for `POST {your_webhook_url}`. Envelope fields: §9.

### `ChatMessageReceived`

| | |
|--|--|
| **Emitted v1** | yes |
| **Trigger** | Partner sends a message, system line delivered, or `POST /api/chat/share-profile` |
| **Fan-out** | Recipient’s **active platform** messenger link only (skipped if `Web` or no link) |
| **Follow-up** | `GET /api/chat/messages?session_id=&after_id=`; poll if reply UI needed |

**`data` fields:**

| Field | Type | Notes |
|-------|------|-------|
| `message_id` | integer | |
| `session_id` | integer | |
| `content_type` | `MessageContentType` | |
| `body` | string \| null | Caption for media |
| `media_ref` | string \| null | Storage key |
| `media_kind` | `MediaKind` \| null | |
| `media_url` | string \| null | Signed HTTPS URL when `media_ref` set |
| `system_event` | string \| null | When `content_type` is `System` — [Appendix C](#appendix-c-system_event-strings) |
| `sender_id` | integer | Core user id |
| `sender_display_name` | string \| null | Visibility-aware name the recipient may see (null when Anonymous / unknown) |
| `created_at` | ISO 8601 | |
| `product_line` | `ChatProductLine` | |

**Not in webhook:** `reply_to_message_id`, `reply_to` — only in `POST /api/chat/messages` response and `GET /api/chat/messages`.

**Example:** see §9 envelope example.

---

### `MatchFound`

| | |
|--|--|
| **Emitted v1** | yes |
| **Trigger** | Random match queue pairs two members |
| **Fan-out** | **All** messenger links for each matched user |
| **Follow-up** | `GET /api/random-match/status`, `GET /api/chat/sessions`, `GET /api/chat/sessions/{session_id}`; then expect system `ChatMessageReceived` on active platform |

**`data`:**

```json
{ "session_id": 12, "partner_user_id": 99 }
```

---

### `ChatRequestReceived`

| | |
|--|--|
| **Emitted v1** | yes |
| **Trigger** | `POST /api/chat-requests` |
| **Fan-out** | **All** messenger links for the **recipient** |
| **Follow-up** | `GET /api/chat-requests/incoming`, `GET /api/chat-requests/{id}` |

**`data`:**

```json
{ "request_id": 55, "from_user_id": 10 }
```

`request_id` is `chat_sessions.id` for the `DirectRequest` row.

---

### `ChatRequestUpdated`

| | |
|--|--|
| **Emitted v1** | yes |
| **Trigger** | Recipient accept/reject; initiator cancel; background expire job |
| **Fan-out** | **All** messenger links for the **initiator (sender) only** |
| **Follow-up** | `GET /api/chat-requests/outgoing`, `GET /api/chat-requests/{id}`; on accept use `chat_session_id` for §13 messaging |

**`data`:**

```json
{ "request_id": 55, "status": "Accepted", "chat_session_id": 88 }
```

`status`: `Accepted`, `Rejected`, `Cancelled`, or `Expired`.

---

### `AnonymousMessageReceived`

| | |
|--|--|
| **Emitted v1** | yes |
| **Trigger** | Public `POST /api/anonymous-link/send` or recipient `POST .../threads/{id}/reply` |
| **Fan-out** | **All** messenger links for the **link owner (recipient)** |
| **Follow-up** | [Appendix G](#appendix-g-feature-integration-recipes) — `GET /api/anonymous-link/inbox`, `threads/{id}` |

**`data`:**

```json
{ "session_id": 20, "message_id": 101 }
```

---

### `ProfileRevealed`

| | |
|--|--|
| **Emitted v1** | yes |
| **Trigger** | `POST /api/random-match/reveal` |
| **Fan-out** | **All** messenger links for the **partner** (revealed user) |
| **Follow-up** | `GET /api/random-match/status`, `GET /api/chat/sessions/{session_id}`, `GET /api/profile/{by_user_id}?context=RandomReveal` |

**`data`:**

```json
{ "session_id": 12, "by_user_id": 15 }
```

---

### `ReferralQualified`

| | |
|--|--|
| **Emitted v1** | yes |
| **Trigger** | Referred user meets qualification rules (see [BUSINESS.md](../business/BUSINESS.md) referral section) |
| **Fan-out** | **All** messenger links for the **referrer** |
| **Follow-up** | `GET /api/referral/rewards-summary` (progress). Plan grant is separate — see `ReferralMilestoneReached`. |

**`data` (contract 10.0.0):**

```json
{
  "referee_id": 88,
  "qualified_count": 3,
  "next_milestone": {
    "milestone_key": "pro",
    "plan_code": "pro",
    "threshold": 5,
    "remaining": 2
  }
}
```

---

### `ReferralMilestoneReached`

| | |
|--|--|
| **Emitted v1** | yes (contract **10.0.0**) |
| **Trigger** | Referrer crosses 5 / 10 / 20 post-cutoff `Rewarded` invites; highest newly crossed plan is activated |
| **Fan-out** | **All** messenger links for the **referrer** |
| **Follow-up** | `GET /api/plans/me`, `GET /api/referral/rewards-summary` |

**`data`:**

```json
{
  "milestone_key": "pro",
  "plan_code": "pro",
  "threshold": 5,
  "qualified_count": 5,
  "duration": "1_month",
  "subscription_id": 123,
  "granted": true,
  "next_milestone": {
    "milestone_key": "plus",
    "plan_code": "plus",
    "threshold": 10,
    "remaining": 5
  },
  "cta_key": "referral.milestone.cta.next_plus"
}
```

Full matrix and UI recipe: [releases/v10.0.0.md](releases/v10.0.0.md).

---

### `WalletBalanceChanged` (not emitted)

Defined in `MemberEventType` but **not dispatched** by core. Retired as a client contract in **7.0.0** — poll `GET /api/plans/me` or bootstrap `subscription` after purchase / reward.

---

### `DiscoveryListRefreshed` (not emitted v1)

Defined in `MemberEventType` but **not dispatched** by core today. Poll `GET /api/discovery/meta` and `GET /api/discovery/list` when the user opens discovery.

### `AiMatchDailyReady`

| | |
|--|--|
| **Emitted v1** | yes (contract 2.7.0) |
| **Fan-out** | All linked messenger platforms + in-app notification on Web |
| **When** | Once per Tehran calendar day at admin-configured time (default 09:00) for every onboarding-complete member |
| **Suggested bot UX** | “Your daily AI matches are ready” with deep link to AI Match UI |

**`data` fields:**

| Field | Type | Description |
|-------|------|-------------|
| `period_id` | string | Tehran calendar date (`YYYY-MM-DD`) |
| `list_size` | integer | Configured list size (default 5) |
| `first_period_free` | boolean | True when this is the member's first-ever AI Match list (rank #1 photo free; other ranks locked) |
| `preview` | string | Short notification body for push/bot copy |

Core pre-generates today's list before emitting this event. Idempotent per `(user, period_id)`. Delivery is also gated by `ai_match_reminder_interval_days` (default **3** Tehran calendar days between successful reminders; contract **5.11.0**).

---

### `OnboardingIncompleteReminder`

| | |
|--|--|
| **Emitted v1** | yes (contract **5.20.0**) |
| **Fan-out** | All linked messenger platforms + in-app notification on Web |
| **When** | For Active members with `onboarding_completed = false`, starting `onboarding_incomplete_reminder_delay_hours` (default **24**) after `users.created_at`, then every `onboarding_incomplete_reminder_interval_hours` (default **24**) up to `onboarding_incomplete_reminder_max_repeats` (default **3**). Disabled via `onboarding_incomplete_reminder_enabled`. |
| **Suggested bot UX** | Send `data.body` with an inline Mini App button labeled `data.button_text` that opens the Mini App root |

**`data` fields:**

| Field | Type | Description |
|-------|------|-------------|
| `body` | string | Admin-authored reminder message (required for delivery) |
| `button_text` | string | Admin-authored Mini App button label |
| `reminder_index` | integer | 1-based send number for this member |
| `max_repeats` | integer | Configured maximum sends |
| `preview` | string | Same as `body` (push / in-app preview) |
| `is_test` | boolean | Present (`true`) only for admin panel test sends; omit/false for production cron |

Idempotent via `member_notifications` count for this event type (excluding `is_test` rows). Empty `body` skips send.

---

### `LikedYou`

| | |
|--|--|
| **Emitted v1** | yes (contract 2.30.0; `from_display_name` from **3.2.0**) |
| **Fan-out** | All linked messenger platforms + in-app notification on Web |
| **When** | Another member sends a **one-way** like (no mutual match yet). Mutual likes emit `LikesMatched` instead (5.11.0). |
| **Suggested bot UX** | Include the liker’s display name (same as Mini App likes cards); deep-link to likes inbox. Unlock still gates full photo clarity / profile actions. |

**`data` fields:**

| Field | Type | Description |
|-------|------|-------------|
| `like_id` | integer | Received like id for unlock |
| `from_user_id` | integer | Liker user id |
| `from_display_name` | string \| null | Liker display name (contract **3.2.0**; may be null) |
| `preview` | string | Short notification body for push/bot copy |

---

### `LikesMatched`

| | |
|--|--|
| **Emitted v1** | yes (contract **5.11.0**) |
| **Fan-out** | All linked messenger platforms + in-app notification on Web |
| **When** | Mutual like completes — emitted only to the member who **received** the second like |
| **Suggested bot UX** | Deep-link to `chat_session_id` DirectChat; do not also treat this as `LikedYou` |

**`data` fields:**

| Field | Type | Description |
|-------|------|-------------|
| `like_id` | integer | Completing like id |
| `from_user_id` | integer | Member who sent the second like |
| `from_display_name` | string \| null | That member’s display name |
| `chat_session_id` | integer \| null | DirectChat session id |
| `preview` | string | Short notification body for push/bot copy |

---

### `ProfileViewed`

| | |
|--|--|
| **Emitted v1** | yes (contract **6.9.0**) |
| **Fan-out** | All linked messenger platforms + in-app notification on Web |
| **When** | Another member records a **first** view of this member’s single profile (`POST /profile-views`). Revisits of the same pair do **not** re-emit. |
| **Suggested bot UX** | Anonymous copy — deep-link to profile-views inbox / Mini App. Do **not** put the viewer’s name in the push (unlock reveals who). |

**`data` fields:**

| Field | Type | Description |
|-------|------|-------------|
| `profile_view_id` | integer | Received view id for unlock |
| `from_user_id` | integer | Viewer user id |
| `preview` | string | e.g. `Someone viewed your profile — open the app to see who` |

---

### `AdminMessage`

| | |
|--|--|
| **Emitted v1** | yes (contract **5.5.0**) |
| **Fan-out** | Recipient’s **active platform** messenger link only (skipped if `Web` or no link) |
| **When** | Admin panel single-user send or system broadcast delivery |
| **Suggested bot UX** | Deliver `body` as a bot message; if `media_url` present, send photo/video with caption |

**`data` fields:**

| Field | Type | Description |
|-------|------|-------------|
| `body` | string | Plain text body (also used as media caption) |
| `media_kind` | `Image` \| `Video` \| omitted | Present when media attached |
| `media_url` | string \| omitted | Signed HTTPS URL Telegram can fetch |
| `broadcast_id` | integer \| omitted | Present for bulk broadcasts |

Does **not** bump `last_active_at`.

---

### `AdminLoginOtp`

| | |
|--|--|
| **Emitted v1** | yes (contract **6.1.0**) |
| **Fan-out** | The **exact** platform + `external_user_id` used on `POST /api/admin/auth/otp/send` |
| **When** | An admin requests a login OTP for a linked messenger identity |
| **Suggested bot UX** | Deliver `code` as a short bot message (include expiry if useful). Do not log the code to shared channels. |

**`data` fields:**

| Field | Type | Description |
|-------|------|-------------|
| `code` | string | 5-digit one-time code |
| `expires_at` | string (ISO-8601) | When the code expires |

---

## Appendix C: system_event strings

Not a PHP enum — free-form string on system chat messages. Delivered inside `ChatMessageReceived` when `content_type` is `System`.

| Value | When | Suggested bot UX |
|-------|------|------------------|
| `MatchFound` | Random match paired | Banner / “You have a new match”; link to session |
| `MatchedViaLike` | Mutual like match | Prefer `metadata.body_fa` / `body_en` (Jalali `{date}`); open DirectChat |
| `DirectChatAccepted` | Recipient accepted pending DirectChat gate (5.21.0) | Prefer `metadata.body_fa` / `body_en` (same like-match copy); **do not** show like-match heart (`matched_via_like` stays false) |
| `Unmatched` | Partner unmatched (5.11.0) | Prefer `metadata.body_fa` / `body_en`; disable send; session is Ended |
| `Blocked` | Partner blocked you (5.19.0) | Prefer `metadata.body_fa` / `body_en`; disable send; session is Ended; freeze inbound merges |
| `ProfileShared` | `POST /api/chat/share-profile` in random chat | Show partner’s extended profile card |

Optional `body` may contain human-readable text; prefer `system_event` for branching logic.

---

## Appendix D: member_sync validation

Applies to `member_sync` in any integration-authenticated request body and to `PUT /api/account/platform-sync`. Register vs sync merge rules: §8.

| Field | Rules |
|-------|-------|
| `external_user_id` | Required on platform-sync route; string, max 255 |
| `member_sync` | Optional object |
| `member_sync.profile_snapshot` | Optional object; only keys in §8 |
| `profile_snapshot.display_name` | Optional string, max 255 |
| `profile_snapshot.gender` | Optional string, max 16; use `Gender` enum values |
| `profile_snapshot.birth_date` | Optional date, must be before today |
| `profile_snapshot.bio` | Optional string, max 2000 |
| `profile_snapshot.avatar_ref` | Optional string, max 512 (URL or path stored as platform avatar) |
| `member_sync.metadata` | Optional object; any JSON keys |
| `member_sync.referral_code` | Optional string, max 16; **register only** — attaches referrer on first `(platform, external_user_id)` create. Ignored on later syncs. Invalid codes are ignored (same as Web signup). |

Invalid snapshot keys are not validated beyond the above — unknown keys in `profile_snapshot` may be stored in the platform row JSON.

---

## Appendix E: Error catalog

### Response shapes

Business-rule and middleware errors return a stable **`code`** string plus a human-readable English **`message`** fallback. Prefer **`code`** for bot copy and localization; treat **`message`** as diagnostic text only.

**Business rule (422):**

```json
{
  "message": "Please complete your profile setup before joining random match.",
  "code": "matching.onboarding_required"
}
```

With interpolation params (when applicable):

```json
{
  "message": "You have too many pending chat requests.",
  "code": "chat_request.pending_limit",
  "params": { "max": 3 }
}
```

**Plan quota exceeded (429):**

```json
{
  "message": "You have used all of this feature on your current plan.",
  "code": "plan.quota_exceeded",
  "params": { "feature": "like_send", "limit": 10, "used": 10, "remaining": 0 }
}
```

**Plan access denied (403):**

```json
{
  "message": "Your current plan does not include this feature.",
  "code": "plan.access_denied",
  "params": { "feature": "direct_message" }
}
```

**Account inactive (403):**

```json
{
  "message": "Your account has been suspended.",
  "code": "account.suspended",
  "account_status": "Suspended"
}
```

**Unauthenticated (401):**

```json
{
  "message": "Please sign in to continue.",
  "code": "auth.unauthenticated"
}
```

**Validation (422)** — Laravel shape; field messages follow `Accept-Language` when you send `Accept-Language: fa` or `en`:

```json
{
  "message": "The phone number field is required.",
  "errors": {
    "phone": ["The phone number field is required."]
  }
}
```

Validation responses do **not** include `code`; map `errors.{field}` or display the first field message.

### HTTP status summary

| HTTP | When | Response shape |
|------|------|----------------|
| 401 | Missing/invalid `platform_secret` or missing `X-Acting-External-User-Id` | `{ "message", "code": "auth.unauthenticated" }` |
| 403 | `account_status` is `Suspended` or `Banned` | `{ "message", "code": "account.suspended" \| "account.banned", "account_status" }` |
| 403 | Plan does not include the feature | `{ "message", "code": "plan.access_denied", "params": { "feature" } }` |
| 429 | Plan quota used up | `{ "message", "code": "plan.quota_exceeded", "params": { "feature", "limit", "used", "remaining" } }` |
| 422 | Validation | `{ "message", "errors": { field: [strings] } }` |
| 422 | Business rule | `{ "message", "code", "params"? }` |
| 500 | `X-Acting-User-Id` set but user not linked to your platform | Server error — avoid in production |

Canonical codes are defined in core as `App\Support\ApiErrorCode` (mirrored in [swagger.yaml](../openapi/swagger.yaml) `ErrorMessage` schema).

### Error codes (business rules)

| Code | Typical trigger |
|------|-----------------|
| **Auth & account** | |
| `auth.unauthenticated` | Missing/invalid bearer token or acting-user header |
| `auth.integration_required` | `POST /realtime/token` or `POST /account/member-token` called without platform integration secret |
| `account.invalid_platform` | Invalid `X-Platform` header or WS RPC `platform` value on Sanctum member request |
| `auth.insufficient_token_scope` | Realtime bridge token used on a non-realtime member REST route |
| `auth.registration_expired` | Web phone registration session expired (web auth only) |
| `auth.phone_exists` | Phone already registered (web auth only) |
| `auth.verification_code_expired` | OTP expired or not found (web auth only) |
| `auth.too_many_verification_attempts` | Too many wrong OTP attempts (web auth only) |
| `account.suspended` | Member account suspended |
| `account.banned` | Member account banned |
| `account.deleted` | Member account soft-deleted |
| `account.deletion_confirmation_invalid` | Self-delete confirmation ≠ `حذف` (contract 6.7.0) |
| `account.deletion_survey_incomplete` | Missing answers for active exit-survey questions |
| `account.deletion_survey_invalid_answer` | Invalid option / free-text / scale answer |
| `account.deletion_admin_forbidden` | Admin account cannot self-delete |
| `account.platform_not_linked` | Active platform not linked to account |
| **Plans** | |
| `plan.access_denied` | Feature off for this plan (HTTP 403; `params.feature`) |
| `plan.quota_exceeded` | Quota used up (HTTP 429; `params.feature`, `limit`, `used`, `remaining`) |
| `plan.inactive` | SKU / plan price deactivated |
| **Payment (plan purchase)** | |
| `payment.amount_too_low` | Computed final price below gateway minimum (`params.min_amount_irr`) |
| `payment.gateway_error` | Gateway invoice creation failed |
| **AI onboarding** | |
| `onboarding.already_completed` | Onboarding API called after completion |
| `onboarding.no_session` | Message/photo/feedback without `POST /ai-onboarding/start` |
| `onboarding.requirements_not_met` | `POST /ai-onboarding/complete` while gates remain |
| `onboarding.photo_face_missing` | Uploaded photo rejected (no face) |
| `onboarding.photo_not_skippable` | Skip photo when step is mandatory |
| `onboarding.photo_not_active` | Photo upload/skip when photo step inactive (including tag-restart sessions) |
| `onboarding.tag_restart_not_available` | Self-serve tag restart quota already used |
| `onboarding.tag_restart_not_completed` | Restart before initial onboarding is complete |
| `onboarding.forced_reonboarding_not_completed` | Admin force before initial onboarding is complete |
| `location.invalid_city` | Unrecognized or too-short city name during onboarding |
| **Random match** | |
| `matching.already_in_queue` | Already searching in queue |
| `matching.onboarding_required` | Join queue before onboarding complete |
| `matching.display_name_required` | Admin eligibility requires display name |
| `matching.gender_required` | Admin eligibility requires gender |
| `matching.birth_date_required` | Admin eligibility requires birth date |
| `matching.photo_face_required` | Primary photo with face required |
| `matching.gender_required_no_filters` | Join without filters but gender unset |
| `matching.invalid_reveal_session` | Reveal on invalid/inactive session |
| **Chat requests** | |
| `chat_request.self` | Request to self |
| `chat_request.already_exists` | Pending outgoing request already exists |
| `chat_request.pending_limit` | Outgoing pending cap reached (`params.max`) |
| `chat_request.not_pending` | Accept/reject on non-pending request |
| `chat_request.only_sender_cancel` | Non-sender tried to cancel |
| `chat_request.cannot_cancel` | Request no longer cancellable |
| `chat_request.not_participant` | Actor not part of request |
| `chat_request.only_recipient` | Non-recipient tried accept/reject |
| **Likes** | |
| `like.self` | Like yourself |
| `like.already_liked` | Already liked this member |
| `like.not_found` | Unlock target like missing or not owned |
| `like.already_unlocked` | Like already unlocked |
| **Profile views** | |
| `profile_view.self` | Record a view of your own profile |
| `profile_view.not_found` | Unlock target view missing or not owned |
| `profile_view.already_unlocked` | Profile view already unlocked |
| **Chat & media** | |
| `chat.not_participant` | Not a session participant |
| `chat.cannot_send` | Session not active for sending |
| `chat.cannot_share_profile` | Profile share not allowed in session |
| `chat.profile_share_random_only` | Profile share outside random match |
| `chat.invalid_reply` | Invalid `reply_to_message_id` |
| `chat.cannot_react_system` | Reaction on system message |
| `chat.cannot_delete_others` | Delete another user's message |
| `chat.cannot_delete_system` | Delete system message |
| `chat.cannot_edit_others` | Edit another user's message |
| `chat.cannot_edit_system` | Edit system message |
| `chat.cannot_edit_content_type` | Edit non-text / non-media message |
| `chat.edit_window_expired` | Edit after 48h window |
| `chat.edit_body_required` | Empty edit body |
| `chat.message_not_found` | Message missing for delete/edit |
| `chat.invalid_read_cursor` | Invalid read cursor |
| `chat.no_inbox_entry` | Inbox row missing for session |
| `chat.media_too_large` | Upload exceeds size limit — [Appendix F](#appendix-f-media-limits) |
| `chat.media_type_not_allowed` | MIME not allowed — [Appendix F](#appendix-f-media-limits) |
| **Direct chat** | |
| `direct_chat.self_message` | DM to self |
| `direct_chat.not_pending` | Accept/reject when gate is not pending (5.21.0) |
| `direct_chat.only_recipient` | Non-recipient called accept/reject (5.21.0) |
| `direct_chat.awaiting_acceptance` | Normal chat send / WS while gate pending (5.21.0) |
| `direct_chat.declined` | Further DM after recipient rejected (5.21.0) |
| **Discovery & safety** | |
| `discovery.load_in_order` | Unused (contract **5.26.0** — pagination is free; skipped pages return empty items) |
| `discovery.cannot_report_self` | Self-report |
| `discovery.already_reported` | Reporter already has an `Open` report against this member (contract **5.18.0**) — treat as a completed flow, not a failure |
| `discovery.cannot_seen_self` | `POST /discovery/seen` with the viewer's own id (contract **8.0.0**) |
| `safety.cannot_block_self` | Block self |
| `safety.blocked` | Action blocked by member block |
| **Profile** | |
| `profile.field_locked` | Verified member changing locked field (`params.field`) |
| `profile.city_province_mismatch` | City not in selected province |
| `profile.max_photos_reached` | Profile photo limit (`ai_onboarding_max_photos`); `POST /profile/photos` batch rejected atomically |
| `profile.photo_not_found` | Photo id not owned by member (delete / set-primary / reorder) |
| `profile.no_face_detected` | Gallery or avatar upload failed MediaPipe face gate (5.22.0); nothing stored |
| `profile.photo_order_invalid` | `PUT /profile/photos/reorder` `order` is not the full permutation of the member's photo ids |
| **Referral & verification** | |
| `referral.already_applied` | Referral code already used |
| `referral.invalid_code` | Unknown referral code |
| `referral.self_referral` | Own referral code |
| `referral.grace_expired` | Referral window closed |
| `verification.already_verified` | Already verified |
| `verification.failed` | KYC check failed |
| **Anonymous link** | |
| `anonymous_link.self_message` | Message own link |
| `anonymous_link.not_allowed` | No access to message |
| `anonymous_link.block_target_required` | Block without target |
| `anonymous_link.sender_blocked` | Sender blocked by recipient |
| `anonymous_link.invalid_thread` | Not an anonymous-link session |
| `anonymous_link.no_access` | No access to thread |

Codes `auth.admin_required`, `auth.admin_login_not_found`, `auth.admin_already_admin`, `auth.cannot_revoke_last_admin`, `ai_onboarding.no_default`, and `ai_onboarding.step_not_found` are **admin API only** — integrators will not see them on member routes (except bots delivering `AdminLoginOtp`, which never call those admin endpoints).

### Common 422 cases for integrators

| Action | Code(s) | Notes |
|--------|---------|-------|
| `POST /api/random-match/join` | `matching.already_in_queue`, `matching.onboarding_required`, `matching.gender_required_no_filters`, `matching.display_name_required`, `matching.gender_required`, `matching.birth_date_required`, `matching.photo_face_required` | Join is free (FeatureGate). Historical 402 `wallet.insufficient_balance` is gone. |
| `POST /api/random-match/join` (filters) | `matching.birth_date_required` | Age filter without member `birth_date` |
| `POST /api/chat-requests` | `chat_request.pending_limit`, `chat_request.self`, `chat_request.already_exists`, `safety.blocked` | Check `GET /chat-requests/pending` → `limits.can_send` |
| `POST /api/direct-chat/messages` | `direct_chat.self_message`, `direct_chat.declined`, `direct_chat.awaiting_acceptance`, `safety.blocked`, `plan.access_denied`, `plan.quota_exceeded` | |
| `POST /api/direct-chat/sessions/{id}/accept` | `direct_chat.not_pending`, `direct_chat.only_recipient` | |
| `POST /api/direct-chat/sessions/{id}/reject` | `direct_chat.not_pending`, `direct_chat.only_recipient` | |
| `POST /api/chat/messages` | `chat.not_participant`, `chat.cannot_send`, `chat.invalid_reply`, `direct_chat.awaiting_acceptance`, `safety.blocked` | |
| `POST /api/chat/media` | `chat.media_too_large`, `chat.media_type_not_allowed` | [Appendix F](#appendix-f-media-limits) |
| `POST /api/ai-onboarding/messages` | `onboarding.already_completed`, `onboarding.no_session`, `location.invalid_city` | Send `Accept-Language: fa` for localized assistant replies |
| `POST /api/ai-onboarding/photos` | `onboarding.photo_face_missing`, `onboarding.photo_not_active` | |
| `POST /api/ai-onboarding/photos/skip` | `onboarding.photo_not_skippable`, `onboarding.photo_not_active` | |
| `POST /api/ai-onboarding/complete` | `onboarding.requirements_not_met` | Poll `missing_requirements` on status first |
| `GET /api/discovery/list` | — | Pagination is free (contract **5.26.0**); volume capped by `discovery_profiles` (`plan.quota_exceeded`) |
| `PUT /api/account/platform-sync` | *(validation)* | Missing `external_user_id`; invalid snapshot fields |

**Integrator pattern:** on non-2xx, read `code` when present → map to localized bot text; for **`plan.access_denied` (403)** / **`plan.quota_exceeded` (429)**, open the plans screen; for validation **422**, use `errors` or localized `message`. Historical `wallet.insufficient_balance` (402) is not returned after **7.0.0**.

---

## Appendix F: Media limits

From core config (`nahsenas.chat_media`). Applies to `POST /api/chat/media` and outbound `media_url` TTL.

### Max upload size

| `media_kind` | Max bytes |
|--------------|-----------|
| `Image` | 52,428,800 (50 MiB) |
| `Voice` | 52,428,800 (50 MiB) |
| `Video` | 52,428,800 (50 MiB) |
| `Document` | 52,428,800 (50 MiB) |

**Profile / onboarding photos** (`POST /api/profile/photos`, `POST /api/ai-onboarding/photos`): **26,214,400 (25 MiB)** per file (`nahsenas.profile_photos.max_bytes`).

**Image compression on store (v4.2.0+):** JPEG/PNG/WebP (and non-animated GIF) are downscaled to max edge **2048px** and re-encoded (WebP preferred, else JPEG, quality ~80) before disk write. JPEG EXIF Orientation is applied before resize/encode so stored pixels are upright (EXIF is not preserved on the output). Animated GIF is stored as uploaded. `size_bytes` / `mime_type` on the upload response reflect the **stored** file. Voice / video / document are not transcoded. Config: `nahsenas.image_compression` (`enabled`, `max_edge`, `quality`).

### Allowed MIME types

| `media_kind` | MIME types |
|--------------|------------|
| `Image` | `image/jpeg`, `image/png`, `image/webp`, `image/gif` |
| `Voice` | `audio/ogg`, `audio/opus`, `audio/mpeg`, `audio/mp4` |
| `Video` | `video/mp4`, `video/webm`, `video/quicktime` |
| `Document` | `application/pdf`, `application/msword`, `application/vnd.openxmlformats-officedocument.wordprocessingml.document`, `text/plain`, `audio/mpeg`, `audio/mp4` |

### Signed URLs

- Normal media TTL is controlled by admin **Settings → Chat** (`chat_media_signed_url_expiry_enabled`, `chat_media_signed_url_ttl_hours`). Default: expiry enabled, **1 hour**.
- Bootstrap env fallbacks: `NAHSENAS_CHAT_MEDIA_SIGNED_URL_EXPIRY_ENABLED` (default `true`), `NAHSENAS_CHAT_MEDIA_SIGNED_URL_TTL` seconds (default `3600`).
- When expiry is disabled, new URLs use `expires=0` (signature-only, no time limit).
- Timed/view-once open-state short TTL (30s) remains env-only (`NAHSENAS_CHAT_MEDIA_TIMED_VIEW_URL_TTL`) — not admin-configurable.
- Outbound: deliver via messenger send-by-URL **before** expiry when enabled; if expired, mint fresh URLs via `POST /api/chat/media/urls` or full `ChatMessage` from send/reaction endpoints.
- **Image thumbnails (v2.12.1):** server generates `chat_media/thumbs/{uuid}.webp` on upload (GD; skipped for animated GIF). Config: `nahsenas.chat_media.thumbnail` (`enabled`, `max_width` default 480, `quality` default 82). Legacy images without thumbs return `thumbnail_url: null`; use `media_url` fallback.

### Inbound (messenger → core)

Reject or ignore unsupported update types: stickers, locations, polls, contacts, etc. Map supported attachments to `MediaKind` per §13 media recipe.

---

## Appendix G: Feature integration recipes

Short flows for APIs listed in §16 without full guidance elsewhere.

### AI onboarding for bots

Required for every new messenger member — full contract in [§2.1](#21-ai-onboarding-required-for-new-members).

1. After first `GET /api/account/me` register, check `onboarding_completed`.
2. If `false`, call `POST /api/ai-onboarding/start` and render `messages` / `last_reply` in the chat UI.
3. Drive turns with `POST /api/ai-onboarding/messages` for base data, location, and tag-collection phases — branch on `conversation_phase`, `quick_replies`, `awaiting_location_confirmation`, and `photo_step_active`.
4. Base-data phases (`base_data_display_name`, `base_data_gender`, `base_data_birth_date`) expect a free-text reply. Display name must be **3–64** characters after trim (contract **5.10.0+**). The backend skips any step whose field is already filled by `member_sync`, so you may not see all three.
5. Tag blocks (`self_tags_life_values`, `desired_tags_appearance`, `desired_tags_preferences`): keep sending `/messages` until the block’s tag types drop out of `missing_requirements`. Empty tag extraction re-asks on the same block — do not treat the user as ready for match preview early.
6. Photo step (only when `photo_step_active: true`): download one or more files from the messenger API → `POST /api/ai-onboarding/photos` with `photos[]` (stable order). Inspect **both** `photos` (keep) and `rejected[]` (delete messenger copies for those `index` values; prompt re-send only for rejects). Optional skip: `POST /api/ai-onboarding/photos/skip` when `photo_skippable: true`. Do not use gallery `POST /profile/photos` semantics here (that path is atomic 422 on face fail).
7. Match preview (`match_preview`): show `match_preview.estimate` and each candidate in `match_preview.candidates` (no `match_score`). For **every** candidate, collect like/dislike (optional reason) and call `POST /api/ai-onboarding/match-feedback` (not `/messages`). Poll until `match_preview.feedback.completed` or `match_feedback` is no longer in `missing_requirements`.
8. End drain (`behavior_synthesis`) runs server-side once match preview completes — poll until `profile_text_synthesis_pending` clears and `missing_requirements` is empty.
9. `POST /api/ai-onboarding/complete` → verify `onboarding_completed: true` on member JSON.
10. Enable discovery, random match, and other product menus.

For chat media (not profile photos), use `POST /api/chat/media` per [§13](#13-chat-messaging-contract).

### Mini App — tag onboarding restart (profile screen)

**Optional** — same UX as Web SPA profile ([§2.2](#22-tag-onboarding-restart-profile--mini-app)).

1. On profile load: read `onboarding_tag_restart_available` and `onboarding_tag_restart_used_at` from `GET /api/profile` or `GET /api/account/me` (not from slim `GET /api/miniapp/bootstrap`).
2. Render an always-visible **Restart tag onboarding** row/button on the profile screen.
3. **Disabled** when `!onboarding_tag_restart_available` — show reason per §2.2 table (incomplete / quota used / restart in progress).
4. **Enabled** tap → native confirm modal: one-time only; tags reset; photo and basic profile unchanged.
5. Confirm → `POST /api/ai-onboarding/restart` → refresh cached member/profile → navigate to onboarding chat route.
6. Onboarding chat: reuse §2.1 state machine; **skip** `POST /start` when status is already `InProgress`; branch on `session_kind === tag_restart` to hide photo UI.
7. Poll/drive until `POST /api/ai-onboarding/complete` → `onboarding_completed: true` → return to main shell.
8. Handle `onboarding.tag_restart_not_available` (422) with a toast and refresh profile state.

Bots without a profile screen may omit this surface; webhook-only integrations are unchanged.

### Anonymous link

`ChatProductLine.AnonymousLink` — **not** §13 chat.

1. **Receive:** `AnonymousMessageReceived` webhook → `GET /api/anonymous-link/inbox` or `GET /api/anonymous-link/threads/{session_id}`.
2. **Reply (owner):** `POST /api/anonymous-link/threads/{id}/reply` with `content_type`, `body` / `media_ref`.
3. **Own link:** `GET /api/anonymous-link/my-link` for slug to share.
4. **Blocks:** `POST/GET/DELETE /api/anonymous-link/blocks` — scope `AnonymousLink`, separate from global safety blocks.

### Discovery

1. `GET /api/discovery/meta` — frozen feed. `next_page_coins` is always `0`; `ranking_profile_name` is always `null`; `max_unlocked_page` is the number of pages in the feed (all already open; **0** when `exhausted`). Read **`exhausted`** and **`filters`**. Active: `expires_at` is **null**, `refresh_in_seconds` is **0** (contract **8.0.0**).
2. If `exhausted` → show cooldown until `expires_at`; do not expect new faces; changing filters will not unlock a feed.
3. `GET /api/discovery/list?page=1` — organic feed ranks up to `discovery_max_list_size` (default **200**) for this viewer + filter fingerprint; later pages slice that organic feed. Optional query `age_min`/`age_max`/`province_id` overrides stored filters for that request. Volume is capped by `discovery_profiles`. `charged` is always `false`. Globally blocked members (bidirectional) are stripped from every list response, including cached pages, on the next fetch. Rank: **live PaidBoost** (all eligible, filter-aware, `boost_expires_at DESC`; seen does not block — contract **11.0.1**) → organic: primary+face required → this viewer's Discovery seen hard-excluded (repeats only when nobody unseen remains) → newcomers (zero pending/accepted DirectRequest) → fewer Discovery impressions → `last_active_at DESC`. **No** city/province order. Each card includes **`has_chat`**, **`chat_session_id`**, **`presence`**, **`self_text`** / **`desired_text`**, slim **`own_tags`**. Treat `slot_type` as an open enum (`PaidBoost` \| `Newcomer` \| `ActiveNow` \| `Organic`).
4. On each card actually shown → `POST /api/discovery/seen` `{ "user_id" }` (not `POST /profile-views`; not on list fetch).
5. `PUT /api/discovery/filters` — persist free age (16–80 both bounds) + optional province; all null clears. Invalidates feed caches only when the viewer is **not** exhausted.
6. When the user finishes the deck → `POST /api/discovery/exhausted` (idempotent). Further list/meta return empty `items` + `exhausted: true` until the per-user cooldown ends (default **1440** minutes / 24h), even if filters change.
7. `GET /api/profile/{userId}?context=Discovery` — profile card before request or DM.
8. `POST /api/discovery/report` — report a profile. Only one `Open` report per reporter/target is kept; a repeat submission returns 422 `discovery.already_reported` (contract **5.18.0**) and should be shown as an informational "already reported, under review" state rather than a submit failure.
9. No `DiscoveryListRefreshed` webhook in v1 — refresh meta/list when user opens discovery UI.

### Member search

**Removed in contract 7.0.0.** Do not call `/member-search/*` (404). Use free Discovery filters instead ([Discovery recipe](#discovery) above).

### AI Match

1. `GET /api/ai-match/meta` — period countdown, list size, `first_period_free`. Unlock is **free** (FeatureGate only; no `unlock_profile_coins`).
2. `GET /api/ai-match/list` via **WS RPC** — if **202** (`status: "generating"`), wait for `.AiMatchListUpdated` on the user channel (contract **5.0.0**); do **not** HTTP-poll `poll_after_ms`. Cache the **200** client-side until `expires_at` if desired; do **not** cache errors. Active **DirectChat** partners are excluded; pool-exhausted backfill rows include `ai_match.active_chat_backfill: true` and are free-unlocked.
3. `GET /api/ai-match/profile/{user}` — profile for a list candidate (correct photo visibility).
4. `POST /api/ai-match/unlock` — **free** unlock of locked candidates; refetch list afterward (server clears list Redis cache on unlock).
5. Chat request / DM are **not** blocked by AI Match lock — usual direct-chat rules apply (DM may consume `direct_message` quota). Sending a chat request or opening an Active DirectChat session **free-unlocks** locked list entries for both members.
6. Discovery **includes** today's AI Match candidates (contract **5.26.0**).
7. `GET /api/profile/{user}` — no longer blocks locked AI Match candidates (Discovery context always).
8. On `AiMatchDailyReady` webhook, deep-link to AI Match — list may already be warm from the reminder job.

See [releases/v2.16.0.md](releases/v2.16.0.md) for the async list contract and [releases/v2.19.0.md](releases/v2.19.0.md) for active-chat rules.

### Direct chat vs direct request

| Goal | Flow |
|------|------|
| Request + accept | `POST /api/chat-requests` → webhooks → accept → §13 chat with `session_id` = accept response `chat_session_id` |
| Instant DM | `POST /api/direct-chat/messages` → while pending, more sends via same endpoint (consume `direct_message` quota); recipient accept → §13 free chat. See [§15.1](#151-direct-chat-instant-message) / [releases/v5.21.0.md](releases/v5.21.0.md) |

### Referral

1. `GET /api/referral/code` — share code; response includes `share_urls` per platform (admin templates) and `share_url` for the member's `active_platform`.
2. On first register, pass `member_sync.referral_code` when the user arrived via your deep link ([releases/v2.8.0.md](releases/v2.8.0.md)).
3. `POST /api/referral/apply` — attach referrer within grace window (Web or manual apply).
4. `GET /api/referral/invites` — track invitees.
5. `GET /api/referral/rewards-summary` — milestone progress (5 → Pro, 10 → Plus, 20 → Ultra).
6. On `ReferralQualified` → refresh rewards-summary (progress only). Award timing: admin `referral_award_trigger` (`signup` | `onboarding_started` | `onboarding_completed`).
7. On `ReferralMilestoneReached` → celebrate + CTA (`cta_key`) → `GET /api/plans/me` + rewards-summary. See [releases/v10.0.0.md](releases/v10.0.0.md).

### Verification

1. `POST /api/verification/start` → `POST /api/verification/submit` → `GET /api/verification/status`.
2. KYC document upload is typically Web-first; bots may show status or deep-link to Web.
3. Success may grant verification **plan days** (once per member).

### Safety (global blocks)

- `POST /api/safety/blocks` — block user (`BlockScope.Global`) (contract **5.19.0**).
- Blocks prevent random match pairing, direct requests, direct chat, and chat messages with that user.
- Blocking **Ends** all shared non-Support chat sessions, posts `system_event: Blocked` for the partner, and removes both members from the random-match queue. Actor inbox is kept (unlike Unmatch).
- Discovery list responses omit blocked members on every fetch (cached pages are filtered at serve time).
- `GET /api/safety/blocks`, `DELETE /api/safety/blocks/{userId}`.

**Admin suspend/ban** is separate: sets `account_status` to `Suspended`/`Banned` (all member routes return `403`) and leaves the random-match queue.

### Mini App realtime bridge token recipe

**Required for low-latency chat (contract 2.0.0).** Webhooks remain for background push.

1. User opens Mini App → your backend validates messenger identity (e.g. Telegram `initData`).
2. Backend: `GET /api/integration/contract` (optional) — verify `version` / `realtime_payload_version`.
3. Backend: `POST /api/realtime/token` with §4 integration headers (optional `member_sync`).
4. Return `{ token, expires_at: null, realtime }` to the Mini App — **never** return `platform_secret`. Check `realtime.contract_version`.
5. Mini App: connect Echo/pusher-js to `realtime.host` / `realtime.port` using `realtime.key`.
6. Channel auth: `POST {realtime.auth_endpoint}` with `Authorization: Bearer {token}`.
7. Subscribe: `private-{realtime.user_channel}` **and** `private-session.{sessionId}` when chat is open (**mandatory** for chat UI).
8. Listen on **session** channel: `.ChatMessageReceived` (ephemeral, `id` may be `null`), `.ChatMessagePersisted` (bind `client_message_id` → `id`). On **user** channel: `.ChatMessageSent` (sender ack). Handle `realtime_payload_version: 2` and empty `reactions`.
9. Dedupe by `message_id` **and** `client_message_id` if you also handle §9 webhooks.
10. Optimistic send: generate `client_message_id`; show **sent** after whisper/REST **202** accept; bind `id` on `.ChatMessagePersisted`. Prefer whisper `client-send-message` when WS connected (same JSON as REST send).
11. Local cache: merge poll/history into store; keep ephemeral inbound rows until persist rebind (see [§13.2](#132-ws-first-mini-app-integration-contract-2130)).
12. Client whispers on session channel: `client-send-message`, `client-mark-read`, reactions, media-view, `client-typing`, `client-fetch-messages`. User channel: `client-presence-heartbeat`, `client-fetch-inbox`, `client-member-rpc`, `client-bootstrap-*` while connected.
13. Partner presence: session/inbox `partner.presence` is privacy-redacted; `.UserPresenceUpdated` on `private-user.{id}`; `.TypingUpdated` on session channel.
14. Remint only on rotation / auth failure — bridge tokens do **not** expire (`expires_at: null`, contract **5.0.0**).

### Notifications API

- **Bots:** rely on §9 webhooks for real-time push (queued).
- **Mini Apps:** bridge token + Reverb **WS-first** for chat — [§13.1](#131-websocket-payload-v2-mini-app), [§13.2](#132-ws-first-mini-app-integration-contract-2130), [releases/v2.13.0.md](releases/v2.13.0.md).
- **Web SPA:** Laravel Reverb via Echo — `GET /api/realtime/config`, private channels `user.{id}` and `session.{id}`. The SPA keeps one Echo client across reconnects (deploy/Reverb restart) and deduplicates `POST /api/broadcasting/auth` per socket + channel; see [TECHNICAL.md §27](../engineering/TECHNICAL.md#frontend).
- **`GET /api/notifications`:** in-app notification feed (same events as `member_notifications`); optional poll for history.

### Settings

- `GET/PUT /api/settings`, `GET/PUT /api/notifications/preferences` — member preferences; bots may ignore or mirror in local UX.

### Device geo (contract 11.2.0)

Approximate device location for a future Nearby feature. **Phase 1: store + status only** (no Discovery distance yet).

- Invoke via **`client-member-rpc`** only (`PUT` / `DELETE` / `GET` path `geo/me`). Raw HTTP is retired (410).
- Body upsert: `{ lat, lng, accuracy?, recorded_at? }`. Core quantizes coords, stores geohash, never returns lat/lng.
- Grant → upsert; revoke → delete. Soft rate-limit (~60s unless move &gt; ~1.5 km).
- Separate from onboarding city/province. Full integrator guide: [releases/v11.2.0.md](releases/v11.2.0.md).
- `preferences.online_status_visibility` (`Everybody` default \| `Nobody`) controls whether others see exact online/last-seen or fuzzy buckets only.

---

## Appendix H: Environment and ops

### Integrator service configuration

| Variable | Purpose |
|----------|---------|
| `CORE_BASE_URL` | Nahsenas API base (e.g. `https://api.example.com`) |
| `PLATFORM_SECRET` | Bearer secret from core team |
| Your webhook HTTPS endpoint | Must accept `POST` JSON; return 2xx to ack |

### Core-side (provisioned by core team)

| Variable | Purpose |
|----------|---------|
| `NAHSENAS_{PLATFORM}_INTEGRATION_SECRET` | Validates your inbound API calls |
| `NAHSENAS_{PLATFORM}_WEBHOOK_URL` | Target for outbound webhooks |
| `NAHSENAS_INTEGRATION_WEBHOOK_TIMEOUT` | Default 15s |
| `NAHSENAS_INTEGRATION_WEBHOOK_MAX_ATTEMPTS` | Default 3 retry job attempts |
| `NAHSENAS_REALTIME_BRIDGE_TOKEN_TTL_HOURS` | Bootstrap default bridge token TTL (hours); admin Settings → Integration overrides |

Platforms registered today: `BALE`, `TELEGRAM`, `RUBIKA`.

### Staging

Use staging base URL and secrets from the core team. PHPUnit test secrets: [TESTING.md](../engineering/TESTING.md) — Bale `test-bale-secret`, Telegram `test-telegram-secret`.

### Idempotency

- Store each `event_id` (UUID) after successful processing.
- Safe to return **2xx** on duplicate `event_id` (core retry or your redelivery).
- Fan-out to Bale + Telegram for one user = **two different `event_id` values**.

### Retry (core → you)

1. Sync POST during API request (or match job for `MatchFound`).
2. On timeout or HTTP ≥ 400 → job on `core_integration_webhook_dispatch`.
3. Backoff: **10s, 60s, 300s**; up to **3** attempts; **same `event_id`**.

### Observability

Core metrics: §21. Mirror messenger-side delivery success/latency for end-to-end SLI. See [MONITORING.md](../engineering/MONITORING.md).
