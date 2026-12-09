# Platform integration — release notes

Changelog for the **integration contract** (semver). See [CONTRACT.md](CONTRACT.md) for versioning rules.

---

## How to read this log

| Question | Answer |
|----------|--------|
| Must I update my integration service? | Check **Integrator must update?** in the table below, then read the linked release note. |
| Must I update my Mini App client? | Only if you use WebSocket for chat UI and the release changes `realtime_payload_version`. |
| Webhook-only bot with no Mini App? | Usually **no** — unless the release marks webhooks as breaking. |

---

## Quick compatibility

| Contract | Core deploy | Integrator must update? |
|----------|-------------|-------------------------|
| **11.2.0** | Member device geo store (`geo/me` upsert/clear/status via RPC); Customer 360 `has_geo` flag | **Recommended** for Mini Apps capturing device location |
| **11.1.0** | Admin Locations SPA (cities + provinces CRUD); public `/location/*` unchanged | **No** |
| **11.0.1** | Live Discovery PaidBoost on page 1 (no appear lottery / max-per-page); seen no longer blocks boost | **No** |
| **11.0.0** | Profile completion = optional badge (v2 checklist); remove profile-completion plan-day reward | **Must** if reward toast / old height+tag complete-profile UI |
| **10.0.0** | Referral milestones 5/10/20 → Pro/Plus/Ultra (1 month once); remove per-invite plan days; new `ReferralMilestoneReached`; breaking `rewards-summary` | **Must** for referral UI / webhooks |
| **9.0.0** | Plan matrix rewrite; 24h quota + exhausted clocks; Tag Pair consumable; Ultra-only boost; Free unlock/DM denied; games denied | **Must** for plan UI / Discovery cooldown / Tag Pair / DM / unlock / boost |
| **8.0.0** | Discovery: frozen feed until exhausted; per-user cooldown; required `POST /discovery/seen`; no location order | **Must** for Discovery browse UIs |
| **7.4.0** | Match preview: random diversified samples + city slot; remove `match_score` from onboarding candidates | **Must** if rendering `match_preview.candidates[].match_score` |
| **7.3.0** | Primary-face photo policy (secondary uploads free; social gates; Discovery candidates need primary+face) | **Must** for onboarding photo, edit-profile gallery, social UX |
| **7.2.0** | Optional profile `more_info` (job/education/lifestyle) + `GET /profile/more-info/options` | **Must** for edit-profile / PublicProfile clients that show these fields |
| **7.1.0** | Looking for onboarding chips + `users.looking_for` on Profile/PublicProfile | **Must** for AI onboarding / profile clients |
| **7.0.0** | Coins → subscription plans; Member Search removed; bootstrap `subscription`/`entitlements`/`remaining_quotas` | **Must** |
| **6.10.0** | Discovery free age/province filters + `POST /discovery/exhausted` period gate | **Recommended** for Discovery browse UIs; **Must** if re-fetching after deck end |
| **6.9.0** | Profile Views (who viewed me): explicit `POST /profile-views`, paid unlock, `ProfileViewed` webhook | **Recommended** if opening single profiles / who-viewed inbox |
| **6.8.0** | Min signup/profile age **16**; admin age buckets `under-16` + `16-18` (cache `admin:member_analytics:v4`) | **Recommended** if hardcoding “at least 13” or bucket key `13-17` |
| **6.7.0** | Member self-delete + dynamic exit survey (`GET/POST /account/deletion-survey|delete`); admin question CRUD + analytics | **Recommended** if Settings offers delete account |
| **6.6.0** | Dedicated Desired (partner-preference) tags APIs: `GET/PUT /profile/desired-tags`, `GET /own-tags?assignment=desired` | **Yes** if shipping Desired edit page |
| **6.5.0** | Profile/Public/Discovery `own_tags` include AI Self + `source`; `PUT own_tag_ids` replaces all collectable Self as `UserOwn` | **Yes** |
| **6.4.0** | Async catalog-only AI tag extract (3 prompts); complete before background LLM; tags may lag | **No** |
| **6.3.0** | AI onboarding location: extract-only LLM contract (static UX copy unchanged) | **No** |
| **6.2.0** | AI onboarding: 3 static tag questions + step titles; remove DB `single_question_only` | **Recommended** if Mini App hardcodes phase keys |
| **6.1.0** | Admin platform OTP login (`AdminLoginOtp`) + admin management APIs/SPA; email/password admin login removed | **Recommended** if bot delivers admin OTP |
| **6.0.0** | Static tag catalog: unify `tags`+`own_tags`; AI cannot create tags; `tag_id === id`; remap matching ids | **Yes** if sending old vocabulary `tag_id` as `desired_tag_ids` / search `tag_ids` |
| **5.32.0** | Admin Tags page (`/admin/tags`) — global `tags` CRUD + merge; Own tags tab unchanged | **No** (additive; admin SPA only) |
| **5.31.0** | Discovery gallery-photo priority + hard ~90/10 prev-feed cooldown; default feed cap **50** | **Recommended** if assuming 200-id multi-page feed or soft last-fill |
| **5.30.1** | Admin face-detection orphan `avatar_path` scan + purge (`scan-avatars`) | **No** (additive; admin SPA only) |
| **5.30.0** | Admin face-detection gallery scan + hard purge (`/admin/face-detection`, queue `core_admin_face_detection_scan`) | **No** (additive; admin SPA only) |
| **5.29.0** | Deterministic Self Appearance onboarding (`own_tag_appearance` / `own_tag_ids`) | **Yes** for Mini Apps / AI onboarding clients |
| **5.28.0** | Face-detect-only `POST /profile/photos/detect-faces` + onboarding partial-reject contract (`photos` + `rejected[]`) | **Optional** detect-faces; **Recommended** for onboarding photo platforms |
| **5.27.0** | Appearance own-tag groups (`GET /own-tags` → `groups`; per-facet single/multi validation on `PUT /profile`) | **Must** for own-tag picker UIs; **Recommended** if writing `own_tag_ids` |
| **5.26.0** | Free Discovery feed (one 200-id period list, slice pagination, no next-page coins / tags / admin rules) | **Must** for Mini Apps that paywall page 2; not for webhook-only |
| **5.25.0** | Admin engagement leaderboard (top 50 weighted social score; `GET/POST /admin/analytics/members/leaderboard`) | **No** (additive; admin SPA only) |
| **5.24.0** | Customer 360 Analytics tab (per-member feature usage + behavior charts; `GET /admin/members/{user}/analytics`) | **No** (additive; admin SPA only) |
| **5.23.0** | Customer 360 Interaction likes (admin sent/received/matched + unlocks; remove admin chat-requests list) | **No** (additive; admin SPA only) |
| **5.22.0** | Local MediaPipe face gate (sync upload reject, `profile.no_face_detected`, `has_face_in_profile`, match-preview filter; no OpenAI photo vision) | **Recommended** for clients that upload profile photos / avatars |
| **5.21.0** | DirectChat acceptance gate (`direct_chat_gate`, accept/reject, pending paid follow-ups, `DirectChatAccepted`) | **Recommended** for Mini Apps / clients with DirectChat UI |
| **5.20.0** | Incomplete onboarding Mini App reminders (`OnboardingIncompleteReminder`) + admin copy/throttle settings | **Recommended** for messenger bots delivering product webhooks |
| **5.19.1** | Inbox exposes session `status` / `ended_at`; do not map denorm `is_active` → Ended | **Recommended** for Mini Apps that freeze from `.ChatInboxUpdated` |
| **5.19.0** | Global block Ends shared non-Support sessions + `Blocked` system message; persist re-checks Active/block; write-through block cache | **Recommended** for Mini Apps with chat UI (freeze thread after block/end) |
| **5.18.0** | `client-member-rpc` replay guard for mutating verbs; one open report per reporter/target (`discovery.already_reported`); `POST /discovery/report` throttled | **Recommended** for Mini Apps with a report UI (handle the new code) |
| **5.17.0** | Enriched `.ChatMessagePersisted` (body/content/media identity); no empty-stub rebind | **Must** for Mini Apps / custom chat UIs that rebind on Persisted |
| **5.16.0** | Restore `POST /chat/messages` HTTP allowlist for webhook bots; Mini Apps stay WS-only for product | **Recommended** for webhook bots that REST-send (broken under 5.0.0 410) |
| **5.15.0** | Discovery blended ranking + slate mix; new slots `Recommended` / `FreshFace`; soft inbound damping | **Recommended** if exhaustive `slot_type` switch — treat as open enum |
| **5.14.0** | Embed viewer `liked` on discovery cards + every PublicProfile; remove `GET /likes/to/{user}` | **Yes** if calling like-status probe — read `liked` from profile/list instead |
| **5.13.0** | Break (`preferences.break_enabled`) + paid Discovery Boost (`POST /discovery/boost`, `PaidBoost`, bootstrap `coin_costs.discovery.boost`) | **Recommended** for Mini Apps with discovery / settings / profile promote |
| **5.12.0** | Quiz Battle game (`quiz_battle`): Game chat line, queue by opponent gender, catalog spend-quote, new match/turn events | **Optional** until platform ships Quiz Battle UI/handlers |
| **5.11.0** | `LikesMatched` on mutual like; Unmatch RPC; AI Match reminder interval days; search max 1M | **Recommended** for likes / chat Mini Apps |
| **5.10.0** | `display_name` min length 3 on profile update, phone register, AI onboarding base data | **Recommended** if client still allows fewer than 3 chars |
| **5.9.0** | Discovery: hard demotion for ≥3 likes today (Tehran day) or offline >4 days / null `last_active_at` | **No** (order only; response shapes same) |
| **5.8.0** | DirectChat first-session prices by sender gender × target verification | **Recommended** if admin sets different DM prices per gender (bootstrap keys unchanged) |
| **5.7.0** | `client_message_id` stored on `chat_messages` and returned on listed messages | **Recommended** for clients doing optimistic sends |
| **5.6.0** | Per-conversation mute notifications (`Chat.MuteSession` / `Chat.UnmuteSession`) | **Optional** until Mini App mute UI |
| **5.5.0** | Admin custom messages webhook (`AdminMessage`) + broadcast delivery | **Recommended** for messenger bots |
| **5.4.0** | Privileged self-serve full re-onboarding reset (`POST /ai-onboarding/full-restart`) + `Member.is_beta`; miniapp splash → wizard → `/start` | **Recommended** for Mini Apps with admin/beta tooling |
| **5.3.0** | Admin member analytics KPIs: hourly activity, social funnel, time-to-value, market health, engagement tiers, classic retention | **No** (additive; admin-only) |
| **5.2.0** | Admin forced full re-onboarding (`session_kind: admin_forced`) | **Recommended** for Mini Apps with AI onboarding |
| **5.1.1** | AI Match unlock cooldown (`ai_match_cooldown_days`) + hard city→province→remote buckets | **No** (behavior only; response shapes same) |
| **5.1.0** | Soft-delete chat session (inbox) via `client-delete-chat` / `.ChatSessionDeleted` | **Recommended** for WS Mini Apps with inbox UI |
| **5.0.1** | Document / require `platform` on `client-member-rpc` (= `X-Platform`) | **Yes** for Mini Apps that omit `platform` on RPC |
| **5.0.0** | Member product over WebSocket RPC; member HTTP 410; non-expiring bridge tokens | **Yes** (Mini App / member clients) |
| **4.2.1** | Safe Docker disk hygiene (log rotation + auto image prune; never volume prune) | No (ops only) |
| **4.2.0** | Profile photos 25 MiB; chat media 50 MiB all kinds; GD image compression on store | **Recommended** if hard-coding old upload size limits |
| **4.1.0** | `has_chat` from daily Redis never-chatted SET (any chat_sessions row; stale until 05:00 Tehran rebuild) | **Recommended** if assuming instant freshness or DirectChat/RandomMatch-only |
| **4.0.0** | Drop member `tags` on Profile/PublicProfile/Discovery; slim `own_tags` + onboarding `self_text`/`desired_text` | **Yes** if rendering Self/Desired chips on those surfaces |
| **3.13.1** | Curated Persian own-tags starter dataset for Iranian Gen Z (admin-import content only) | No (no API/contract shape change) |
| **3.13.0** | Versioned `profile_completed` + `ProfileCompletionBonus` on height/own tags (not AI onboarding) | **Recommended** if bonus / complete-profile UI follows onboarding |
| **3.12.0** | PublicProfile `tags.desired` + profile cache invalidation on tag/text writes | Optional if rendering Desired tags on stranger profiles |
| **3.11.0** | Discovery cards: `tags.{self,desired}` + `self_text` / `desired_text` | Optional if rendering tags / AI blurbs on discovery |
| **3.10.0** | Edit message (body/caption, `.ChatMessageUpdated`, Redis missed-edit sync, 48h window) | **Recommended** for WS Mini Apps with local cache |
| **3.9.0** | Discovery Default: real impression page demotion + lifetime never-chatted ranking | No (order changes; response shapes same) |
| **3.8.0** | Profile `self_text` / `desired_text` + last-stage synthesis; admin onboarding gaps + WS batch | **Recommended** if rendering AI profile texts / public profile copy |
| **3.7.0** | Bootstrap slim `profile.province` / `profile.city` + forever warm bootstrap/own-profile caches | **Recommended** for near-me / location filters on cold start |
| **3.6.0** | AI onboarding `choice_options` multi-select chips on tag_collection steps | **Recommended** for onboarding Mini Apps (reduce free-text drop-off) |
| **3.5.0** | HTTP `presence` on discovery cards + PublicProfile (chat privacy rules; snapshot at fetch time) | Optional if showing online / last seen in discovery or profile UI |
| **3.4.0** | Discovery + public profile viewer `chat_session_id` (existing DirectChat) | Optional if opening existing DM from discovery/profile |
| **3.3.0** | Discovery + public profile `has_chat` flag per member | Optional if showing chat-history badges in discovery / profile UI |
| **3.2.0** | Bootstrap DM coin costs + LikedYou `from_display_name` | Recommended if discovery CTA prices / liker name in bot |
| **3.1.0** | Bootstrap `coin_costs.like.send` / `like.unlock` (drop random_search keys) | **Yes** if using bootstrap coin_costs |
| **3.0.0** | Slim `GET /miniapp/bootstrap` (drop account/incoming/match/verification; minimal `profile`) | **Yes** if using bootstrap |
| **2.31.0** | Bootstrap `likes.received_count` (visible likes-list count) | Optional if using bootstrap for likes badge |
| **2.30.1** | Likes: `already_chatting` on mutual match + Web SPA existing-chat dialog | Optional if auto-opening chat on match |
| **2.30.0** | Member Likes: send/unlock, mutual match DM, LikedYou | Recommended if exposing likes Mini App UI / webhooks |
| **2.29.0** | Profile `height` + admin-curated own tags; member search height range | Recommended if editing profile or search Mini App UI |
| **2.28.0** | Member Search (`member_search`): paid filters, Redis result TTL, admin pricing/refund | Recommended if exposing search Mini App UI |
| **2.27.0** | Discovery rule engine + location-first ranking, chat-session demotion, impression rotation | No (additive; list order changes) |
| **2.26.0** | Customer 360 lazy per-tab APIs + Interaction transcript (chat requests + read-only messages) | No (additive) |
| **2.25.0** | Hardcoded-step `ok` quick reply (باشه) on AI onboarding status | Recommended for onboarding Mini Apps |
| **2.24.0** | Expose `max_photos` on AI onboarding status + `/profile/photos*` gallery | Recommended if hard-coding a photo limit |
| **2.23.0** | Delete message (soft delete, `.ChatMessageDeleted`, Redis missed-delete sync) | Recommended for WS Mini Apps with local cache |
| **2.22.0** | Admin member analytics: demographics cohort, age 13–17, simplified onboarding funnel, social interactions (chat request + DM) | No (additive) |
| **2.21.0** | Admin support tickets inbox + admins as support participants | No (additive) |
| **2.20.0** | AI onboarding tag restart (`POST /ai-onboarding/restart`); admin restart + quota restore | Recommended (settings UI) |
| **2.19.0** | AI Match active-chat exclusion, free unlock on DirectChat, profile 422 removed | No |
| **2.18.2** | Settings + bootstrap read-cache bugfixes | No |
| **2.18.1** | Fast WS fetch: direct socket reply (no broadcast queue) | No |
| **2.18.0** | WS fetch inbox/messages (`client-fetch-*` + `*.Fetched`); bootstrap embeds `realtime` | Recommended for WS Mini Apps |
| **2.17.4** | Read API latency optimization (auth cache, endpoint Redis caches, optional `GET /miniapp/bootstrap`) | No |
| **2.17.3** | Self DirectRequest hardening (`chat_request.self` + DB CHECK); viewer never in Discovery/AI Match | No |
| **2.17.2** | AI Match free-slot policy: first list rank #1 free; later lists all locked | Recommended if hardcoding free slots |
| **2.17.1** | Match preview: 3 candidates by default; rate all; immediate Desired tags on like/dislike; optional `reason` | Recommended if short-circuiting after first rating or requiring `reason` |
| **2.17.0** | Admin account deletion (`POST /admin/members/{user}/delete`); `AccountStatus.Deleted`; `chat.partner_deleted` when messaging deleted partner | No (additive) |
| **2.16.2** | AI onboarding: reliable step progression (backend empty-turn recovery + Web SPA `pending_replies` handling) | No |
| **2.16.1** | AI onboarding: location → first Self tag uses static `prompts.ask` (no LLM); empty phase advances always emit next opening | No (superseded by 2.16.2 deploy) |
| **2.16.0** | AI Match async list: `GET /ai-match/list` returns **202** while generating; poll until **200**; Redis-cached list until period expiry | **Yes** if you call AI Match list API |
| **2.15.0** | Fast AI onboarding: deferred batch tag extraction; static tag questions; sub-second tag chat turns | No (same endpoints; tags assigned at end) |
| **2.14.0** | Mini App direct Core REST via member token mint (`POST /api/account/member-token`) + `X-Platform` header on Sanctum clients | **Recommended** for lower Mini App latency; proxy + bridge token unchanged |
| **2.13.0** | WS-first send + ephemeral WS + `.ChatMessagePersisted`; WS persist inline in Reverb handler; REST persist via queue; post-persist inbox/webhook inline after `.ChatMessagePersisted`; Web SPA WS-only thread commands + entry window sync (20 msgs) + Telegram-style header status (partner presence/typing + online-status privacy); REST send **202** (no immediate `id`); progressive media loading (`thumbnail_url` on WS + blur-up photos) | **YES** if POST send expects immediate `id`; **YES** for WS chat Mini Apps |
| **2.12.1** | Chat photo thumbnails + batch signed media URLs | No (additive) |
| **2.12.0** | Chat send hot-path performance (single upsert inbox, Redis session/block cache; ≤7 DB queries warmed) | No |
| **2.11.0** | Support chat + support agents + `support` feature flag + support webhooks | No (additive) — optional support/agent webhook handlers |
| **2.10.0** | Admin feature/game flags + beta users + `feature.disabled` (`503`) | No (additive) |
| **2.9.0** | Truth or Dare games + match queue + AI chat suggest | No (additive) — optional games UI / webhooks |
| **2.8.2** | Admin-configurable chat request pending cap + TTL | No |
| **2.8.1** | Admin-configurable normal media signed URL expiry | No (additive) — recommended if you cache `media_url` |
| **2.8.0** | Referral deep links + configurable award trigger | No (additive) — recommended for referral share/deep links |
| **2.7.0** | AI Match daily reminders + first-list-free policy | No (additive) — optional handler for `AiMatchDailyReady` |
| **2.6.0** | Post-onboarding profile photo gallery (`/profile/photos*`) + `photos[]` on discovery cards | No (additive) — adopt for an edit-profile photo manager and gallery-first cards |
| **2.5.0** | Chat request accept charging + gender exemption on accept | No (additive) — adopt to show accept cost and handle 402 |
| **2.4.0** | Cancel an abandoned pending coin purchase (gateway-verified) | No (additive) — adopt to close the top-up poll loop |
| **2.3.0** | Optional (admin-toggled) photo analysis in the onboarding photo step | No (additive) |
| **2.2.0** | Coin purchases (BluePay) + dynamic coin plans | No (additive) — adopt to enable top-up |
| **2.0.0** | Hot-path chat delivery + WS payload v2 | **YES** if Mini App uses WS for chat UI |
| **1.x** | Legacy (webhook-primary chat) | No action if webhook-only |

