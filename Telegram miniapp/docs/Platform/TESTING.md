# Platform Testing — Contract 5.17.0

> Core schemas: [openapi/swagger.yaml](../Core/openapi/swagger.yaml).
> Release: [v5.0.0](../Core/platform-integration/releases/v5.0.0.md) · [v5.0.1](../Core/platform-integration/releases/v5.0.1.md) · [v5.1.0](../Core/platform-integration/releases/v5.1.0.md) · [v5.4.0](../Core/platform-integration/releases/v5.4.0.md) · [v5.5.0](../Core/platform-integration/releases/v5.5.0.md) · [v5.6.0](../Core/platform-integration/releases/v5.6.0.md) · [v5.7.0](../Core/platform-integration/releases/v5.7.0.md) · [v5.8.0](../Core/platform-integration/releases/v5.8.0.md) · [v5.9.0](../Core/platform-integration/releases/v5.9.0.md) · [v5.10.0](../Core/platform-integration/releases/v5.10.0.md) · [v5.11.0](../Core/platform-integration/releases/v5.11.0.md) · [v5.12.0](../Core/platform-integration/releases/v5.12.0.md) · [v5.13.0](../Core/platform-integration/releases/v5.13.0.md) · [v5.14.0](../Core/platform-integration/releases/v5.14.0.md) · [v5.15.0](../Core/platform-integration/releases/v5.15.0.md) · [v5.16.0](../Core/platform-integration/releases/v5.16.0.md) · [v5.17.0](../Core/platform-integration/releases/v5.17.0.md).

## Focus areas (5.0.0–5.17.0)

| Area | What to verify |
|------|----------------|
| Contract pin | FE + PHP + env = `5.17.0` |
| Chat Persisted | Merge `body`/content from `.ChatMessagePersisted`; no empty Text stub; entry-sync on miss (**5.17.0**) |
| Break | Settings toggle → `PUT /settings` `break_enabled`; bootstrap profile flag (**5.13.0**) |
| Discovery Boost | Profile + discovery promo → `POST /discovery/boost`; timer from `boost_expires_at`; cost from `coin_costs.discovery.boost` (**5.13.0**) |
| RPC client | Product paths whisper `client-member-rpc` with `platform: telegram`; allowlist stays HTTP + `X-Platform` |
| Queue | Disconnect → enqueue RPC → reconnect → flush; never REST fallback |
| Bootstrap | Parallel `client-bootstrap-*`; gate on `onboarding_completed`; `photos[]` on profile; gender-resolved DM `coin_costs` (5.8) |
| Auth token | Durable localStorage reuse across WebView opens; remint on missing / identity mismatch / 401; BFF token map forever |
| Cold start order | Auth → Echo ready → referral grace (WS) → bootstrap slices |
| AI Match | 202 → `.AiMatchListUpdated` (no poll) |
| Chat | WS-only inbox/messages/edit/delete; soft-delete chat (`client-delete-chat` / `.ChatSessionDeleted`) |
| Mute | Inbox + thread mute/unmute; `is_muted` on inbox rows (5.6) |
| Optimistic merge | List/fetch rows with `client_message_id` rebind optimistic locals without content heuristic (5.7) |
| AdminMessage | Bot delivers text / photo / video caption webhooks (5.5) |
| AdminLoginOtp | Bot delivers admin panel OTP to Telegram chat id (6.1); code not logged |
| Discovery | Order-only demotion from Core (5.9); same list schema; optional `PaidBoost` on page 1 (5.13) |
| Display name | Edit profile + onboarding reject trimmed length &lt; 3; Telegram-name confirm skipped when &lt; 3 (5.10) |
| LikesMatched bot | Three Telegram messages + chat deep link; mutual match does **not** emit `LikedYou` (5.11) |
| LikesMatched in-app | `.MemberNotificationReceived` toast opens `chat_session_id` (5.11) |
| Unmatch | Thread menu → confirm → RPC; actor leaves inbox; partner sees `Unmatched` system line; composer locked (5.11) |
| Block freeze | Block → local Ended + freeze gate; partner `Blocked` system line; no inbound merges after freeze (5.19) |
| Socket banner | Hidden when connected; visible when disconnected; brief OK after reconnect |
| Onboarding JSON | FE WS RPC for status/start/messages/skip/complete/match-feedback/full-restart |
| TG photo helpers | `telegram-check` / `telegram-import` never call Core `GET /ai-onboarding/status`; import uses multipart only; empty degrade has no nested status |
| Referral grace | Auth mint uses `member_sync.referral_code` only; returning grace is FE WS `POST /referral/apply` |
| Support contact | Arms bot hand-off without Core `GET /support/session` |
| Chat quick-reply | `ChatMessageReceived` «پاسخ دادن» → compose → Core `POST /chat/messages` with `reply_to_message_id`; cancel via «لغو پاسخ» or `/…` |
| BotProduct preview | `TELEGRAM_BOT_PREVIEW_CHAT_IDS` multi-id allowlist kept; own profile photo+coins+tags; edit except tags; هم‌استانی province-only; search cards show tags |
| Dead code | Unused MiniApp Core product JSON proxies removed from onboarding BFF |
| Primary-face (7.3.0) | Entry modal every Mini App open when `!primary_face_ready`; soft-gate social actions; telegram-import soft-accepts no-face; telegram-check still face-only; skip hidden; primary upload `POST /profile/photos/primary` |

