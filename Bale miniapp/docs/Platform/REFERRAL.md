# Platform Referral — Contract 10.0.0

> Scope: **this repository** (Telegram Mini App + Bot). Upstream:
> Core [`releases/v10.0.0.md`](../Core/platform-integration/releases/v10.0.0.md) (referral milestone plan rewards).

## Overview

1. Parses `start_param=ref_{code}` from Telegram `initData` on auth.
2. Sends `member_sync.referral_code` on member-token mint (`POST /api/auth/telegram` → Core `POST /api/account/member-token`) for first register.
3. Best-effort grace apply for returning members: Mini App FE → Core `POST /referral/apply` via **WS** `client-member-rpc` after connect (`tryGraceApplyFromStartParam`). Platform auth must **not** call retired member HTTP.
4. Mini App loads referral hub via WS RPC (`code` + `rewards-summary` + `invites`).
5. Referral UI shows a milestone ladder (5 → Pro, 10 → Plus, 20 → Ultra), not per-invite plan days.

Set `NAHSENAS_CONTRACT_VERSION` to match Core (10.0.0+ for milestones).

## Milestone rewards (10.0.0)

| Successful invites | Plan | Duration |
|--------------------|------|----------|
| **5** | `pro` | `1_month` |
| **10** | `plus` | `1_month` |
| **20** | `ultra` | `1_month` |

A successful invite means the referee reached `Rewarded` under Core `referral_award_trigger` (default **onboarding completed**).

Per-invite plan-days / `total_coins_earned` are **removed**.

## Admin configuration (Core)

| Setting | Purpose |
|---------|---------|
| `referral_share_url_templates.Telegram` | e.g. `https://t.me/YourBot?start=ref_{code}` |
| `referral_award_trigger` | `signup`, `onboarding_started`, or `onboarding_completed` |

Thresholds/plans/duration are **hardcoded** in Core (not admin-editable).

Mini App uses `share_url` / `share_urls.Telegram` from `GET /referral/code` (WS RPC).
Core Web `/invite/{code}` URLs are never copied or shared — the platform rebuilds a
Direct Mini App link when Telegram template is missing or points at a non-`t.me` host.

## Deep links

| `start_param` | Behaviour |
|---------------|-----------|
| `ref_{CODE}` | Attach on first register; grace apply for existing members (FE WS) |
| `referral` | Open referral screen |

### Correct Telegram share URL

Direct Mini App (preferred):

```text
https://t.me/<bot_username>/<miniapp_short_name>?startapp=ref_<CODE>
```

Example: `https://t.me/XD_AppBot/miniapp?startapp=ref_DVRVWVW7`

Bot start (also works; opens bot then Mini App):

```text
https://t.me/<bot_username>?start=ref_<CODE>
```

Broken templates like `t.me/XD_AppBot/miniapp?DVRVWVW7` are rewritten by
`ReferralShareUrlNormalizer` / frontend `normalizeTelegramReferralShareUrl`.

Set `TELEGRAM_BOT_USERNAME` and optional `TELEGRAM_MINIAPP_SHORT_NAME` (default `miniapp`)
so the platform can rebuild links when Core returns an empty or invalid URL.

### After Mini App opens

Telegram puts `startapp` into `initData.start_param`. The client reads it via
`getStartParam` → `ref_CODE` → `parseReferralStartParam` / auth `member_sync.referral_code`
and `tryGraceApplyFromStartParam` (WS RPC).

## Auth flow

```
User opens Mini App via t.me/Bot/miniapp?startapp=ref_ABC123
  → initData start_param=ref_ABC123
  → POST /api/auth/telegram
      → mintMemberToken(..., member_sync.referral_code=ABC123)
  → Core member token returned to Mini App
  → WS connect → tryGraceApplyFromStartParam → client-member-rpc POST referral/apply
```

## Mini App → Core (WS RPC)

| Method | Core path |
|--------|-----------|
| GET | `/referral/code` |
| POST | `/referral/apply` |
| GET | `/referral/invites` |
| GET | `/referral/rewards-summary` |

### `GET /referral/rewards-summary` (10.0.0)

```json
{
  "qualified_count": 7,
  "program_started_at": "2026-10-03T00:00:00+00:00",
  "milestones": [
    {
      "milestone_key": "pro",
      "threshold": 5,
      "plan_code": "pro",
      "duration": "1_month",
      "claimed": true,
      "granted": true,
      "claimed_at": "2026-10-03T12:00:00+00:00"
    }
  ],
  "next_milestone": {
    "milestone_key": "plus",
    "plan_code": "plus",
    "threshold": 10,
    "remaining": 3
  }
}
```

## Share invite (Telegram `shareMessage`)

Same pattern as the ads Mini App Livewire referral flow:

1. Client already has `share_url` from WS `GET /referral/code` (never re-fetch Core over HTTP).
2. Mini App `POST /api/miniapp/stranger/referral/prepare-share` with `{ share_url, referral_code }` (platform, miniapp.auth).
3. Platform calls Bot API [`savePreparedInlineMessage`](https://core.telegram.org/bots/api#savepreparedinlinemessage) only — no Core member HTTP.
4. Client calls `Telegram.WebApp.shareMessage(prepared.id)` → native preview modal (message + Share → chat picker).

Requires Bot API **8.0+** clients and `TELEGRAM_BOT_TOKEN`. The send-invite button does **not** fall back to clipboard copy — failures surface as an error toast.

Hub preview is composed on the client from code + rewards-summary (`qualified_count`, `next_milestone`).

## Backend classes

| Class | Role |
|-------|------|
| `ReferralStartParamParser` | `ref_{code}` parse |
| `IntegrationMemberSyncData` | `referral_code` in `member_sync` |
| `ReferralResponseMapper` | Maps code / invites / milestone summary |
| `DeliverReferralQualifiedHandler` | Bot push on invite progress |
| `DeliverReferralMilestoneReachedHandler` | Bot push when a plan milestone activates |

## Frontend

| File | Role |
|------|------|
| `referralController.ts` | Load, apply via Core WS RPC; share via platform `prepare-share` + `WebApp.shareMessage`; realtime refresh handlers |
| `ReferralMilestoneProgress.tsx` | RTL milestone ladder UI |
| `ReferralScreen.tsx` | Referral home |
| `referralMilestoneProgress.ts` | Fill % / CTA / `cta_key` localization |
| `ReferralPreparedShareService.php` | Bot API `savePreparedInlineMessage` for invite forwards |

## Webhooks / realtime

| Event | Platform behaviour |
|-------|--------------------|
| `ReferralQualified` | Telegram bot progress message; Mini App toast + refresh `rewards-summary` |
| `ReferralMilestoneReached` | Telegram bot celebration + CTA; Mini App toast (`cta_key`) + refresh `GET /plans/me` and `rewards-summary` |

`ReferralQualified` payload: `{ referee_id, qualified_count, next_milestone }` (no `coins` / `plan_days`).

`ReferralMilestoneReached` payload: `{ milestone_key, plan_code, threshold, qualified_count, duration, subscription_id, granted, next_milestone, cta_key }`.
