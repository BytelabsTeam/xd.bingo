# Nahsenas Stress Test

ابزار استرس‌تست مستقل برای بررسی ظرفیت اپلیکیشن تا **X کاربر همزمان فعال** (HTTP + WebSocket).

## پیش‌نیازها

- Docker (برای k6 و در صورت نبود Node.js روی سرور، برای bootstrap/WS هم)
- Node.js 20+ و npm/pnpm (اختیاری — روی production معمولاً فقط Docker کافی است)
- اپ Nahsenas در حال اجرا (local: `make up` → `http://localhost:8093`)

## راه‌اندازی سریع (local)

```bash
cd stress-test
cp .env.example .env
pnpm install   # or npm install
./run.sh
```

خروجی در `stress-test/reports/<timestamp>/` ذخیره می‌شود.

## Chat send only (`make chat-stress`)

فقط `POST /api/chat/messages` — 50 کاربر (یا `VUS` در `.env`) بدون pause بین درخواست‌ها (spam):

```bash
make chat-stress
```

| پیش‌فرض chat mode | مقدار |
|-------------------|--------|
| Think time | **0 ms** (حداکثر throughput) |
| WebSocket load | **خاموش** |
| Ramp up | **30s** |
| Duration | **3m** |
| Threshold | فقط `chat_send` p95 &lt; 100ms |

Override در `.env`:

```env
CHAT_STRESS_THINK_TIME_MS=0
CHAT_STRESS_RAMP_UP=30s
CHAT_STRESS_DURATION=3m
CHAT_STRESS_ENABLE_WS=false
```

## فایل `.env`

| متغیر | توضیح |
|-------|--------|
| `BASE_URL` | آدرس API (local یا production) |
| `AUTH_MODE` | `local` برای dev login، `integration` برای production |
| `INTEGRATION_SECRET` | secret پلتفرم (Bale/Telegram) — فقط production |
| `VUS` | تعداد کاربر همزمان HTTP |
| `WS_CONNECTIONS` | تعداد اتصال WebSocket همزمان |
| `RAMP_UP` / `DURATION` | مدت ramp-up و نگه‌داشتن بار (مثلاً `2m`, `5m`) |
| `ENABLE_CHAT_SEND` | ارسال پیام در چت bootstrap‌شده |
| `SKIP_BOOTSTRAP` | `true` برای استفاده از `logs/bootstrap-state.json` قبلی |

## خروجی برای تحلیل AI

هر اجرا این فایل‌ها را می‌سازد:

| فایل | محتوا |
|------|--------|
| `summary.json` | متریک‌های k6، p95 per area، نتیجه threshold |
| `requests.jsonl` | هر درخواست HTTP با `duration_ms`, `status`, `area` |
| `ws-events.jsonl` | اتصال WS، subscribe، رویداد `ChatMessageReceived` |
| `report.md` | خلاصه خوانا + راهنمای تحلیل برای AI |
| `env-snapshot.json` | تنظیمات تست (بدون secret) |

پوشه گزارش را به agent بدهید و بخواهید response time در نواحی مختلف و سلامت اپ را تحلیل کند.

## Production

قبل از تست:

```bash
make stress-test-check
```

روی سرور، `stress-test/.env` را از `.env.production.example` بسازید:

```bash
cp stress-test/.env.production.example stress-test/.env
# INTEGRATION_SECRET را از NAHSENAS_BALE_INTEGRATION_SECRET (یا Telegram) پر کنید
# REVERB_APP_KEY را از REVERB_APP_KEY سرور
```

نمونه تنظیمات:

```env
BASE_URL=http://localhost:8093
AUTH_MODE=integration
INTEGRATION_SECRET=your-bale-or-telegram-secret
INTEGRATION_PLATFORM=bale
WS_HOST=localhost
WS_PORT=8080
WS_SCHEME=ws
REVERB_APP_KEY=your-reverb-key
VUS=200
WS_CONNECTIONS=200
```

در `.env` اصلی سرور (نه stress-test):

```env
THROTTLE_API=false
REVERB_APP_RATE_LIMITING_ENABLED=false
```

**بعد از تست** `THROTTLE_API=true` را برگردانید.

**هشدار:** bootstrap کاربر تستی با prefix `stress-*` می‌سازد. بعد از تست cleanup دستی انجام دهید.

## جلوگیری از 429

Rate limitهای اپ روی routeهای خاص است (`AppServiceProvider.php`). سناریوی تست فقط endpointهای core را می‌زند (me, discovery, chat, wallet, random-match) و از OTP، ai-onboarding، payment و anonymous-link اجتناب می‌کند.

### قبل از استرس‌تست روی سرور هدف

1. **`THROTTLE_API=false`** در `.env` سرور — همه named limiterها غیرفعال می‌شوند. **بعد از تست حتماً `true` کنید.**
2. **`REVERB_APP_RATE_LIMITING_ENABLED=false`** — پیش‌فرض همین است.
3. **nginx/CDN rate limit** — IP ماشین تست را whitelist کنید.
4. **Ramp-up تدریجی** — `RAMP_UP` را زیاد بگذارید تا spike ناگهانی ندهید.
5. **`ulimit -n 65535`** روی ماشین runner برای WS زیاد.

### اگر 429 دیدید

- در `requests.jsonl` فیلتر `status: 429` کنید و `url` را ببینید.
- اگر route throttle‌شده است، آن endpoint را در `.env` با weight=0 غیرفعال کنید یا `THROTTLE_API=false` بگذارید.
- اگر از IP مشترک زیاد درخواست می‌زنید (anonymous-link و غیره)، آن سناریو را اجرا نکنید.

## SLO (TECHNICAL.md §28)

| متریک | هدف |
|-------|-----|
| `POST /api/chat/messages` p95 | < 100ms |
| سایر read endpointها p95 | < 500ms (قابل تنظیم) |
| error rate | < 1% |
| 429 | 0 در تست صحیح |

## ساختار

```
stress-test/
├── run.sh              # orchestrator
├── setup/bootstrap.mjs # ساخت کاربر + session چت
├── k6/                 # HTTP load (Docker)
└── ws/load.mjs         # WebSocket load (pusher-js)
```

## Makefile (از ریشه پروژه)

```bash
make stress-test-check   # بررسی پیش‌نیازها (production/local)
make stress-test
```

## عیب‌یابی

| مشکل | راه‌حل |
|------|--------|
| `npm: command not found` | Docker کافی است — `run.sh` خودکار از `node:20-alpine` استفاده می‌کند |
| `Login failed (404)` | `AUTH_MODE=local` فقط در `local`/`testing` کار می‌کند |
| `Bootstrap state not found` | `./run.sh` بدون `SKIP_BOOTSTRAP=true` اجرا کنید |
| k6 نمی‌تواند به localhost برسد | `--network host` در Docker؛ روی Mac از `host.docker.internal` |
| WS connect timeout | `WS_HOST`/`WS_PORT`/`REVERB_APP_KEY` را چک کنید |
