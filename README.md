# Xd.bingo OpenSource Dating App <img src="assets/logo.jpg" alt="Xd.bingo" width="36" height="36" align="absmiddle" />

<p align="center">
  <a href="https://github.com/BytelabsTeam/xd.bingo/stargazers"><img src="https://img.shields.io/github/stars/BytelabsTeam/xd.bingo?style=for-the-badge&logo=github" alt="Stars" /></a>
  <a href="https://github.com/BytelabsTeam/xd.bingo/network/members"><img src="https://img.shields.io/github/forks/BytelabsTeam/xd.bingo?style=for-the-badge&logo=github" alt="Forks" /></a>
  <a href="https://github.com/BytelabsTeam/xd.bingo/issues"><img src="https://img.shields.io/github/issues/BytelabsTeam/xd.bingo?style=for-the-badge" alt="Issues" /></a>
  <img src="https://img.shields.io/badge/license-MIT-blue?style=for-the-badge" alt="License MIT" />
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.3+-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.3+" />
  <img src="https://img.shields.io/badge/Laravel-13-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 13" />
  <img src="https://img.shields.io/badge/React-19-61DAFB?style=for-the-badge&logo=react&logoColor=black" alt="React 19" />
  <img src="https://img.shields.io/badge/Telegram-Mini%20App-26A5E4?style=for-the-badge&logo=telegram&logoColor=white" alt="Telegram Mini App" />
  <img src="https://img.shields.io/badge/Bale-Mini%20App-00A884?style=for-the-badge" alt="Bale Mini App" />
  <img src="https://img.shields.io/badge/Realtime-Reverb-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel Reverb" />
  <a href="https://iranrouter.net/ircode"><img src="https://img.shields.io/badge/IranRouter-ircode-FF7000?style=for-the-badge&labelColor=000000" alt="IranRouter ircode" /></a>
</p>

**Xd.bingo** is an open-source, multi-channel dating and anonymous social chat platform. Members can discover people, match (random / AI / discovery), chat in real time, and manage profiles — on the **Web**, **Telegram Mini App**, and **Bale Mini App**.

The product logic lives in one **Core** API. Messenger clients are thin platform services that authenticate users, host the Mini App UI, and deliver bot notifications.

---

## Built with ircode

This entire app was developed with [**ircode**](https://iranrouter.net/ircode).

<a href="https://iranrouter.net/ircode"><img src="assets/ircode.png" alt="ircode" height="22" /></a>

[iranrouter.net/ircode](https://iranrouter.net/ircode) — AI-assisted environment for building real applications.

---

## Architecture

```
┌─────────────────────┐     ┌──────────────────────┐
│  Telegram miniapp   │     │    Bale miniapp      │
│  Bot + Mini App     │     │  Bot + Mini App      │
│  (port 18762)       │     │  (port 18764)        │
└──────────┬──────────┘     └──────────┬───────────┘
           │  integration secret       │
           │  + webhooks / member token│
           └────────────┬──────────────┘
                        ▼
              ┌───────────────────┐
              │       Core        │
              │  Laravel API +    │
              │  React Web SPA    │
              │  Reverb (WS)      │
              │  (port 8093/8080) │
              └───────────────────┘
```

| Package | Role |
|---------|------|
| [`Core`](./Core) | Source of truth — member & admin APIs, matching, chat, plans, safety, Web SPA, realtime (Laravel Reverb) |
| [`Telegram miniapp`](./Telegram%20miniapp) | Telegram Bot API + React Mini App; mints Core tokens (`X-Platform: telegram`); bot is notifications-only |
| [`Bale miniapp`](./Bale%20miniapp) | Same product surface for Bale (`tapi.bale.ai`); cPanel-friendly (no Docker / Redis required) |

Platform services talk to Core over the **platform integration contract** (secret + acting user id, outbound webhooks, Mini App member tokens). Product REST/RPC stays on Core; see Core’s [PLATFORM_INTEGRATION](./Core/docs/platform-integration/PLATFORM_INTEGRATION.md) and [CONTRACT](./Core/docs/platform-integration/CONTRACT.md).

---

## What’s in the product

- Phone OTP auth (Web) and platform-linked accounts (Telegram / Bale)
- Profile, onboarding, avatars, verification, locations
- Discovery browse, random match queue, AI Match daily list
- Direct chat requests, anonymous links, referrals
- Realtime chat & notifications (WebSockets via Core Reverb; HTTP poll fallback)
- Plans / entitlements, safety (block), member settings, admin panel

---

## Repository layout

```
xd/
├── Core/                 # API + Web SPA (Docker recommended)
├── Telegram miniapp/     # Telegram bot + Mini App (Docker)
├── Bale miniapp/         # Bale bot + Mini App (local serve / cPanel)
└── README.md             # this file
```

Each package has its own README, env templates, and docs. Prefer those for day-to-day commands.

---

## Quick start

### 1. Core (required)

```bash
cd Core
make setup
# if APP_KEY is empty:
make key-generate
```

- App / SPA: http://localhost:8093  
- Reverb WebSocket: ws://localhost:8080  
- Details: [`Core/README.md`](./Core/README.md)

### 2. Telegram Mini App

```bash
cd "Telegram miniapp"
cp .env.docker .env
# point NAHSENAS_* / VITE_NAHSENAS_* at Core (8093 / Reverb 8080)
make up-build && make migrate
```

- Listens on port **18762**  
- Details: [`Telegram miniapp/README.md`](./Telegram%20miniapp/README.md)

### 3. Bale Mini App

```bash
cd "Bale miniapp"
cp .env.example .env
# set NAHSENAS_BALE_* secrets to match Core
make setup && make serve   # http://localhost:18764
```

- No Docker; queues/cache can use DB drivers for cPanel hosting  
- Details: [`Bale miniapp/README.md`](./Bale%20miniapp/README.md)

Wire Core ↔ platforms with matching integration secrets and webhook URLs (`NAHSENAS_TELEGRAM_*` / `NAHSENAS_BALE_*` in Core env).

---

## Stack (high level)

| Layer | Tech |
|-------|------|
| Core API | Laravel 13, PHP 8.3+, MySQL/MariaDB, Redis, Sanctum |
| Realtime | Laravel Reverb + Echo |
| Web / Mini Apps | React 19, Vite, Tailwind CSS v4 |
| Telegram platform | Laravel + Docker (nginx, PHP-FPM, workers) |
| Bale platform | Laravel 13, plain host / cPanel, Bale Bot API + Mini App SDK |

---

## Documentation map

| Area | Start here |
|------|------------|
| Business rules & journeys | [`Core/docs/business/BUSINESS.md`](./Core/docs/business/BUSINESS.md) |
| System design | [`Core/docs/engineering/SYSTEM_DESIGN.md`](./Core/docs/engineering/SYSTEM_DESIGN.md) |
| Platform integrators | [`Core/docs/platform-integration/PLATFORM_INTEGRATION.md`](./Core/docs/platform-integration/PLATFORM_INTEGRATION.md) |
| Core OpenAPI | [`Core/docs/openapi/swagger.yaml`](./Core/docs/openapi/swagger.yaml) |
| Telegram platform design | [`Telegram miniapp/docs/Platform/SYSTEM_DESIGN.md`](./Telegram%20miniapp/docs/Platform/SYSTEM_DESIGN.md) |
| Bale platform / hosting | [`Bale miniapp/README.md`](./Bale%20miniapp/README.md) |

---

## License / contributing

MIT. Work in the package that owns your change; keep the integration contract version in sync when Core’s platform API moves.
