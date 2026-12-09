# Nahsenas — Product & API Specification (Business)

| | |
|---|---|
| **Version** | 1.1 |
| **Audience** | Product, business, client teams (Bale / Telegram / Web) |
| **Principle** | All clients are **thin UIs**. Every user action goes through one product API. No client-specific business logic. |
| **Integration guide** | [PLATFORM_INTEGRATION.md](../platform-integration/PLATFORM_INTEGRATION.md) |
| **System design** | [SYSTEM_DESIGN.md](../engineering/SYSTEM_DESIGN.md) |

---

## 1. Product vision

**Nahsenas** is a multi-channel social chat product for Iranian users. People can:

- Receive **anonymous messages** via a personal link (identity hidden until the recipient chooses to engage).
- **Discover** other members and send chat requests.
- Enter **random matching** for instant 1:1 conversations.
- **Verify identity** for trust (visible badge, better discovery placement).
- Use a **subscription plan** for gated actions (likes, DMs, boost, discovery volume).
- **Refer friends** and unlock Pro / Plus / Ultra for one month at invite milestones (5 / 10 / 20).

> The same account, subscription plan, chats, and settings work across **Bale**, **Telegram**, and **Web**. Messages and notifications are delivered on whichever channel the user is currently active on.

---

## 2. User roles

| Role | Description |
|------|-------------|
| **Member** | End user on any client. |
| **Platform integration service** | Server that connects a messenger (Bale, Telegram, …) to core via **platform secret** + acting user id — not a UI. |
| **Administrator** | Internal operator: stats, economy, discovery rules, moderation. |
| **System** | Automated actions (expiry, list refresh, matching, notifications). |

---

## 3. Business types (canonical vocabulary)

Use these types everywhere (APIs, admin UI, analytics, support). **Clients must not invent parallel labels.**

### 3.1 Platform (where the user is)

| Type | Description |
|------|-------------|
| `Bale` | Bale bot and/or Bale mini app. |
| `Telegram` | Telegram bot and/or Telegram mini app. |
| `Web` | Browser application. |

**Active platform:** At any moment a member has exactly one active platform — the channel where they last interacted and should receive real-time chat traffic.

### 3.2 Chat product lines

| Type | Description |
|------|-------------|
| `AnonymousLink` | One-way or threaded anonymous messages via personal link; sender identity hidden by default. |
| `RandomMatch` | Queue-based pairing; minimal partner info until user pays to reveal. |
| `DirectRequest` | Member A requests chat with Member B; becomes a session only after accept (and when both are available). |
| `DirectChat` | Member A sends a message directly to Member B; creates an `Active` session. New paid threads start **pending** until B accepts (contract 5.21.0); free opens (request accept / like match / game convert) are already accepted. |

### 3.3 Chat session status

| Type | Applies to |
|------|------------|
| `Searching` | User is in match queue (`RandomMatch` only). |
| `Active` | Two members are connected and can exchange messages. |
| `Ended` | Session closed by either party or system. |

### 3.4 Chat request status (`DirectRequest` only)

| Type | Meaning |
|------|---------|
| `Pending` | Waiting for recipient response. |
| `Waiting` | Accepted in principle but one or both parties were busy; will connect when free. |
| `Accepted` | Connected; linked to an `Active` session. |
| `Rejected` | Recipient declined. |
| `Cancelled` | Sender (or authorized party) withdrew. |
| `Expired` | TTL passed without resolution. |

### 3.5 Match preference (random queue)

| Type | Rule |
|------|------|
| *(none — default join)* | When the client sends **no queue filters** (`match_preference`, age range, province, city, tag preference), match only with a **different gender**. Requires profile gender. |
| `Anyone` | Match with any gender (explicit client choice). |
| `MaleOnly` | Match only with members marked male. |
| `FemaleOnly` | Match only with members marked female. |

### 3.6 Verification status

| Type | Effect |
|------|--------|
| `Unverified` | Standard member; limited trust signals. |
| `Verified` | Identity checked; badge; higher weight in discovery lists. |

### 3.6a Member tags (Self / Desired)

After city confirmation (Iran: province+city; abroad: country+city; AI may return catalog `city_id`), and after the post-location ack (`startConversionAfterLocation`), members must pick a single **looking for** intent via chips (`looking_for`: Marriage / LongTerm / ShortTerm / Casual / Friendship / Undecided) — stored on the user profile and editable later. Then the conversation collects **Self Appearance** via a deterministic `own_tag_appearance` step (chip options from Appearance own-tag groups, submitted as `own_tag_ids`) when that step is present, then **one Self soft-tag chat block** (`self_tags_life_values`: Personality+Habits+Lifestyle+Interests+Values), then **Desired Appearance** (`desired_tags_appearance`), then **one Desired soft-tag block** (`desired_tags_preferences`: Personality+Habits+Lifestyle+Interests+Values). Tag-collection questions use fixed **`prompts.ask`** copy per block (fa/en); admins can override in the admin panel. Each tag block may also expose admin-editable **`choice_options`** (multi-select reply chips) so members can tap predefined sentences instead of typing; optional custom text can still be appended. Clients submit selections as one multiline `/messages` body. Collectable tags are extracted in **one batch LLM call** during the `behavior_synthesis` end drain — not per chat turn. Self Appearance own-tags are mirrored into Self tags for matching and are **not** LLM-extracted when the deterministic step is in the session snapshot. Single-question advance is **code-owned** per step key (not an admin DB toggle): tag blocks advance after any non-empty answer; location keeps yes/no confirmation. After all tag blocks are answered, members upload a profile photo with face detection when the photo step is enabled (`photo_step_active`; optional skip when `ai_onboarding_photo_skippable` is on; face detection and appearance tagging happen only when `ai_onboarding_photo_analysis_enabled` is on, otherwise the photo is simply stored), then enter **match preview**: an editable nearby-match estimate (random 100–2000) followed by diversified random eligible sample profiles (default 3; one same-city slot when possible; 7-day impression demotion; no tag score / no `match_score`). When the photo step is admin-disabled, match preview runs immediately after the last Desired tag block instead. Members rate **every** shown profile (like/dislike; optional reason); feedback is stored only as evidence for later Desired catalog extract (no immediate Desired mutation). Match preview always requires every candidate rated. After tag extraction, Core generates member-facing **`self_text`** / **`desired_text`** (who they are / who they want) via two admin-editable system prompts (`profile_text_self_analysis`, `profile_text_desired_analysis`). Tags are stored canonically in Persian with runtime `translations` for other locales. Traits revealed under a different tag type than the active question are flagged `AiOnboardingCrossTopic` for admin metrics. Completion grants a celebration message and sets `onboarding_completed` only when all requirements pass.

| Dimension | Meaning |
|-----------|---------|
| **Self** | Traits the member identifies with (from conversation). |
| **Desired** | Traits they want in a partner. Collected in onboarding; members may also edit Desired chips post-onboarding on a dedicated page (`GET/PUT /profile/desired-tags`, catalog `GET /own-tags?assignment=desired`, contract **6.6.0**). Appearance Desired allows optional multi-select (unlike Self single-select facets). Matching (AI Match / TagPairMatch / scorers) reads Desired from `tag_user` immediately after save. |

| `TagType` | Typical vocabulary |
|-----------|-------------------|
| `Appearance` | Self/Desired from conversation |
| `Personality` | e.g. introvert, adventurous |
| `Habits` | e.g. early riser, non-smoker |
| `Lifestyle` | e.g. active, homebody |
| `Interests` | e.g. music, travel |
| `Values` | e.g. family-oriented, career-driven |
| `Behavior` | Admin-only historical rows; onboarding no longer assigns Behavior tags (contract **6.0.0**) |

Minimum counts per type are admin-configurable (`ai_onboarding_min_tags_per_type`, default 1 each). Self Appearance is collected via the deterministic `own_tag_appearance` step when present (otherwise via chat `tag_collection` if configured). Only the **primary** gallery photo requires a detectable face via MediaPipe when `ai_onboarding_photo_analysis_enabled` is on (default); secondaries never run the face gate (contract **7.3.0**). Onboarding requires ≥1 photo but not face to complete; without primary+face the member can enter the mini-app and browse Discovery but is excluded as a candidate and social actions return `profile.primary_face_required`. When the face gate is off, photos are accepted without detection (ops kill-switch). Tags resolve only against the **active static catalog** (`TagResolutionService`): `tag_id` or `name` lookup — unknown names are skipped and AI cannot create rows. Ops manage the single catalog (including inactive promoted rows) from Admin SPA **Tags** (`/admin/tags`, contract **6.0.0**). `onboarding_completed` cannot be set via profile update — only through validated onboarding completion. Completed members may use **`AiOnboarding.Restart` once** (free) to redo tag collection and match preview without re-entering base profile data or photos; admin can restore quota or trigger restart from Customer 360. Tag restart clears onboarding-derived tags **and all Desired assignments** (including member `UserOwn` Desired) so preferences rebuild from extract; Self `UserOwn` catalog picks are kept. Onboarding match preview only shows opposite-gender Active non-admin candidates with `has_face_in_profile = true` (primary face), age 16–80, diversified randomly with a same-city slot when possible.

