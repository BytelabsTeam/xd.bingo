# Platform Chat Media — Contract 5.17.0 (Core direct)

> Schemas: Core [openapi/swagger.yaml](../Core/openapi/swagger.yaml).
> Upload limits / compression: [v4.2.0](../Core/platform-integration/releases/v4.2.0.md).
> Thumbnails / signed URL TTL: `v2.12.1` / `v2.8.1`. Ops: `v4.2.1`.
> Member product is WS RPC (5.0.0+); **multipart media stays HTTP** (allowlist + `X-Platform`).

## HTTP allowlist (media)

| Method | Path | Notes |
|--------|------|--------|
| POST | `/api/chat/media` | Multipart upload |
| POST | `/api/chat/media/urls` | Batch signed URLs |
| GET | `/api/chat/media/{ref}` | Stream / redirect |
| POST | `/api/profile/photos` | Gallery upload |
| POST | `/api/ai-onboarding/photos` | Onboarding upload (also via platform TG import) |
| POST | `/api/profile/avatar` | Avatar upload |

Other profile photo JSON (`GET/DELETE/reorder/primary`) uses **WS RPC** (`platform: telegram`).

Set `NAHSENAS_CONTRACT_VERSION=6.6.0`. Asset hosts must be browser-reachable
(`NAHSENAS_CORE_ASSET_URL` / Vite Core base URL).

Platform `telegram-import` proxies gallery/TG bytes to Core `POST /ai-onboarding/photos`
only (allowlisted multipart). It must not call retired onboarding JSON HTTP
(`GET /ai-onboarding/status`, skip, etc.). Gallery download cap for TG previews
uses Platform `nahsenas.max_profile_photos`.