---

## Releases

| Version | Date | Summary | Details |
|---------|------|---------|---------|
| [11.2.0](releases/v11.2.0.md) | 2026-10 | Member device geo storage (`geo/me` via client-member-rpc) + admin `has_geo` | **Recommended** |
| [11.1.0](releases/v11.1.0.md) | 2026-10 | Admin Locations catalog (cities + provinces CRUD) | **No** |
| [11.0.1](releases/v11.0.1.md) | 2026-10 | Live Discovery PaidBoost (no appear % / max cap); seen does not block boost | **No** |
| [11.0.0](releases/v11.0.0.md) | 2026-10 | Profile completion badge v2 (bio/more_info/Self tags/primary); no reward | **Must** if reward / complete-profile UI |
| [10.0.0](releases/v10.0.0.md) | 2026-10 | Referral milestones 5/10/20 → Pro/Plus/Ultra; remove per-invite plan days | **Must** for referral |
| [9.0.0](releases/v9.0.0.md) | 2026-10 | Plan policy overhaul; 24h Discovery clocks; Tag Pair quota; Ultra-only boost | **Must** |
| [8.0.0](releases/v8.0.0.md) | 2026-10 | Discovery ranking + per-user exhausted cooldown; required `POST /discovery/seen` | **Must** for Discovery browse UIs |
| [7.0.0](releases/v7.0.0.md) | 2026-09 | Coins → subscription plans; Member Search removed | **Must** |
| [6.10.0](releases/v6.10.0.md) | 2026-09 | Discovery free age/province filters + `POST /discovery/exhausted` | **Recommended** for Discovery browse; **Must** if re-fetching after deck end |
| [6.9.0](releases/v6.9.0.md) | 2026-09 | Profile Views (who viewed me): `POST /profile-views`, paid unlock, `ProfileViewed` | **Recommended** if opening single profiles / who-viewed inbox |
| [6.8.0](releases/v6.8.0.md) | 2026-09 | Min signup age 16; admin age buckets `under-16` / `16-18`; cache `v4` | **Recommended** if hardcoding age-13 copy or bucket `13-17` |
| [6.7.0](releases/v6.7.0.md) | 2026-09 | Member self-delete + dynamic exit survey; admin question CRUD + analytics | **Recommended** if Settings offers delete account |
| [6.6.0](releases/v6.6.0.md) | 2026-09 | Desired (partner-preference) tags edit APIs | **Yes** if shipping Desired edit page |
| [6.5.0](releases/v6.5.0.md) | 2026-09 | Profile `own_tags` include AI Self + `source`; authoritative Self replace | **Yes** |
| [6.4.0](releases/v6.4.0.md) | 2026-09 | Async catalog-only AI tag extract | **No** |
| [6.3.0](releases/v6.3.0.md) | 2026-09 | AI location extract-only LLM contract (static UX copy unchanged) | **No** |
| [6.2.0](releases/v6.2.0.md) | 2026-09 | AI onboarding: 3 static tag questions + titles; drop `single_question_only` | **Recommended** if Mini App hardcodes phase keys |
| [6.1.0](releases/v6.1.0.md) | 2026-09 | Admin platform OTP login (`AdminLoginOtp`) + admin management | **Recommended** if bot delivers admin OTP |
| [6.0.0](releases/v6.0.0.md) | 2026-09 | Static tag catalog (unify `tags`+`own_tags`; AI select-only) | **Yes** if sending old vocabulary `tag_id` as filters |
| [5.32.0](releases/v5.32.0.md) | 2026-09 | Admin Tags catalog (global tags CRUD + Own tags tabs) | No (additive; admin SPA only) |
| [5.31.0](releases/v5.31.0.md) | 2026-09 | Discovery photo priority + hard cooldown; feed cap 50 | Recommended if assuming 200-id feed / soft last-fill |
| [5.30.1](releases/v5.30.1.md) | 2026-09 | Admin face-detection orphan avatar_path scan + purge | No (additive; admin SPA only) |
| [5.30.0](releases/v5.30.0.md) | 2026-09 | Admin face-detection gallery scan + hard purge | No (additive; admin SPA only) |
| [5.29.0](releases/v5.29.0.md) | 2026-09 | Deterministic Self Appearance onboarding (`own_tag_ids`) | **Yes** for Mini Apps / AI onboarding clients |
| [5.28.0](releases/v5.28.0.md) | 2026-09 | Face-detect-only `POST /profile/photos/detect-faces`; onboarding partial reject | Optional detect-faces; Recommended for onboarding photo platforms |
| [5.27.0](releases/v5.27.0.md) | 2026-09 | Appearance own-tag groups (sectioned picker + validation) | **Must** for own-tag picker UIs |
| [5.24.0](releases/v5.24.0.md) | 2026-08 | Customer 360 Analytics tab (per-member feature usage + behavior charts) | No (additive; admin SPA only) |
| [5.23.0](releases/v5.23.0.md) | 2026-08 | Customer 360 Interaction likes; remove admin chat-requests list | No (additive; admin SPA only) |
| [5.22.0](releases/v5.22.0.md) | 2026-08 | Local MediaPipe face gate; `has_face_in_profile`; match-preview filter | Recommended for photo upload clients |
| [5.21.0](releases/v5.21.0.md) | 2026-08 | DirectChat acceptance gate (`direct_chat_gate`, accept/reject) | Recommended for Mini Apps with DirectChat UI |
| [5.20.0](releases/v5.20.0.md) | 2026-08 | Incomplete onboarding Mini App reminders (`OnboardingIncompleteReminder`) + admin copy/throttle | Recommended for messenger bots |
| [5.19.1](releases/v5.19.1.md) | 2026-08 | Inbox `status` / `ended_at`; freeze from those fields — never denorm `is_active` | Recommended for Mini Apps freezing from inbox |
| [5.19.0](releases/v5.19.0.md) | 2026-08 | Global block Ends shared chats + `Blocked` system message; persist re-check; write-through block cache | Recommended for Mini Apps with chat UI |
| [5.18.0](releases/v5.18.0.md) | 2026-08 | WS RPC replay guard for mutating verbs; one open report per reporter/target; report throttle | Recommended for Mini Apps with a report UI |
| [5.17.0](releases/v5.17.0.md) | 2026-08 | Enriched `.ChatMessagePersisted` (body/content/media identity); no empty-stub rebind | **Must** for Mini Apps / custom chat UIs |
| [5.16.0](releases/v5.16.0.md) | 2026-08 | Restore `POST /chat/messages` HTTP allowlist for webhook bots; Mini Apps stay WS-only | Recommended for webhook bots that REST-send |
| [5.15.0](releases/v5.15.0.md) | 2026-08 | Discovery blended ranking + slate mix; slots `Recommended` / `FreshFace` | Recommended if exhaustive `slot_type` switch |
| [5.14.0](releases/v5.14.0.md) | 2026-08 | Embed `liked` on discovery + PublicProfile; remove `GET /likes/to/{user}` | **Yes** if using like-status probe |
| [5.13.0](releases/v5.13.0.md) | 2026-08 | Break + paid Discovery Boost (bootstrap costs, PaidBoost slot) | Recommended for Mini Apps with discovery / settings / promote |
| [5.12.0](releases/v5.12.0.md) | 2026-08 | Quiz Battle game (`quiz_battle`) | Optional until platform ships Quiz Battle |
| [5.11.0](releases/v5.11.0.md) | 2026-08 | LikesMatched, Unmatch, AI Match reminder interval, search max 1M | Recommended for likes / chat Mini Apps |
| [5.10.0](releases/v5.10.0.md) | 2026-08 | Display name minimum length (3) on write paths | Recommended if client allows fewer than 3 chars |
| [5.9.0](releases/v5.9.0.md) | 2026-07 | Discovery likes-today / long-offline global demotion | No (order only) |
| [5.8.0](releases/v5.8.0.md) | 2026-07 | DirectChat first-session prices by sender gender × target verification | Recommended if DM CTA prices differ by gender |
| [5.7.0](releases/v5.7.0.md) | 2026-07 | `client_message_id` stored on `chat_messages` and returned on listed messages | Recommended for optimistic-send clients |
| [5.6.0](releases/v5.6.0.md) | 2026-07 | Per-conversation mute notifications (`Chat.MuteSession` / `Chat.UnmuteSession`) | Optional until Mini App mute UI |
| [5.5.0](releases/v5.5.0.md) | 2026-07 | Admin custom messages webhook (`AdminMessage`) + broadcast delivery | Recommended for messenger bots |
| [5.4.0](releases/v5.4.0.md) | 2026-07 | Privileged self-serve full re-onboarding + `Member.is_beta` | Recommended (admin/beta Mini App tooling) |
| [5.3.0](releases/v5.3.0.md) | 2026-07 | Admin member analytics KPIs expansion (hourly, funnels, retention quality, tiers) | No (additive; admin-only) |
| [5.2.0](releases/v5.2.0.md) | 2026-07 | Admin forced full re-onboarding (`session_kind: admin_forced`) | Recommended for Mini Apps with AI onboarding |
| [5.1.1](releases/v5.1.1.md) | 2026-07 | AI Match unlock cooldown + hard city→province→remote buckets | No |
| [5.1.0](releases/v5.1.0.md) | 2026-07 | Soft-delete chat session (inbox); `client-delete-chat` / `.ChatSessionDeleted`; history cutoff | Recommended for WS Mini Apps |
| [5.0.1](releases/v5.0.1.md) | 2026-07 | WS RPC `platform` field (= `X-Platform`); Mini Apps must send on every `client-member-rpc` | **Yes** if Mini App omits `platform` |
| [5.0.0](releases/v5.0.0.md) | 2026-07 | Member product WS RPC; member HTTP 410; non-expiring bridge tokens | **Yes** (Mini App / member clients) |
| [4.2.1](releases/v4.2.1.md) | 2026-07 | Safe Docker disk hygiene (log rotation + auto prune; never volumes) | No (ops only) |
| [4.2.0](releases/v4.2.0.md) | 2026-07 | Profile 25 MiB / chat media 50 MiB + image compression on store | Recommended if hard-coding upload limits |
| [4.1.0](releases/v4.1.0.md) | 2026-07 | `has_chat` from daily Redis never-chatted SET | Recommended if assuming live / DirectChat-only |
| [4.0.0](releases/v4.0.0.md) | 2026-07 | Drop member `tags` on Profile/PublicProfile/Discovery; slim `own_tags` + onboarding texts | **Yes** if rendering Self/Desired chips |
| [3.13.1](releases/v3.13.1.md) | 2026-07 | Own-tags starter dataset (Iranian Gen Z) | No (content only) |
| [3.13.0](releases/v3.13.0.md) | 2026-07 | Versioned profile completion bonus (`profile_completed` / height + own tags) | Recommended if bonus UI after onboarding |
| [3.12.0](releases/v3.12.0.md) | 2026-07 | PublicProfile Desired tags + profile cache invalidation on tag/text writes | Optional if rendering Desired on stranger profiles |
| [3.11.0](releases/v3.11.0.md) | 2026-07 | Discovery cards: Self/Desired tags + `self_text` / `desired_text` | Optional if rendering tags / AI blurbs |
| [3.10.0](releases/v3.10.0.md) | 2026-07 | Edit message: body/caption, `.ChatMessageUpdated`, Redis missed-edit sync, 48h window | Recommended for WS Mini Apps |
| [3.9.0](releases/v3.9.0.md) | 2026-07 | Discovery Default impression page demotion + lifetime never-chatted ranking | No (order only) |
| [3.8.0](releases/v3.8.0.md) | 2026-07 | Profile self/desired texts + admin onboarding gaps / WS batch | Recommended if rendering AI profile texts |
| [3.7.0](releases/v3.7.0.md) | 2026-07 | Bootstrap `profile.province`/`city` + forever warm bootstrap/own-profile caches | Recommended for near-me Mini Apps |
| [3.6.0](releases/v3.6.0.md) | 2026-07 | AI onboarding `choice_options` multi-select chips on tag_collection | Recommended for onboarding Mini Apps |
| [3.5.0](releases/v3.5.0.md) | 2026-07 | HTTP `presence` on discovery cards + PublicProfile | Optional if showing online / last seen |
| [3.4.0](releases/v3.4.0.md) | 2026-07 | Viewer↔member `chat_session_id` on discovery + public profile | Optional if open-existing-DM CTAs |
| [3.3.0](releases/v3.3.0.md) | 2026-07 | Discovery + public profile `has_chat` | Optional if chat-history badges |
| [3.2.0](releases/v3.2.0.md) | 2026-07 | Bootstrap DM coin costs + LikedYou `from_display_name` | Recommended if discovery CTA prices / liker name in bot |
| [3.1.0](releases/v3.1.0.md) | 2026-07 | Bootstrap like coin costs (drop random_search keys) | **Yes** if using bootstrap coin_costs |
| [3.0.0](releases/v3.0.0.md) | 2026-07 | Slim Mini App bootstrap (breaking) | **Yes** if using bootstrap |
| [2.31.0](releases/v2.31.0.md) | 2026-07 | Bootstrap `likes.received_count` (visible list) | Optional if using bootstrap for likes badge |
| [2.30.1](releases/v2.30.1.md) | 2026-07 | Likes `already_chatting` + existing-chat dialog UX | Optional if auto-opening chat on match |
| [2.30.0](releases/v2.30.0.md) | 2026-07 | Member Likes: send/unlock, mutual match DM, LikedYou | Recommended if exposing likes |
| [2.29.0](releases/v2.29.0.md) | 2026-07 | Profile height + own tags; member search height range | Recommended if editing profile/search |
| [2.28.0](releases/v2.28.0.md) | 2026-07 | Member Search: paid filters, Redis TTL lists, admin pricing/refund | Recommended if exposing search |
| [2.27.0](releases/v2.27.0.md) | 2026-07 | Discovery rule engine; location-first ranking; chat-session demotion; impression rotation | No (list order changes) |
| [2.26.0](releases/v2.26.0.md) | 2026-07 | Customer 360 lazy tabs + Interaction (chat requests + read-only transcript) | No (additive) |
| [2.25.0](releases/v2.25.0.md) | 2026-07 | Hardcoded-step `ok` quick reply (باشه) on AI onboarding | Recommended for onboarding Mini Apps |
| [2.24.0](releases/v2.24.0.md) | 2026-07 | Expose `max_photos` on onboarding status + profile photo gallery | Recommended if hard-coding a photo limit |
| [2.23.0](releases/v2.23.0.md) | 2026-07 | Delete message: soft delete, WS push, Redis missed-delete sync | Recommended for WS Mini Apps |
| [2.22.0](releases/v2.22.0.md) | 2026-07 | Admin member analytics: valid demographics cohort, age 13–17, 5-step onboarding funnel, social interactions | No (additive) |
| [2.21.0](releases/v2.21.0.md) | 2026-07 | Admin support tickets; admins participate in support sessions | No (additive) |
| [2.20.0](releases/v2.20.0.md) | 2026-07 | AI onboarding tag restart (one-time self-serve); admin restart + quota restore | Recommended |
| [2.19.0](releases/v2.19.0.md) | 2026-07 | AI Match active-chat rules; free unlock on DirectChat; profile API no longer blocks locked candidates | No |
| [2.18.2](releases/v2.18.2.md) | 2026-07 | Settings + bootstrap read-cache bugfixes | No |
| [2.18.1](releases/v2.18.1.md) | 2026-07 | Fast WS fetch via direct socket reply (no broadcast queue) | No |
| [2.18.0](releases/v2.18.0.md) | 2026-07 | WS fetch for inbox/messages; bootstrap embeds realtime config | Recommended for WS Mini Apps |
| [2.17.4](releases/v2.17.4.md) | 2026-07 | Read API latency optimization; optional bootstrap endpoint | No |
| [2.17.3](releases/v2.17.3.md) | 2026-07 | Self DirectRequest hardening; viewer excluded from Discovery/AI Match | No |
| [2.17.2](releases/v2.17.2.md) | 2026-07 | AI Match: first list rank #1 free; later lists all locked | Recommended if hardcoding free slots |
| [2.17.1](releases/v2.17.1.md) | 2026-07 | Match preview: 3 candidates; rate all; immediate Desired tags; optional reason | Recommended if short-circuiting after first rating |
| [2.17.0](releases/v2.17.0.md) | 2026-07 | Admin account deletion; partner chat history preserved; `chat.partner_deleted` | No |
| [2.16.2](releases/v2.16.2.md) | 2026-07 | AI onboarding step progression + Web SPA pending_replies fix | No |
| [2.16.1](releases/v2.16.1.md) | 2026-07 | AI onboarding: location → static first Self tag; empty advances emit next opening | No |
| [2.16.0](releases/v2.16.0.md) | 2026-07 | AI Match async list (202 + poll); Redis list cache until midnight Tehran | Yes if using AI Match list |
| [2.15.0](releases/v2.15.0.md) | 2026-07 | Fast AI onboarding: deferred batch tag extraction; static tag questions | No (same endpoints) |
| [2.14.0](releases/v2.14.0.md) | 2026-07 | Mini App member token mint + direct Core REST + `X-Platform` header | Recommended for lower latency |
| [2.13.0](releases/v2.13.0.md) | 2026-07 | WS-first send; ephemeral WS; WS defer persist; Web SPA entry window sync + WS-only commands; progressive media loading | YES if POST send expects immediate `id` |
| [2.12.1](releases/v2.12.1.md) | 2026-07 | Chat photo thumbnails + batch signed media URLs for lean list hydration | No (additive) |
| [2.12.0](releases/v2.12.0.md) | 2026-07 | Chat send hot-path performance (batched inbox; p95 &lt;100ms server TTFB target) | No |
| [2.11.0](releases/v2.11.0.md) | 2026-07 | Support chat, support agents, masked agent sender, support webhooks | No (additive) |
| [2.10.0](releases/v2.10.0.md) | 2026-07 | Admin feature/game toggles, beta users, `feature.disabled` (`503`) | No (additive) |
| [2.9.0](releases/v2.9.0.md) | 2026-07 | Truth or Dare games, match queue, AI suggest, game webhooks/WS | No (additive) |
| [2.8.2](releases/v2.8.2.md) | 2026-07 | Admin-configurable outgoing chat request cap + TTL | No |
| [2.8.1](releases/v2.8.1.md) | 2026-07 | Admin-configurable normal media signed URL TTL; `expires=0` when disabled | No (additive) |
| [2.8.0](releases/v2.8.0.md) | 2026-07 | Referral per-platform share URLs; `member_sync.referral_code`; admin award trigger | No (additive) |
| [2.7.0](releases/v2.7.0.md) | 2026-07 | Daily AI Match reminders (`AiMatchDailyReady`); first-ever list fully free | No (additive) |
| [2.6.0](releases/v2.6.0.md) | 2026-07 | Post-onboarding `/profile/photos*` gallery management + ordered `photos[]` on discovery cards | No (additive) |
| [2.5.0](releases/v2.5.0.md) | 2026-07 | Coin charge when accepting chat requests; gender-based accept exemption | No (additive) |
| [2.4.0](releases/v2.4.0.md) | 2026-07 | Cancel an abandoned pending coin purchase; core re-verifies with the gateway before settling | No (additive) |
| [2.3.0](releases/v2.3.0.md) | 2026-07 | Admin toggle to store onboarding photos without AI vision analysis | No (additive) |
| [2.2.0](releases/v2.2.0.md) | 2026-06 | Coin purchases (BluePay gateway) + dynamic admin-managed coin plans | No (additive) |
| [2.1.0](releases/v2.1.0.md) | 2026-06 | Lean list HTTP schema; Web SPA IndexedDB cache; Web Push API | YES if polling list for `media_url` |
| [2.0.0](releases/v2.0.0.md) | 2026-06 | Chat hot/cold path split; immediate WS broadcast; lean realtime payload v2 | Required for low-latency Mini App chat |

---

## Upcoming (not released)

Documented in [PLATFORM_INTEGRATION.md](PLATFORM_INTEGRATION.md) as future contract minors:

| Planned | Contract | Description |
|---------|----------|-------------|
| Direct Mini App send | 2.1.0 | Scoped `chat:send` bridge token |
| Webhook skip on WS presence | 2.1.0 | Skip chat webhook when recipient is on session channel |