### 3.7 Profile visibility (during `RandomMatch`)

| Type | What the user sees |
|------|-------------------|
| `Anonymous` | Default: no profile card (only that a match exists). |
| `Revealed` | After reveal (FeatureGate only; free): full allowed profile fields for the partner. |

**Profile photo gallery.** A profile holds **multiple photos** (up to `ai_onboarding_max_photos`,
default 6) with one **primary** and an explicit order. The gallery is seeded during onboarding and
remains **editable after onboarding** from the edit-profile screen (add, remove, set primary,
reorder). The ordered photo array — with the primary flagged — is what surfaces on single profiles
and on discovery cards, so clients render a gallery rather than a single avatar.

**Optional more-info (contract 7.2.0).** After onboarding, members may optionally fill lifestyle /
education fields on edit profile: `job`, `education`, `field_of_study`, `exercise`, `drinking`,
`smoking`. Stored in `user_more_infos` (not on `users`). All optional; platforms load chip options
from `GET /profile/more-info/options` and save via partial `PUT /profile`. Shown on own and public
profiles; not used for Discovery / matching in this release. Admin can view, not edit.

### 3.8 Message content type

| Type | Description |
|------|-------------|
| `Text` | Plain text. |
| `Media` | Photo, voice, video, document, etc. (client captures; product stores/delivers reference). Optional `body` caption (max 5000 chars). |
| `System` | Product-generated (match found, chat ended, plan gate, etc.). |

### 3.9 Coin transaction type

There is **no coin ledger**. Access is a subscription. Historical coin types (`Purchase`, `Spend`, `ReferralReward`, …) are retired as of contract **7.0.0**.

| Subscription `source` | Description |
|-----------------------|-------------|
| `purchase` | Member bought a plan duration (IRR via BluePay). |
| `admin` | Operator grant / revoke. |
| `reward` | Lifecycle / quiz win granted **N days** of a configurable reward plan. |
| `referral` | Referral milestone grant (Pro/Plus/Ultra for `1_month`) using purchase upgrade/downgrade rules. |

### 3.10 Coin spend reason

There is **no coin spend**. Gated actions consume **plan quotas** (or a binary/unlimited entitlement). Historical spend reasons are retired as of contract **7.0.0**.

| Plan feature key | Typical use |
|------------------|-------------|
| `discovery_profiles` | Discovery list volume this `discovery_period` (default 24h). |
| `discovery_boost_days` | Discovery Boost activations (`POST /discovery/boost`); each activate consumes **1** (Ultra-only in seed 9.0.0). |
| `like_send` | Send a like. |
| `like_unlock` | Unlock who liked me (denied on Free in seed 9.0.0). |
| `profile_view_unlock` | Unlock who viewed me (denied on Free in seed 9.0.0). |
| `direct_message` | First DirectChat session / pending follow-ups (Plus/Ultra daily quotas in seed 9.0.0). |
| `tag_pair_match` | Tag Pair Match run (`POST /tag-pair-match/find`); subscription quota. |
| `chat_ai_suggest` | AI composer suggestion (seeded denied in 9.0.0). |
| `truth_or_dare` | Truth or Dare start / queue (seeded denied in 9.0.0). |
| `quiz_battle` | Quiz Battle start / queue / power-ups (seeded denied in 9.0.0). |

Seed matrix: Free / Pro / Plus / Ultra — see contract **9.0.0**. Out-of-matrix features (AI Match, Random Match, Reveal, Chat Request, Anonymous Link, …) are **free** (FeatureGate only). **Member Search is removed.** Discovery pagination and filters stay free.

### 3.11 Referral status

| Type | Meaning |
|------|---------|
| `Invited` | Referred user registered via link/code but qualification not yet met. |
| `Qualified` | Referred user met qualification rules (e.g. completed profile, first chat). **Achievement gate** — rewards are not paid before this. |
| `Rewarded` | Invite counted toward referrer milestones after achievement (no per-invite plan days). |

### 3.12 Discovery list slot

| Type | Meaning |
|------|---------|
| `Newcomer` | **Legacy:** member has received no direct requests yet (`Pending`/`Accepted`). **Blended FreshSupply lane:** low inbound load (likes today + received requests below `discovery_low_inbound_threshold`). Guaranteed page share so low-inbound faces stay visible. |
| `Organic` | Legacy middle-band placement (some incoming requests, below saturation). |
| `VerifiedBoost` | Legacy placement influenced by verified status (weighted, not exclusive). |
| `PaidBoost` | Plan-quota Discovery Boost live-prepended on page 1 (all eligible; contract 11.0.1). |
| `ActiveNow` | Member was recently active; prioritized in list composition for the current period. |
| `Saturated` | **Legacy only:** member has already received enough direct requests (`≥ discovery_saturation_request_threshold`, default 3). Pushed to the bottom so exposure is shared. |
| `Recommended` | **Blended (5.15.0+):** highest overall affinity/quality score lane. Popular high-quality members live here (soft-throttled, never banished). |
| `FreshFace` | **Blended (5.15.0+):** recent joiner or never-chatted face. Positive boost instead of lifetime-chat demotion. |

### 3.12.1 Discovery card `has_chat`

| Field | Meaning |
|-------|---------|
| `has_chat: false` | Member id is in Redis SET `chat:never_chatted` — onboarded with **no** `chat_sessions` rows (any product_line/status) at last rebuild. Platforms may show a badge or CTA (e.g. “first chat”). |
| `has_chat: true` | Member is not in the SET, or the SET key is missing (safe default until rebuild). |

**Freshness (contract 4.1.0+):** SET rebuilt daily at **05:00 Asia/Tehran** (`DispatchNeverChattedRebuildJob` / `php artisan chat:rebuild-never-chatted`). Onboarding complete may add the member; mid-day chat create/send does **not** remove them until the next rebuild. Ranking `lifetime_chat_demotion` remains a separate SQL signal.

**Not the same as `slot_type: Newcomer`** — a member can be `Newcomer` (no incoming chat requests) but `has_chat: true` (e.g. prior session, or missing Redis key).

Exposed on **`GET /api/discovery/list`** cards and **`GET /api/profile/{userId}`** (`PublicProfile`).

### 3.12.2 Viewer `chat_session_id` on discovery / public profile

| Field | Meaning |
|-------|---------|
| `chat_session_id: null` | Viewer has no DirectChat with this member. Start-DM / chat-request CTAs apply as usual. |
| `chat_session_id: <id>` | Viewer already has a DirectChat (`Active` or `Ended`) with this member. Platforms should offer “open conversation” into that session (keep Like). |

Distinct from **`has_chat`** (daily Redis never-chatted snapshot). RandomMatch-only history does not set `chat_session_id`. Re-resolved on every fetch.

### 3.12.3 Discovery / public profile `presence`

| Field | Meaning |
|-------|---------|
| `presence.is_online: true` | Member is online via Redis presence index at fetch time (`Everybody` privacy only). |
| `presence.last_seen_at` | ISO timestamp from `last_active_at` when offline (`Everybody` only). |
| `presence.last_seen_bucket` | Fuzzy last activity when privacy is `Nobody` (`Recently` / `WeekAgo` / `LongAgo`). |

HTTP snapshot only — refresh the list or profile to update. Same privacy rules as chat partner presence. **Not** the same as discovery `is_active_now` (ranking activity window).

Exposed on **`GET /api/discovery/list`** cards and every **`PublicProfile`** payload (Discovery, AI Match, Likes, etc.). Clients may ignore the field.

### 3.12.4 Discovery card tags + profile texts

| Field | Meaning |
|-------|---------|
| `self_text` / `desired_text` | AI-synthesized blurbs from onboarding (who they are / who they want). Same fields as own profile. |
| `tags.self` | Collectable Self tags for display on the card. |
| `tags.desired` | Collectable Desired (partner-preference) tags. On discovery list cards and on PublicProfile (contract 3.12.0+). |

Behavior tags are never included. Freshness follows list-period rebuild (baked into rendered page cache with `bio` / photos), not per-fetch re-enrichment.