## Vitest

- `platform/api` RPC vs HTTP allowlist + queue; durable token remint skip after session wipe
- Bootstrap / onboarding gate slice assembly; cold-start auth→Echo before referral grace
- `primary_face_ready` bootstrap mapping; entry/action gates; gallery primary vs secondary upload endpoints
- `aiMatchApi` 202 → event settle
- Chat PreferWs removal (WS-required helpers)
- `mergeMessagesById` prefers list `client_message_id` (5.7); content heuristic only when absent

## PHPUnit

- Auth mint still HTTP S2S; no Platform `POST /referral/apply`; `MiniAppTokenService` remembers forever
- Onboarding base-data route removed or no longer calls retired Core HTTP
- Photo telegram-check/import never hit `/ai-onboarding/status`
- Photo telegram-import still multipart to `/ai-onboarding/photos`
- `AiOnboardingService` import soft-accepts no-face; telegram-check still hides clean no-face
- `ProfilePhotoClient::uploadPrimaryPhoto` hits `/api/profile/photos/primary`
- Bot onboarding skip is hidden; `onboarding.photo_not_skippable` copy; complete nudge when `!primary_face_ready`
- Bot profile `no_face_detected` / discovery `primary_face_required` Persian copy
- `DeliverAdminMessageHandler` text / photo / video caption
- `DeliverAdminLoginOtpHandler` sends OTP code (skips when missing)
- `DeliverLikesMatchedHandler` sends three messages; third has chat keyboard when `chat_session_id` present
- Tests for deleted dead services removed

## Contract 7.3.0 primary-face checklist

| Surface | Expect |
|---------|--------|
| telegram-check | Clean no-face Telegram photos hidden from suggestions |
| telegram-import | No-face gallery/TG photos persist; response never `face_preflight_rejected` |
| Onboarding complete | ≥1 photo required; face / primary not required; skip control hidden |
| Bootstrap | Maps `primary_face_ready`; entry modal on every Mini App open when false (skip `startParam=edit`) |
| Edit gallery | Large primary slot; secondaries around it; primary → `/profile/photos/primary`; secondary → `/profile/photos`; no delete on primary |
| Social gates | Like / DM / profile-view / RM / AI Match / TagPair open the same modal before Core |
| 422 handler | `profile.primary_face_required` (and deprecated matching code) opens the modal |
| Bot onboarding | Soft-accept; advance without `primary_photo`; skip callback → `onboarding.photo_not_skippable` copy; no skip button |
| Bot profile / search | Primary upload hits `/profile/photos/primary`; `primary_face_required` Persian toast + Mini App CTA |

## Manual smoke

| Flow | Expect |
|------|--------|
| Cold start | Reuses stored token when present; Echo before grace/slices; WS banner quiet when connected → discovery loads |
| Airplane mode | Banner shows disconnected; actions queue; reconnect shows OK then hides |
| AI Match generating | Spinner until `.AiMatchListUpdated` |
| Onboarding photo step | Telegram profile tiles load; Confirm uploads; onboarding advances |
| Gallery-only Confirm | Multipart succeeds without 410 retired message |
| Mute conversation | Inbox/thread mute suppresses bot alerts; live chat still delivers |
| Optimistic send + reopen | Thread list binds via `client_message_id` (no duplicate bubble) |
| Short display name | Edit profile / onboarding reject names under 3 chars; short Telegram first name skips confirm |
| One-way like | Bot `LikedYou` only; no three-message match sequence |
| Mutual like (receiver) | Bot: `🎉` then `💞` then congrat + «شروع گفتگو»; Mini App toast → chat |
| Mutual like (liker) | Existing MatchCelebrationBanner unchanged |
| Unmatch | Confirm → leave thread; partner composer locked + `Unmatched` system line |
| Block | Confirm → blocked banner; in-flight peer messages do not appear after freeze; partner sees `Blocked` |
