# Integration contract versioning

| | |
|---|---|
| **Audience** | Platform integration teams (Bale, Telegram, Rubika, …) |
| **Companion** | [PLATFORM_INTEGRATION.md](PLATFORM_INTEGRATION.md), [RELEASE_NOTES.md](RELEASE_NOTES.md), [../openapi/swagger.yaml](../openapi/swagger.yaml) |

---

## 1. What is versioned?

The **integration contract** is semver (`MAJOR.MINOR.PATCH`) and tracks changes that affect **your integration service or Mini App client** — not every core deploy.

| Version part | Meaning | Integrator action |
|--------------|---------|-------------------|
| **MAJOR** | Breaking change (WS payload, webhook semantics, required headers) | **Must** update before production cutover |
| **MINOR** | Backward-compatible feature (new optional API, new webhook field) | Optional upgrade |
| **PATCH** | Documentation or non-behavioral clarification | No code change |

This is **separate** from OpenAPI `info.version` in swagger (kept aligned on major releases).

---

## 2. Current version

| Field | Value |
|-------|-------|
| **Contract version** | `11.2.0` |
| **Minimum supported integrator contract** | `1.0.0` (webhook-only bots) |
| **Realtime WS payload version** | `2` |

Discover at runtime:

```http
GET /api/integration/contract
```

No authentication required. Response includes `version`, `min_supported`, `realtime_payload_version`, `release_notes_url`, and `required_actions`.

Also embedded in `GET /api/realtime/config` and bridge token mint (`contract_version`, `realtime_payload_version`).

---

## 3. Request header (optional)

```http
X-Contract-Version: 2.8.1
```

Send on integration-authenticated API calls when your service targets a specific contract. Core logs mismatches to the integration log channel in v2.0.0; hard rejection may be added in a future major.

---

## 4. Compatibility matrix

| Your integration | Contract 1.x (webhook-only) | Contract 2.0.0 | Contract 2.13.0 (WS-first send) |
|------------------|----------------------------|----------------|-------------------------------|
| Bot UI via webhooks only | Supported | **No change required** | **No change required** (webhooks after persist) |
| Mini App with WS chat UI | Works but high latency | **Update required** — [v2.0.0](releases/v2.0.0.md) | **Update required** if send expects **201** `id` — [v2.13.0](releases/v2.13.0.md) |
| Hybrid (WS + webhook) | Supported | Dedupe by `message_id`; WS-first for open sessions | Dedupe by `message_id` **and** `client_message_id`; ephemeral + persist rebind; WS persist inline in Reverb handler, REST persist is queued |

---

## 5. Deprecation policy

- **MAJOR** releases: previous major supported for at least one release cycle; breaking changes documented in [RELEASE_NOTES.md](RELEASE_NOTES.md).
- **WS payload versions**: clients should read `realtime_payload_version` on every `.ChatMessageReceived` / `.ChatMessageSent` event.
- **Webhook envelope**: unchanged in 2.0.0 (full message fields in `data`).

---

## 6. Related documents