### 3.13 Notification delivery mode

| Type | Behavior |
|------|----------|
| `ActivePlatformOnly` | Default for chat messages and urgent events. |
| `AllLinkedPlatforms` | Optional for critical account alerts (security, payment). |

---

## 4. Core business rules

### 4.1 Omnichannel delivery

1. When Member A sends a message in an `Active` session, Member B receives it on **B’s active platform** (Bale, Telegram, or Web). Core notifies the **integration service** for that platform (or in-app notifications for Web).
2. **Non-chat events** (match found, chat request, plan change, etc.) are delivered to **all linked platforms** so each integration service can notify the user on that channel.
3. **Changing active platform:** set automatically when a member uses a platform (integration API call or Web client).
4. Anonymous-link notifications fan out to all linked platforms (same as other non-chat events).
5. Messenger bots do **not** use core login tokens; the integration service authenticates users locally and calls core with a **platform secret**.

### 4.2 Subscription plans

- There is **no coin wallet**. Access is a single **account-wide plan**.
- **Free** = no active paid subscription. Admin edits the Free-tier entitlement template (`is_free_tier`).
- Seed catalog: Free / Pro / Plus / Ultra (names are dynamic).
- Purchase durations: `1_month` / `6_months` / `1_year` with **IRR prices** and optional discount per price.
- One active plan; **upgrade is immediate** (remainder discarded); **downgrade is scheduled** until current `ends_at`.
- Manual renew; no recurring billing; no product trial.
- Quota errors: `plan.quota_exceeded` (429) and `plan.access_denied` (403).
- Lifecycle / referral / quiz rewards grant **N days** of a configurable reward plan, not coins.
- Out-of-matrix features (AI Match, Random Match, Reveal, Chat Request, Anonymous Link, …) are **free** (FeatureGate only).
- **Member Search is removed.** Discovery filters stay free.

### 4.2a Buying a plan (BluePay)

Members buy a **plan price** (plan + duration). Core snapshots IRR + discount onto the payment.

| Rule | Detail |
|------|--------|
| **Member chooses a plan_price_id** | `GET /plans` then `POST /plans/purchase/initiate`. |
| **Core owns the money flow** | Platforms only call APIs and redirect. |
| **Snapshot on payment** | Price/discount frozen at initiate. |
| **Minimum amount** | Final IRR must meet gateway minimum (default 100,000 Rial). |
| **Activation** | Gateway-verified Paid → subscription activation, idempotent. |
| **Cancel abandoned** | `POST /plans/purchase/{id}/cancel` re-verifies first (same as former wallet cancel). |
| **Revenue** | Admin revenue report is paid subscription IRR. |

Payment statuses: `Pending` → `Paid` | `Failed` | `Expired` | `Canceled`.

### 4.3 Reveal profile in random chat

During `RandomMatch` + `Active` + partner `Anonymous`, member may `RevealRandomMatchProfile`.

| Step | Rule |
|------|------|
| Cost | Free (FeatureGate only; not on the plan matrix). |
| On success | Partner visibility becomes `Revealed` for that session only; partner may be notified. |
| Privacy | Reveal does not expose anonymous-link identity or legal name unless policy allows — only approved profile fields for random reveal. |

### 4.4 Referrals

Each member has a **referral code** and **share link**.

| Stage | What happens |
|-------|----------------|
| Signup | New member entering code at signup (or within grace window) attaches referrer → status `Invited`. |
| Achievement | When referred member reaches the admin **`referral_award_trigger`** → status **`Qualified`** then **`Rewarded`**. Default: AI onboarding completed (`onboarding_completed`). Alternatives: signup (referral attached) or AI onboarding started. |
| Milestone payout | Post-cutoff `Rewarded` invite count unlocks **once each**: 5 → Pro, 10 → Plus, 20 → Ultra for **1 month** (`source=referral`, purchase-parity activation). Jump activates only the highest crossed plan. |
| Client signals | `ReferralQualified` (progress) + `ReferralMilestoneReached` (plan activated + CTA). |
| Share links | Admin-configured per-platform URL templates; `GET /referral/code` returns `share_urls` and `share_url` (active platform). Integration register accepts `member_sync.referral_code`. |

**Anti-abuse:** self-referral blocked; duplicate device/account rules (product policy, not client).

> Invites count toward milestones only after the configured award trigger is met — not merely when a referral code is entered (unless admin sets trigger to `signup`). Counting starts at program start (contract **10.0.0**); historical invites do not count.

### 4.5 Discovery list (“Browse”)

**Goals:** Fast, stable cards; require **primary photo with a detected face**; prefer **newcomers** and **recently active** members; **hard-exclude** faces this viewer has actually seen until the eligible pool is exhausted; **soft-demote** globally popular Discovery faces; keep **paid Boost** at the front. Optional **free age + province filters** (location is a hard filter only — **not** used in ordering). Platform-driven **per-user exhausted cooldown**. No tags in ranking. Contract **8.0.0**.

| Rule | Detail |
|------|--------|
| **Feed** | One personal ranked list per viewer per filter fingerprint, capped at `discovery_max_list_size` (default **200**, contract **9.0.0**). Rank once; later pages **slice** the same ids. Stays frozen until `POST /discovery/exhausted`. |
| **Stability** | Reload without exhausted returns the same order. Wall clock does **not** rebuild. |
| **Pagination** | **Free**. Default page size **50**. No quota consume, unlock, or `load_in_order`. |
| **Filters (free)** | Optional `age_min`/`age_max` (both required when used; **16–80**) and optional `province_id`. Persist via `PUT /discovery/filters`; query on `GET /list` overrides for that request. Hard SQL filters; exclude null `birth_date` when age is set. PaidBoost only if boost members match filters. Filter changes during cooldown do **not** unlock a new feed. |
| **Seen** | `POST /discovery/seen` `{ user_id }` per card actually viewed. Discovery-only impressions (not profile-views). Next **organic** feed **hard-excludes** this viewer’s seen ids; underfill least-recently-seen **only when nobody unseen remains**. **PaidBoost ignores seen** (boosted members reappear on page 1). Across viewers: soft demote by impression count over `discovery_impression_window_days` (default **7**). |
| **Exhausted cooldown** | After the user finishes the deck, platform calls `POST /discovery/exhausted`. Until that viewer’s TTL ends (`discovery_exhausted_cooldown_minutes`, default **1440** / 24h), `list`/`meta` return empty items + `exhausted: true` (even with new filters). Active feed: `expires_at` null, `refresh_in_seconds` 0. |
| **Ranking** | Live PaidBoost on page 1 (all eligible, `boost_expires_at DESC`, filter-aware) → organic frozen feed: primary+face required → viewer-seen hard-exclude → newcomers (`received_count = 0`) → fewer Discovery impressions → `last_active_at DESC` → `user_id`. **No city/province order.** |
| **Exclusions** | **Self**, blocked users, pending DirectRequest with the viewer, hidden profiles, break-enabled, admins, members without primary+face. **AI Match candidates are included.** |
| **Boost** | `POST /discovery/boost` consumes **1** `discovery_boost_days` activation (Ultra-only in seed 9.0.0). Placement is **live** on other viewers’ next page-1 fetch (contract **11.0.1**). |
| **Slots** | `PaidBoost` \| `Newcomer` \| `ActiveNow` \| `Organic`. |

```text
Viewer feed (organic frozen until exhausted; PaidBoost live on page 1)
├── First GET: lock → organic ORDER BY → Redis feed (keyed by viewer + filters)
├── Every page-1 GET: live PaidBoost SQL (all eligible) prepended; organic slice deduped
├── Later pages: slice organic feed (active boosts stripped to avoid duplicate)
├── Each card view → POST /discovery/seen (impressions; organic feed unchanged; boost still eligible)
├── POST /discovery/exhausted → per-user Redis TTL; further GET → items [] until cooldown ends
└── Cooldown ends → new organic feed; this viewer's seen ids hard-excluded from organic (recycle only if pool empty)
```

### 4.6 AI Match daily list

**Goals:** Surface a small set of tag-scored opposite-gender matches each day, with a teaser photo slot. Unlock is **free** (FeatureGate only).

| Rule | Detail |
|------|--------|
| **Period** | Personal list keyed to **Asia/Tehran calendar day**; resets at local midnight. |
| **List fetch** | `GET /ai-match/list` returns **202** while today's list is being generated; poll until **200**. Successful list payloads are Redis-cached until period expiry. `meta`, `profile`, and `unlock` stay live (not list-cached). |
| **Size** | Default **5** candidates (`ai_match_list_size`, admin-configurable). |
| **Scoring** | Same tag engine as onboarding preview: seeker **Desired** vs candidate **Self** (70%) + reciprocal (30%). **Hard location buckets** (not mere tie-break): fill same **city** first, then same **province**, then remote — tag score ranks only within a bucket. The seeker is **never** a candidate. |
| **Unlock cooldown** | After the viewer unlocks a candidate (`unlocked_at` via `POST /ai-match/unlock` or free-unlock/chat/backfill), that candidate is excluded from the viewer's future daily lists for `ai_match_cooldown_days` (default **7**, admin-configurable; **0** disables). One-way only. First-period free `photo_visible` alone does **not** start cooldown until an unlock path sets `unlocked_at`. |
| **Gender** | Opposite gender only (when viewer gender is Male/Female). |
| **Photo slot** | On the member's **first ever** AI Match list, rank **#1** shows photo and allows chat for free; ranks #2+ stay locked until unlocked. From the **second list onward**, **all** ranks are locked until unlocked. |
| **Unlock** | `POST /ai-match/unlock` is **free** (FeatureGate only; not on the plan matrix). Reveals photos for that day (not needed when `photo_visible` is already true). Chat request / DM from the sheet still follow DirectChat / request rules (DM may consume `direct_message` quota). |
| **Active DirectChat exclusion** | Members with an **Active `DirectChat`** with the viewer are omitted from list generation. If the pool is too small, remaining slots may **backfill** from active-chat partners — those rows are **free-unlocked** (`active_chat_backfill: true`). Mid-day list serve hides other active-chat partners unless they were backfill rows. |
| **Chat + unlock** | Chat request / DM use normal direct-chat rules. Sending a chat request or opening an Active DirectChat session with a locked list candidate **free-unlocks** both directions. |
| **Reminder** | At admin-configured Tehran time (`ai_match_daily_reminder_time`, default 09:00), core may emit **`AiMatchDailyReady`** to onboarding-complete members. Delivery is throttled by `ai_match_reminder_interval_days` (default **3** Tehran calendar days). Reminders can be disabled via `ai_match_daily_reminder_enabled`. The AI Match list period remains daily when the member opens the feature. |
| **Discovery** | Today's AI Match candidates **appear** in Discovery (contract **5.26.0**). There is no Discovery exclusion. |
| **Profile API** | `GET /profile/{user}` is always Discovery context (no AI Match lock). Use `/ai-match/profile/{user}` from the list UI for list-scoped visibility. |

### 4.7 Random matching (“Best match”)

Matching is **server-only**. Clients only join/leave queue and show status.

**Priority factors** (weighted score, admin-tunable weights):

1. **Mutual preference** — default opposite-gender matching when no filters are sent; otherwise `Anyone` / `MaleOnly` / `FemaleOnly` must be satisfied both ways.
2. **Wait time fairness** — longer wait increases priority (anti-starvation).
3. **Profile completeness** — complete profiles match slightly earlier (optional weight).
4. **Verification** — optional small boost for verified (separate from browse boost).
5. **Geography** — optional same province/city preference when both opted in.
6. **Age band** — optional compatible age range when birth date known.
7. **Repeat avoidance** — do not pair same two members again within N days (admin setting).
8. **Tag preference filter (optional, free)** — seeker selects desired tag IDs; partner must have enough overlapping **Self** tags (`matched / desired × 100 ≥ random_match_tag_overlap_percent`, default 80%). When both seekers use the filter, overlap must pass in both directions.
9. **Report / trust score** — deprioritize or exclude flagged accounts.

**Tie-break:** earlier queue join time.

**Outcome:** create `RandomMatch` session `Active`, notify both on active platform, set partner visibility to `Anonymous` until reveal.

### 4.7 Direct request flow

1. Sender creates `DirectRequest` → `Pending` (TTL admin-configurable via **Admin → Settings → Chat** → `direct_request_ttl_hours`, default 48h). **Free** (FeatureGate only; not on the plan matrix). **Self-request is rejected** (`chat_request.self`); initiator and recipient must be different members.
2. Recipient **Accept** → **free**. Opens or reuses unified `DirectChat` for the pair (`chat_session_id` in response).
3. One active outgoing `Pending`/`Waiting` per pair direction (business rule).
4. At most **3** outgoing `Pending`/`Waiting` requests per member at once (admin setting `direct_request_max_pending_outgoing`, default 3; configurable in **Admin → Settings → Chat**). Use `GET /api/chat-requests/pending` to list active pending items and limit metadata.

### 4.8 Anonymous link chat

- Personal link encodes member identity opaquely.
- Sender does not see recipient identity; recipient sees sender as anonymous id until reveal/view flow.
- Supports `Text` and `Media`; reply threads; block; like; seen states — all via API, delivered on active platform.

### 4.9 Direct chat flow

1. Sender calls `DirectChat.SendMessage` with `target_user_id` and message payload.
2. If no `DirectChat` session exists for the pair → create persistent `Active` session with acceptance gate `pending` (when it consumes `direct_message` quota) or `accepted` (free opens: request accept / like match / game convert).
3. If a pair session already exists → append message when allowed (pending: initiator only via DirectChat send, consumes quota each time; after accept: normal free chat).
4. Recipient may accept (unlock both composers; system message `DirectChatAccepted`, no like-match heart) or reject (End session; hide recipient inbox; block further DMs).
5. One `DirectChat` session row per unordered member pair (canonical member ordering).
6. Members may hold **unlimited concurrent** threads with different partners (messenger model).
7. API accepts any valid member `target_user_id` (self-send and global blocks rejected only). **No Discovery-list membership check** on the backend; Web clients initiate from Discovery profiles only.
8. Partner visibility is always **Revealed** (display name shown in inbox).
9. Sessions are **not endable** by members except via reject/unmatch/block; threads persist until blocked (messages rejected) or account suspended.

---

## 5. Member journeys (summary)

| Journey | Entry | Success outcome |
|---------|-------|-----------------|
| **Onboard** | Web `/login` chat | OTP → name → birth date (`YYYY-MM-DD`) → gender → register; then AI onboarding (`AiOnboarding.*`) collects city (yes/no confirm), Self/Desired tag blocks, profile photo (≥1 required; face optional for complete — primary auto-set when face present), match-preview feedback on diversified random sample candidates (city slot + impression demotion; no tag score), behavior synthesis, and completion. Sets `onboarding_completed` (required for Discovery; Discovery also needs primary+face). Post-onboarding, members may optionally fill enrichment fields (bio, height, more_info, Self tags per type, primary photo) to earn the **`profile_completed` badge** — **no reward** (contract **11.0.0**). **Appearance own tags** are facet groups (height / body / skin / eyes / hair / style / tattoo / piercing; beard for men, makeup for women) with single- or multi-select rules enforced on profile save. |
| **Verify** | KYC flow | `Verified` status + badge |
| **Browse** | Discovery list (all pages free; volume capped by `discovery_profiles` quota) | View profiles, send `DirectRequest` or `DirectChat` message |
| **Random chat** | Join queue | `Active` `RandomMatch`, chat, optional reveal (free) |
| **Direct request** | Request accepted | Unified `DirectChat` via `chat_session_id` |
| **Direct message** | Discovery profile → send message | `Active` `DirectChat` (pending until recipient accepts, then free chat); first thread consumes `direct_message` quota |
| **Anonymous inbox** | Open bot / link | Read/reply/block anonymous messages |
| **Refer** | Share code | Milestone plans at 5 / 10 / 20 achieved invites (`Rewarded`) |
| **Subscribe** | Pay | Gateway-verified Paid → subscription activation |

---

## 6. API catalog (business actions)

**Naming:** `Resource.Action`. Clients call the same actions regardless of platform.

**Auth:**

| Client | Auth |
|--------|------|
| **Web** | Phone OTP → Sanctum bearer token; re-auth after logout. |
| **Messenger (Bale/Telegram/…)** | Platform **integration secret** + acting `external_user_id` on each API call; **no** member bearer token. |
| **Admin** | Platform `external_user_id` OTP (`AdminLoginOtp` webhook) → Sanctum + `is_admin`. |

Profiles may be **incomplete at register** (nullable fields); messengers may supply data later via `member_sync` (see [PLATFORM_INTEGRATION.md](../platform-integration/PLATFORM_INTEGRATION.md)).

### 6.1 Account & session