| Document | Purpose |
|----------|---------|
| [RELEASE_NOTES.md](RELEASE_NOTES.md) | Changelog index |
| [releases/v11.2.0.md](releases/v11.2.0.md) | Contract 11.2.0 details (member device geo storage via client-member-rpc) |
| [releases/v11.1.0.md](releases/v11.1.0.md) | Contract 11.1.0 details (admin locations catalog; admin SPA only) |
| [releases/v11.0.0.md](releases/v11.0.0.md) | Contract 11.0.0 details (profile completion badge v2; no reward) |
| [releases/v10.0.0.md](releases/v10.0.0.md) | Contract 10.0.0 details (referral milestone plan rewards) |
| [releases/v9.0.0.md](releases/v9.0.0.md) | Contract 9.0.0 details (plan policy overhaul + 24h Discovery clocks) |
| [releases/v8.0.0.md](releases/v8.0.0.md) | Contract 8.0.0 details (Discovery ranking + per-user cooldown; required `POST /discovery/seen`) |
| [releases/v7.4.0.md](releases/v7.4.0.md) | Contract 7.4.0 details (random diversified match preview; remove onboarding `match_score`) |
| [releases/v7.3.0.md](releases/v7.3.0.md) | Contract 7.3.0 details (primary-face photo policy) |
| [releases/v7.2.0.md](releases/v7.2.0.md) | Contract 7.2.0 details (optional profile more_info + options catalog) |
| [releases/v7.1.0.md](releases/v7.1.0.md) | Contract 7.1.0 details (looking_for onboarding + profile) |
| [releases/v7.0.0.md](releases/v7.0.0.md) | Contract 7.0.0 details (coins → subscription plans) |
| [releases/v6.8.0.md](releases/v6.8.0.md) | Contract 6.8.0 details (min age 16 + analytics age buckets `under-16` / `16-18`) |
| [releases/v6.7.0.md](releases/v6.7.0.md) | Contract 6.7.0 details (member self-delete + dynamic exit survey) |
| [releases/v6.6.0.md](releases/v6.6.0.md) | Contract 6.6.0 details (Desired / partner-preference tags edit APIs) |
| [releases/v6.5.0.md](releases/v6.5.0.md) | Contract 6.5.0 details (profile `own_tags` include AI Self + `source`) |
| [releases/v6.4.0.md](releases/v6.4.0.md) | Contract 6.4.0 details (async catalog-only tag extract; complete before LLM) |
| [releases/v6.3.0.md](releases/v6.3.0.md) | Contract 6.3.0 details (AI location extract-only; no client UX change) |
| [releases/v6.2.0.md](releases/v6.2.0.md) | Contract 6.2.0 details (3 static tag questions + titles; drop `single_question_only` column) |
| [releases/v6.1.0.md](releases/v6.1.0.md) | Contract 6.1.0 details (AdminLoginOtp + admin OTP auth) |
| [releases/v6.0.0.md](releases/v6.0.0.md) | Contract 6.0.0 details (static tag catalog; `tag_id === id`) |
| [releases/v5.27.0.md](releases/v5.27.0.md) | Contract 5.27.0 details (Appearance own-tag groups) |
| [releases/v5.26.0.md](releases/v5.26.0.md) | Contract 5.26.0 details (free Discovery feed) |
| [releases/v5.25.0.md](releases/v5.25.0.md) | Contract 5.25.0 details (admin engagement leaderboard) |
| [releases/v5.24.0.md](releases/v5.24.0.md) | Contract 5.24.0 details (Customer 360 Analytics tab) |
| [releases/v5.23.0.md](releases/v5.23.0.md) | Contract 5.23.0 details (Customer 360 Interaction likes) |
| [releases/v5.22.0.md](releases/v5.22.0.md) | Contract 5.22.0 details (local MediaPipe face gate) |
| [releases/v5.21.0.md](releases/v5.21.0.md) | Contract 5.21.0 details (DirectChat acceptance gate) |
| [releases/v5.20.0.md](releases/v5.20.0.md) | Contract 5.20.0 details (incomplete onboarding Mini App reminders) |
| [releases/v5.19.1.md](releases/v5.19.1.md) | Contract 5.19.1 details (inbox status/ended_at; freeze signal fix) |
| [releases/v5.19.0.md](releases/v5.19.0.md) | Contract 5.19.0 details (Global block ends shared chats + Blocked system message) |
| [releases/v5.18.0.md](releases/v5.18.0.md) | Contract 5.18.0 details (WS RPC idempotency + one open report per pair) |
| [releases/v5.17.0.md](releases/v5.17.0.md) | Contract 5.17.0 details (enriched `.ChatMessagePersisted`) |
| [releases/v5.16.0.md](releases/v5.16.0.md) | Contract 5.16.0 details (restore `POST /chat/messages` HTTP allowlist) |
| [releases/v5.15.0.md](releases/v5.15.0.md) | Contract 5.15.0 details (Discovery blended ranking + slate mix) |
| [releases/v5.13.0.md](releases/v5.13.0.md) | Contract 5.13.0 details (Break + Discovery Boost) |
| [releases/v5.12.0.md](releases/v5.12.0.md) | Contract 5.12.0 details (Quiz Battle) |
| [releases/v5.11.0.md](releases/v5.11.0.md) | Contract 5.11.0 details (LikesMatched, Unmatch, AI Match reminder interval, search max) |
| [releases/v5.10.0.md](releases/v5.10.0.md) | Contract 5.10.0 details (display name min length 3) |
| [releases/v5.9.0.md](releases/v5.9.0.md) | Contract 5.9.0 details (Discovery likes/offline global demotion) |
| [releases/v5.8.0.md](releases/v5.8.0.md) | Contract 5.8.0 details (DirectChat first-session prices by sender gender) |
| [releases/v5.7.0.md](releases/v5.7.0.md) | Contract 5.7.0 details (`client_message_id` on listed messages) |
| [releases/v5.6.0.md](releases/v5.6.0.md) | Contract 5.6.0 details (per-conversation mute notifications) |
| [releases/v5.4.0.md](releases/v5.4.0.md) | Contract 5.4.0 details (privileged self-serve full re-onboarding) |
| [releases/v5.3.0.md](releases/v5.3.0.md) | Contract 5.3.0 details (admin member analytics KPIs) |
| [releases/v2.13.0.md](releases/v2.13.0.md) | Contract 2.13.0 details (WS-first send, WS inline persist, ephemeral WS, local cache merge, `reply_to_client_message_id`) |
| [releases/v2.8.1.md](releases/v2.8.1.md) | Contract 2.8.1 details (admin-configurable chat media signed URL expiry) |
| [releases/v2.8.0.md](releases/v2.8.0.md) | Contract 2.8.0 details (referral deep links + award trigger) |
| [releases/v2.7.0.md](releases/v2.7.0.md) | Contract 2.7.0 details (AI Match daily reminders) |
| [releases/v2.6.0.md](releases/v2.6.0.md) | Contract 2.6.0 details (post-onboarding photo gallery + `photos[]` on discovery) |
| [releases/v2.5.0.md](releases/v2.5.0.md) | Contract 2.5.0 details (chat request accept charging) |
| [releases/v2.4.0.md](releases/v2.4.0.md) | Contract 2.4.0 details (cancel pending purchase) |
| [releases/v2.0.0.md](releases/v2.0.0.md) | Contract 2.0.0 details |
| [PLATFORM_INTEGRATION.md](PLATFORM_INTEGRATION.md) | Full integrator guide |