| Action | Purpose |
|--------|---------|
| `Account.PlatformSync` | Integration-only: register/sync platform row + optional `profile_snapshot` / `metadata`. |
| `Account.Login` | **Web local/dev only** — Sanctum token; production Web uses phone OTP. |
| `Account.Logout` | End session on current client (Web Sanctum). |
| `Account.GetMe` | Profile, verification, referral code, active platform. Plan snapshot is `GET /plans/me` (or bootstrap `subscription` / `entitlements` / `remaining_quotas`). |
| `Account.SetActivePlatform` | Member chooses where to receive messages (Bale / Telegram / Web). |
| `Account.LinkPlatform` | Attach Bale / Telegram / Web identity to same account. |
| `Account.UnlinkPlatform` | Remove a linked platform (guarded if last login method). |

### 6.2 Profile

| Action | Purpose |
|--------|---------|
| `Profile.Get` | Own profile fields. |
| `Profile.Update` | Display name, avatar, gender, birth date, location, bio, etc. (field locks when `Verified`). |
| `Profile.GetPublic` | Another member’s public card, including their **self** tags for display on the single profile (mini apps, etc.); respects chat type and reveal state. |
| `Profile.UploadAvatar` | Image for profile. |
| `Profile.CompleteOnboarding` | Legacy alias when AI onboarding requirements are already met. |
| `AiOnboarding.Start` | Begin or resume AI registration session. |
| `AiOnboarding.Restart` | One-time self-serve tag-only re-onboarding after initial completion; resets onboarding-derived tags, skips base data and photo, keeps match preview. Admin can restore quota or trigger without consuming it. |
| `AiOnboarding.SendMessage` | Chat turn; AI extracts profile fields and tags. |
| `AiOnboarding.GetStatus` | Progress, missing requirements, photos. |
| `AiOnboarding.UploadPhoto` / `DeletePhoto` / `SetPrimaryPhoto` | Multi-photo gallery; primary must show a face. |
| `AiOnboarding.SkipPhoto` | Always rejected (`onboarding.photo_not_skippable`) — contract **7.3.0**. |
| `AiOnboarding.MatchFeedback` | Record like/dislike (optional reason) for a match-preview candidate; stored as evidence for later Desired Appearance + Desired soft catalog extract (no immediate Desired mutation). |
| `AiOnboarding.Complete` | Validate all gates and set `onboarding_completed`. |

### 6.3 Verification (KYC)

| Action | Purpose |
|--------|---------|
| `Verification.Start` | Begin verification flow. |
| `Verification.Submit` | National id + birth date (or provider handoff). |
| `Verification.GetStatus` | `Unverified` / `Verified` + badge metadata. |

### 6.4 Locations

| Action | Purpose |
|--------|---------|
| `Location.ListProvinces` | Provinces/states (optional `country_id` filter). Iran provinces seeded; others auto-created at onboarding. |
| `Location.ListCities` | Cities in a province. |

### 6.5 Discovery (browse list)

| Action | Purpose |
|--------|---------|
| `Discovery.GetList` | Paginated personal list for the viewer's frozen feed (stable order). **All pages free** (contract **5.26.0**). Optional free age/province filters (contract **6.10.0**). Empty when this viewer is exhausted. |
| `Discovery.GetListMeta` | Feed id, page size; `next_page_coins` always 0; `exhausted` + `filters`; `expires_at` / `refresh_in_seconds` only while exhausted (contract **8.0.0**). |
| `Discovery.UpdateFilters` | Persist free age (16–80) + optional province filters (contract **6.10.0**). |
| `Discovery.MarkExhausted` | Platform marks deck finished for this viewer; Core returns empty until per-user cooldown ends (contract **8.0.0**). |
| `Discovery.MarkSeen` | Record a viewed card for next-feed hard-exclude / soft demote (contract **8.0.0**). |
| `Discovery.ReportUser` | Report inappropriate profile (feeds trust score). |
| `Discovery.Boost` | Consume `discovery_boost_days` for Discovery Boost placement. |

### 6.6 Direct requests

| Action | Purpose |
|--------|---------|
| `ChatRequest.Send` | Create `DirectRequest` → `Pending` toward target member. |
| `ChatRequest.ListIncoming` | Requests awaiting my response. |
| `ChatRequest.ListOutgoing` | Requests I sent. |
| `ChatRequest.Get` | Single request detail + status. |
| `ChatRequest.Accept` | `Accepted`; returns `chat_session_id` for messaging. |
| `ChatRequest.Reject` | `Rejected`. |
| `ChatRequest.Cancel` | `Cancelled` (sender or policy). |

### 6.7a Likes

| Action | Purpose |
|--------|---------|
| `Like.GetMeta` | Send/unlock remaining quotas for viewer + received counts. |
| `Like.GetReceived` | Cached list of people who liked me (locked always; unlocked hidden after DirectChat). Embedded profiles include viewer `liked` (5.14.0+). |
| `Like.Send` | Consume `like_send` quota; one-time; mutual → free unlock + DirectChat + Jalali system message + `LikesMatched` event to the receiver of the second like (one-way likes emit `LikedYou`). Response `already_chatting` when the DirectChat already existed (Web SPA prompts instead of auto-jumping). Web SPA exposes Like on public profiles (Discover), AI Match (including locked cards), and revealed chat partners — not only the likes inbox. Whether the viewer already liked a member is on discovery cards / PublicProfile as `liked` (contract **5.14.0+**; no separate status probe). |
| `Like.Unlock` | Consume `like_unlock` quota to reveal who liked me. If a DirectChat already exists, unlock stamps `chat_session_id` and the Web SPA offers “open existing chat” without emptying the inbox first. |
| `Chat.Unmatch` | Permanent unmatch from any shared non-Support chat: Global-block partner, End all shared sessions, soft-delete actor inbox, partner sees `Unmatched` system message; messaging stays disabled. |

Web SPA navigation (5.12.0): BottomNav is **Games** · Discover · Chat · **Likes** · Profile. **Plans** is reached from the Profile menu (and home plan card). Home (`/`) remains reachable outside BottomNav.

### 6.7b Profile views (6.9.0)

| Action | Purpose |
|--------|---------|
| `ProfileView.GetMeta` | Unlock remaining quota + received counts. |
| `ProfileView.GetReceived` | Cached list of people who viewed my single profile (locked always; unlocked hidden after DirectChat). Client blurs when `unlocked` is false. |
| `ProfileView.Record` | Idempotent upsert: first visit inserts + emits `ProfileViewed`; revisit bumps `last_viewed_at` only. Platforms call this **only** on single-profile open — not from list cards; not via `GET /profile/{id}`. |
| `ProfileView.Unlock` | Consume `profile_view_unlock` quota to reveal who viewed me. No free unlock via DirectChat. If DirectChat exists, stamps `chat_session_id` / `has_direct_chat`. |

Web SPA: `/profile-views` inbox + Home / Profile menu; Admin Customer 360 Profile Views section.

### 6.7 Random matching

| Action | Purpose |
|--------|---------|
| `RandomMatch.JoinQueue` | Preference: `Anyone` / `MaleOnly` / `FemaleOnly`; validate profile rules. |
| `RandomMatch.LeaveQueue` | Cancel search. |
| `RandomMatch.GetStatus` | `Searching` / matched / none. |
| `RandomMatch.RevealPartnerProfile` | Free (FeatureGate only) → partner `Revealed` for this session. |

### 6.8 Direct chat

| Action | Purpose |
|--------|---------|
| `DirectChat.SendMessage` | Send message to `target_user_id`; find-or-create persistent `DirectChat` session, then deliver. While gate is pending, initiator follow-ups consume `direct_message` quota again via this action. |
| `DirectChat.Accept` | Recipient accepts a pending DirectChat (free); unlocks normal free chat; posts `DirectChatAccepted` system message (no like-match heart). |
| `DirectChat.Reject` | Recipient declines a pending DirectChat (free); Ends session; hides recipient inbox; blocks further DMs. |

### 6.9 Chat sessions (all types)

| Action | Purpose |
|--------|---------|
| `Chat.GetActive` | Most recently messaged thread (Redis-backed). |
| `Chat.ListSessions` | Unified inbox for the member: all product lines with messages, sorted pin → `last_message_at`. Partner title follows visibility rules (anonymous link: recipient sees alias; link sender sees recipient name; direct chat: always revealed). |
| `Chat.GetSession` | Open a thread by id. |
| `Chat.PinSession` / `Chat.UnpinSession` | Per-member pin on inbox row. |
| `Chat.MuteSession` / `Chat.UnmuteSession` | Per-member mute on inbox row; suppresses chat-message alerts for that member only. |
| `Chat.ListMessages` | Session history: paginated newest-first (`page`), poll newer with `after_id`, load older with `before_id`. |
| `Chat.SendMessage` | `Text` or `Media` (optional `body` caption on media); optional `reply_to_message_id`; deliver to partner on active platform. Image/video support **Normal**, **TimedCountdown**, and **ViewOnce** view modes (recipient sees locked placeholder until open; expires after timer or first close). Web SPA records voice in-app and sends as `Voice` media. Supports `AnonymousLink` for authenticated members (guests use anonymous-link reply). |
| `Chat.MarkSessionRead` | Advance viewer read cursor (`last_read_message_id`); clears `unread_count`; updates partner’s read-through for receipts. |
| `Chat.SetMessageReaction` / `Chat.RemoveMessageReaction` | One emoji per user per message (whitelist); updates inbox reaction summary when message is the thread’s last line. |
| `Chat.ShareProfile` | Optional: share extended profile in random chat (policy: free). |

Inbox list rows (`Chat.ListSessions`) expose denormalized `unread_count`, `last_message_read_state` (own last message), and `last_message_reactions_summary` for hub UI without loading the full thread.

### 6.10 Anonymous link

| Action | Purpose |
|--------|---------|
| `AnonymousLink.GetMyLink` | Personal link + optional regenerate. |
| `AnonymousLink.ResolveTarget` | Validate start payload (for compose flow). |
| `AnonymousLink.Send` | Send anonymous message to target. |
| `AnonymousLink.ListInbox` | Incoming anonymous threads. |
| `AnonymousLink.ViewMessage` | Reveal content to recipient. |
| `AnonymousLink.Reply` | Thread reply. |
| `AnonymousLink.Like` | Like sender message. |
| `AnonymousLink.BlockUser` | Block sender from future anonymous messages. |
| `AnonymousLink.ListBlocked` | Blocked anonymous senders. |
| `AnonymousLink.Unblock` | Remove block. |

### 6.11 Plans & purchase

| Action | Purpose |
|--------|---------|
| `Plan.List` | Purchasable catalog (`GET /plans`) — durations, IRR + discount, entitlements. Free tier is not a SKU. |
| `Plan.GetMe` | Current `subscription` / `scheduled` / `entitlements` / `remaining_quotas`. |
| `Plan.InitiatePurchase` | Start a gateway purchase for a chosen `plan_price_id` → returns a `redirect_url`. |
| `Plan.PurchaseStatus` | Poll a payment's status (`Pending` → `Paid`/`Failed`/…); subscription activates on the **core-side** gateway webhook. |
| `Plan.CancelPurchase` | Cancel an abandoned pending purchase (`POST /plans/purchase/{id}/cancel`); core re-verifies first. |

### 6.12 Referrals

| Action | Purpose |
|--------|---------|
| `Referral.GetMyCode` | Code + per-platform share URLs + active-platform `share_url`. |
| `Referral.ApplyCode` | Attach referrer (signup or grace window). |
| `Referral.ListInvites` | Status: `Invited` / `Qualified` / `Rewarded`. |
| `Referral.GetRewardsSummary` | Milestone progress (`qualified_count`, ladder, `next_milestone`). |

### 6.13 Notifications (cross-cutting)

| Action | Purpose |
|--------|---------|
| `Notification.List` | In-app notification feed. |
| `Notification.MarkRead` | Mark read. |
| `Notification.GetPreferences` | Which events go to which mode. |
| `Notification.UpdatePreferences` | Member preferences within policy. |

### 6.14 Blocks & safety

| Action | Purpose |
|--------|---------|
| `Safety.BlockMember` | Global block (discovery + requests + match + active chat teardown). |
| `Safety.UnblockMember` | Remove block. |
| `Safety.ListBlocks` | Blocked member ids/cards. |

**Global block side effects:** bidirectional enforcement; blocked members omitted from every discovery list fetch (including cached pages); active shared chat sessions ended; both members removed from random-match queue; new direct requests, direct messages, and chat messages rejected.

**Admin suspend/ban** (separate from member blocks) sets `account_status` to `Suspended` or `Banned`, returns `403` on all member API routes, ends all active sessions for the member, and leaves the random-match queue.

### 6.15 Settings

| Action | Purpose |
|--------|---------|
| `Settings.Get` | Member preferences (e.g. show full profile when sharing in random chat). |
| `Settings.Update` | Update allowed preferences. |

---

## 7. Administrator capabilities (business)

No client-specific admin; one **Admin** application (Web).

### 7.1 Economy

| Capability | Description |
|------------|-------------|
| Manage plans | Add / edit / activate / deactivate plans and prices (`1_month` / `6_months` / `1_year` IRR + discount). |
| Manage entitlements | Quota / binary / unlimited / denied per feature key; optional limits by gender. |
| Grant / revoke subscription | Manual `POST /admin/plans/members/{user}/grant` and `.../revoke`. |
| Set reward plan days | Signup / verification / quiz-win grant **N days** of a configurable reward plan (default `pro`). Profile completion no longer grants days (contract **11.0.0**). Referral uses hardcoded milestones (contract 10.0.0). |
| View revenue report | Actual gateway income (count, total Rial) from paid **subscription** purchases. |

### 7.1a Feature & game flags

| Capability | Description |
|------------|-------------|
| Toggle product features | Enable/disable random match, discovery, direct chat/requests, AI Match, anonymous link, chat AI suggest, and the games hub. Stored in `product_settings`, read via Redis cache. |
| Toggle games | Enable/disable Truth or Dare (start + match queue), TOD AI ask, and Quiz Battle independently. |
| Manage Quiz Battle content | Categories, Persian MCQ bank, bulk import, and per-question feedback analytics. |
| Quiz Battle plan gate | Queue join, start-in-chat, and power-ups require `quiz_battle` entitlement (binary). Winner reward is **N plan days** (draw pays nothing). |
| Beta users | Mark members with `is_beta` (from the Members list header) so they can use every feature/game even when disabled for everyone else. |
| Continuity rule | Only **Active** chat sessions and **Active** game sessions may continue. New queue joins, accepts, starts, and matcher pairing are blocked. Clients learn a feature is off when they attempt new usage (`503 Service Unavailable`, code `feature.disabled`, localized message). |

### 7.2 Referral program

| Capability | Description |
|------------|-------------|
| Referrer milestones | 5 → Pro, 10 → Plus, 20 → Ultra for 1 month each (once); `source=referral`. |
| Award trigger | `signup`, `onboarding_started`, or `onboarding_completed` (default) — defines **when an invite becomes Rewarded** and counts. |
| Share URL templates | Per-platform deep link patterns with `{code}` and optional `{app_url}`. |

### 7.3 Discovery

| Capability | Description |
|------------|-------------|
| Exhausted cooldown minutes | `discovery_exhausted_cooldown_minutes` (default **1440**). Per-viewer TTL after `POST /discovery/exhausted`. |
| Impression window days | `discovery_impression_window_days` (default **7**). Rolling window for Discovery soft-demote counts. |
| Quota period interval | `discovery_refresh_interval_minutes` (default **1440**) — wall-clock bucket for plan quotas that use `DiscoveryPeriod` (likes / discovery volume / DM). **Not** the browse-feed clock. |
| **Active-user window** | How recently a member must have been active to count as `ActiveNow`. |
| Max list size / page size caps | Abuse prevention (`discovery_max_list_size` default **200**). |
| Discovery Boost | Plan activation quota `discovery_boost_days` (1 per activate; Ultra-only in seed). Appear % and max-per-page unchanged. |

### 7.4 Matching

| Capability | Description |
|------------|-------------|
| Queue weights | Sliders for wait time, geography, age, verification, completeness. |
| Repeat match cooldown days | Anti-rematch window for Random Match. |
| AI Match unlock cooldown days | After unlock, exclude that candidate from the viewer's future AI Match lists for N days (one-way; 0 disables). |
| Queue eligibility | Minimum profile fields per `MatchPreference`. |

### 7.5 Members & moderation

| Capability | Description |
|------------|-------------|
| Search member | By id, platform id, phone policy. |
| Customer 360 | Per-member admin workspace at `/admin/members/{id}`: **Overview**, **Analytics**, Interaction, Economy, Referrals, Matching, Trust. Operational tabs hold lists/ledgers; Analytics is the behavior dashboard (see §7.6). |
| Suspend / ban | Block all actions. |
| Delete account (admin) | Permanently soft-delete member (irreversible). Purges PII, platforms, inbox, and Redis; preserves chat history for partners and financial ledger. Requires audit reason. |
| Self-delete + exit survey | Members delete themselves from Settings after a mandatory admin-configured questionnaire (Single/Multi/FreeText/Scale) and typing `حذف`. Same anonymization as admin delete; answers stored with snapshots for churn analytics. Contract **6.7.0**. |
| Exit survey admin | Manage dynamic deletion questions/options/sort order; view aggregate reasons and free-text answers (`/admin/account-deletion/*`). |
| Force end session | Safety. |
| View reports | Discovery / chat reports. |

### 7.6 Analytics (read-only)

| Metric | Examples |
|--------|----------|
| Members | Total, verified %, by platform, by province. |
| Engagement | Active sessions, messages/day, queue time percentiles. |
| Economy | Plans purchased (IRR), active subscriptions, quota usage, referral plan-days. |
| Funnels | Signup → verify → first random → first request. |

#### Customer 360 Analytics tab (`/admin/members/{id}` → Analytics)

**Per-member** product analytics so ops/product can track how **one** user behaves — not a copy of the fleet dashboard. Contract **5.24.0**.

| Section | What it shows |
|---------|----------------|
| Health strip | Recency, stickiness (active days / window), activation (onboarding / first match / message / spend), feature breadth, primary feature, payer flag, open-report risk |
| Persona (derived) | `Onboarding` / `Lurker` / `Matcher` / `Chatter` / `Gamer` / `Payer` / `AtRisk` from recency + primary feature + spend/risk |
| **Feature usage (required)** | Matrix for product features + games: status (`never` / `tried` / `adopted` / `power`), window & lifetime counts, quota usage, success metrics, intensity bar, first/last use, adoption path |
| Activity charts | Daily presence hours + messages; presence by hour; volume by hour (messages/likes/matches/chat starts); day×hour heatmap (Asia/Tehran) |
| Social funnel | Likes sent → matched → messaged (this member) |
| Time to value | Hours from signup to onboarding complete, first session/match/message, first inbound reply, first spend |
| Chat behavior | Window-scoped sent/received, threads, reply attractiveness, product-line mix (lists stay on Interaction) |
| Economy behavior | Payer, grant share of inflow, current plan, remaining quotas (subscription history stays on Economy) |
| Trust snapshot | Reports filed/received/open, blocks given/received (tables stay on Trust) |
| Engagement tier | Same 7d lurker/light/core/power thresholds as fleet analytics, scored for this member only |

**Range:** `7d` / `30d` / `90d` / `all` (default 30d) on `GET /api/admin/members/{user}/analytics`.

**Data sources (v1):** `user_activity_events` (hourly presence), domain tables (chats, likes, matches, queues, games, AI Match, tag-pair), and `member_subscriptions` / quota usage. Free Discovery browse / unpaid AI Match list views are **not** fully tracked — UI marks those rows as paid-only signals.

**Caching:** ~60s per member+range (`admin:member_user_analytics:{userId}:{range}`). See [releases/v5.24.0.md](../platform-integration/releases/v5.24.0.md).

#### Member analytics page (`/admin/members/analytics`)

Aggregate **all-time** insights for product operators. Primary metrics use **active members only** (`is_admin = false`, `account_status = Active`, not soft-deleted). Suspended / banned / deleted accounts appear only in the **Trust & moderation** section. **Do not confuse** with Customer 360 Analytics (per-user).

| Section | What it shows |
|---------|----------------|
| Summary KPIs | Active count, gender balance score, onboarding completion, DAU/WAU/MAU stickiness, verified %, match rate, payer conversion, 7-day retention |
| Demographics | Gender donut, age buckets (`under-16`, `16-18`, `18-24`, …; `unknown` = missing birth date), gender×age, top provinces/cities — only members with **name + birth date + city** |
| Onboarding funnel | Signup → AI start → in progress → completed → first interaction (percents of total members); no micro drop-off |
| Profile completeness | Score buckets, photo/bio rates, average tag coverage matrix |
| Engagement & growth | Activity buckets, signup trend, avg sessions/messages |
| Hourly activity | Engaged users by hour of day (Asia/Tehran) with gender split, volume overlays, day×hour heatmap; windows: today / 7d / 30d |
| Cohort retention | Classic D1/D3/D7, reactivation, churn risk + 12 weekly cohorts × weeks 0/1/2/4/8 (last-active proxy) |
| Social conversion funnel | Like → match → first message, median thread depth, reply latency P50 (7d) |
| Time to value | Median time to first social action / first match, day-0 activation (30d signup cohort) |
| Market health | Gender engager gap by hour, acceptance by sender gender, outbound pressure, fresh supply |
| Engagement tiers | Lurker / light / core / power + share of messages from top 10% |
| Social interactions | Chat requests and direct messages (today / 7d / all-time), acceptance rate, post-onboarding conversion |
| Monetization | Payer conversion, paid subscription IRR, plan mix |
| Referral | Organic vs referred, referral status funnel |
| Trust & moderation | Suspended / banned / deleted counts, reports, blocks, deletion reasons |

**Caching:** Snapshot is cached for **15 minutes** (`admin:member_analytics:v4`). Scheduler warms it via `admin:warm-member-analytics` every 15 minutes. Admins can force rebuild with **Refresh now** (`POST /api/admin/analytics/members/refresh`). Presence heartbeats also write at-most-one row per user-hour into `user_activity_events` for presence AU. Contract **6.8.0** (buckets / min age) — see [releases/v6.8.0.md](../platform-integration/releases/v6.8.0.md); KPI surface from **5.3.0**.

#### Engagement leaderboard (`/admin/members/leaderboard`)

Ranks **active members only** by a message-first weighted engagement score so ops can see who is most interactive in the Mini App. Contract **5.25.0**.

| Control | Behavior |
|---------|----------|
| Ranges | `today` (since 00:00 Asia/Tehran), `last_7d`, `last_30d` (rolling), `all` |
| List | Top **50**; ranks 1–3 highlighted as a podium |
| Click | Summary dialog (metrics + score breakdown) + link to Customer 360 |

**Score (message-first):**

`messages_sent×10 + messages_received×6 + matches×5 + likes_given×1 + likes_received×2`

| Metric | Source | Notes |
|--------|--------|-------|
| Messages sent / received | `chat_messages` (+ inbox join for received) | Soft-deleted included; **System** content and **Support** product line excluded |
| Likes given / received | `member_likes.created_at` | |
| Matches | `member_match_history` + mutual likes with `matched_at` | Random-match history + like matches; each participant counted once per event |

Ties break by `messages_sent` desc, then `user_id` asc. Games / discovery / plans are **not** in the score (see Customer 360 Analytics for those).

**Caching:** **5 minutes** per range (`admin:member_leaderboard:v1:{range}`). Scheduler warms all ranges via `admin:warm-member-leaderboard` every 5 minutes. **Refresh now** → `POST /api/admin/analytics/members/leaderboard/refresh`. See [releases/v5.25.0.md](../platform-integration/releases/v5.25.0.md).

### 7.7 System messages

| Capability | Description |
|------------|-------------|
| Broadcast | Optional announcement to all or segment (per platform templates). |

### 7.8 AI onboarding customization

| Capability | Description |
|------------|-------------|
| Manage steps | Add, edit, enable/disable, reorder, or delete any onboarding step (built-in or admin-created). Admin-facing `title` (fa/en) labels each step. |
| Edit prompts | Per-step localized **copy** (fa + en) for fixed assistant messages — base data asks, location flow, three static tag questions (`self_tags_life_values`, `desired_tags_appearance`, `desired_tags_preferences`), photo intro/reminders, match-preview estimate + samples intro + feedback copy, behavior wrap-up, confirm follow-up. |
| Match preview candidate count | `extraction_config.candidate_count` on the `match_preview` step (admin-editable, default 3). |
| Photo skip toggle | `ai_onboarding_photo_skippable` — **no-op** for skip behavior (contract **7.3.0**; photo step cannot be skipped). |
| Photo face gate | `ai_onboarding_photo_analysis_enabled` (default **on**) — when on, gallery/onboarding/avatar uploads are checked with the local MediaPipe face-detector **before save**; no face → reject. When **off**, uploads are stored as-is (ops kill-switch while the detector is unavailable). Appearance tags are never extracted from photos. |
| Tune AI system prompts | The 6 global LLM templates (`location`, `extract_self_soft`, `extract_desired_appearance`, `extract_desired_soft`, `profile_text_self_analysis`, `profile_text_desired_analysis`) are editable with documented `{{placeholders}}` (member name, collected tags, locale, lean catalogs, etc.) and revertable to baked-in defaults. |
| Hardcoded message steps | Define an ordered list of fixed assistant messages whose user answers get batched at the end and sent to the AI for tag extraction into a configured TagType + Self/Desired bucket. |
| Per-type minimums | Adjust minimum tags collected per TagType and max profile photos. Pick which base fields (display_name, gender, birth_date) onboarding must collect. |
| Preview without affecting users | Render a step's prompt with sample values to verify before saving. |
| Reset to defaults | Restore any single step or the entire flow back to baked-in defaults. Sessions already in progress keep their snapshot. |
| Incomplete onboarding reminders | Nudge Active members who never finished AI onboarding to open the Mini App. Admin settings: `onboarding_incomplete_reminder_enabled`, `*_delay_hours` / `*_interval_hours` / `*_max_repeats`, plus editable `*_message` and `*_button_text`. Emits webhook `OnboardingIncompleteReminder` (contract **5.20.0**). |

---

## 8. Events clients should handle (push / poll / WebSocket)

| Event | Web SPA (Reverb) | Messenger (webhook) | Poll fallback |
|-------|------------------|---------------------|---------------|
| `MatchFound` | yes — `MemberNotificationReceived` | yes — all linked platforms | notifications API |
| `ChatMessageReceived` | yes — `ChatMessageReceived` on session channel | yes — active platform only | `GET /chat/messages?after_id=` |
| `ChatRequestReceived` | yes | yes — all linked (recipient) | notifications API |
| `ChatRequestUpdated` | yes | yes — initiator only (accept/reject); cancel/expire also push to Web | outgoing requests API |
| `AnonymousMessageReceived` | yes | yes — all linked | anonymous-link inbox |
| `ProfileRevealed` | yes | yes — partner links | session GET |
| `ReferralQualified` | yes | yes — referrer links | `GET /referral/rewards-summary` |
| `ReferralMilestoneReached` | yes | yes — referrer links | `GET /plans/me`, `GET /referral/rewards-summary` |
| `WalletBalanceChanged` | — | **no** | Retired in **7.0.0** — poll `GET /plans/me` |
| `DiscoveryListRefreshed` | — | **no** | `GET /discovery/meta` |

Inbox rows, read receipts, reactions, message deletes, message edits, chat soft-deletes, and random-match status update over dedicated Reverb events (`ChatInboxUpdated`, `ChatReadReceiptUpdated`, `ChatReactionUpdated`, `ChatMessagePersisted`, `ChatMessageUpdated`, `ChatMessageDeleted`, `ChatSessionDeleted`, `RandomMatchStatusUpdated`) on the Web SPA. Outbound chat **send** and session action **writes** from the Web SPA use Echo whispers on the session channel (`client-send-message`, `client-mark-read`, `client-set-reaction`, `client-delete-message`, `client-edit-message`, etc.); REST equivalents remain for integrators and offline fallback where applicable. Soft-delete chat is **WS-only** via user-channel `client-delete-chat` (contract **5.1.0**). Send returns **202**; the SPA binds server message ids from `.ChatMessagePersisted`. Deleted messages are soft-deleted and purged from local cache via `.ChatMessageDeleted` plus Redis-backed missed sync on thread open (contract **2.23.0**). Edited text/captions update via `.ChatMessageUpdated` plus Redis missed-edit sync (contract **3.10.0**).

> **Messenger delivery (contract 2.0.0):** **WebSocket-first** for Mini Apps on `private-session.{id}` (hot path, lean payload v2). **Queued HTTP webhooks** remain for background/bot-only UI per [PLATFORM_INTEGRATION.md §9](../platform-integration/PLATFORM_INTEGRATION.md#9-flow-d--outbound-webhooks-core--you). **Web delivery:** Laravel Reverb; gated by notification push preferences. Bridge token: [PLATFORM_INTEGRATION.md §4](../platform-integration/PLATFORM_INTEGRATION.md#mini-app-realtime-bridge-token).

---

## 9. Pricing & packaging (business defaults)

| Item | Default policy |
|------|----------------|
| Browse | **Free** (all pages in the period; contract **5.26.0**); volume capped by `discovery_profiles` quota |
| Discovery Boost | Plan quota `discovery_boost_days` |
| Direct request (send / accept) | **Free** (FeatureGate only) |
| Direct message (first session) | Plan quota `direct_message` (reactivation and later messages free after accept) |
| Random queue join (base + filters) | **Free** (FeatureGate only) |
| Random chat messaging | Free |
| Reveal partner in random chat | **Free** (FeatureGate only) |
| Like send / unlock | Plan quotas `like_send` / `like_unlock` |
| Profile-view unlock | Plan quota `profile_view_unlock` |
| AI Match unlock | **Free** (FeatureGate only) |
| Verification | Free (provider cost internal); success may grant **plan days** |
| Referral rewards | Marketing budget for milestone **1-month** Pro/Plus/Ultra grants (`source=referral`) |
| Plan purchase | User buys a **plan price** (plan + duration) via a payment gateway; IRR + discount snapshotted at initiate (see §4.2a) |

---

## 10. Out of scope for v1 (explicit backlog)

- Group chats
- Voice/video calls inside product
- AI moderation (manual reports only)
- Multiple concurrent `Active` sessions per member
- Cross-border / non-IRR currencies
- Public open API for third parties

---

## 11. Success metrics (product KPIs)

| KPI | Definition | Prometheus / Grafana (core) |
|-----|------------|------------------------------|
| DAU / MAU | Active on any platform | Phase 2 (SQL / scheduled gauge) — see [MONITORING.md](../engineering/MONITORING.md). Admin snapshot also exposes engagement-by-hour + presence samples ([§7.6](#76-admin--ops), contract **5.3.0**) |
| Engaged users by hour | Unique members with message/like/match/chat-start per hour (Asia/Tehran) | Admin Member analytics `hourly_activity` — not Prometheus v1 |
| Social conversion (like→match→message) | 7d funnel quality | Admin Member analytics `social_funnel` (contract **5.3.0**) |
| Classic D1 / D3 / D7 | Cohort active on day N after signup | Admin Member analytics `retention.classic` (contract **5.3.0**) |
| Match time P50/P90 | Queue → `Active` for `RandomMatch` | `nahsenas_random_match_wait_seconds` — Product KPIs dashboard |
| Reveal rate | % random sessions with at least one `RevealRandomMatchProfile` | `nahsenas_random_match_reveal_total` / `nahsenas_random_match_completed_total` |
| Request accept rate | Accepted / `Pending` | `nahsenas_direct_requests_total{action="accepted"}` / `created` |
| Plan ARPU | IRR purchased per MAU | `nahsenas_payment_revenue_irr_total` + admin revenue report (paid subscription purchases) |
| Referral coefficient | **Achieved** (`Qualified`) referrals per member | `nahsenas_referrals_qualified_total` |
| Discovery page-2+ rate | % list fetches that are page 2+ (Prometheus bucket; no durable max-page analytics) | `nahsenas_discovery_list_fetches_total{page_bucket="2+"}` |
| Active-in-list rate | % list slots filled with `ActiveNow` members at period build | Admin/analytics (not in-process v1) |
| List stability satisfaction | Support tickets about “list jumping” (target: near zero) | Qualitative / support tooling |
| Omnichannel delivery success | % messages delivered within 5s on active platform | Sync `nahsenas_integration_webhook_http_requests_total` (core HTTP in-request); integrator messenger push recommended |

---

## 12. Glossary

| Term | Definition |
|------|------------|
| **Client** | Bale, Telegram, or Web app — UI only. |
| **Integration service** | Backend that proxies messenger ↔ product API. |
| **Product API** | Single backend all clients use. |
| **Active platform** | Where live **chat** messages are delivered. |
| **profile_snapshot** | Per-platform profile fields known to core schema. |
| **metadata** | Per-platform extra fields stored in `user_platforms`, not exposed in member profile v1. |
| **List period** | Time window where browse order and membership are fixed. |
| **Referral achieved** | Referred member reached `Qualified`; triggers plan-days payout and `Rewarded`. |
| **Reveal** | Free FeatureGate action to see random partner profile. |
| **Direct request** | `DirectRequest` product line — request/accept before chatting. |
| **Direct chat** | `DirectChat` product line — instant message to another member (pending until accept when quota is consumed). |
| **Plan** | Account-wide subscription (Free template or paid Pro/Plus/Ultra). Quotas replace coins. |
| **Customer 360** | Admin workspace for one member (`/admin/members/{id}`): Overview, Analytics, Interaction, Economy, Referrals, Matching, Trust. |
| **Member analytics** | Fleet-wide aggregate dashboard at `/admin/members/analytics` (not per-user). |
| **Feature usage (Customer 360)** | Per-feature adoption/intensity for one member, inferred from domain rows + plan quotas. |
