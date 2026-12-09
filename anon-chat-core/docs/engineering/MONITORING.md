# Nahsenas Core — Monitoring & Observability

| | |
|---|---|
| **Stack** | Prometheus, Grafana, Loki, Promtail, exporters (Redis, MySQL, nginx, PHP-FPM) |
| **App metrics** | Laravel + `spatie/laravel-prometheus` + [`NahsenasMetrics`](app/Services/Observability/NahsenasMetrics.php) |
| **Companion** | [SYSTEM_DESIGN.md](SYSTEM_DESIGN.md) §10, [TECHNICAL.md](TECHNICAL.md) §26 |

---

## Quick start (Docker)

With `make up`, these URLs are available on the host:

| Service | URL | Default credentials |
|---------|-----|---------------------|
| Grafana | http://localhost:3000 | `admin` / `admin` (override via `GRAFANA_ADMIN_*` in `.env.docker`) |
| Prometheus | http://localhost:9090 | — |
| App | http://localhost:8093 | — |
| Metrics | http://localhost:8093/metrics | Internal/docker network only by default |

Configure monitoring in [.env.docker](.env.docker), then `make env-sync` and `make restart`.

If Grafana/Loki/DB show **Restarting** and logs say `no space left on device`, free disk with the **safe** prune (images + build cache only), then recreate containers:

```bash
make monitoring-prune   # alias of make prod-prune — never touches volumes
make prod-down && make prod-up   # production; or: make down && make up (local)
```

**Never** run `docker volume prune`, `docker system prune --volumes`, or `compose down -v` to free space — that can delete `db_data` / `storage_data` when containers are stopped. Named volumes are the DB persistence layer; image prune does not remove them.

If the disk is already full before the first deploy of contract **4.2.1** logging/prune wiring: truncate huge `/var/lib/docker/containers/*/*-json.log` files and/or run `make prod-prune`, then recreate containers so `json-file` rotation (`10m` × 3) applies.

Both `php` and `queue` run with `MONITORING_ENABLED=true` and share the Prometheus registry via Redis so HTTP and queue job metrics appear on a single scrape.

---

## Architecture

```mermaid
flowchart LR
  App[Laravel php + queue] -->|Redis registry| Metrics["GET /metrics"]
  Metrics --> Prometheus
  Exporters[redis mysql nginx fpm] --> Prometheus
  Promtail --> Loki
  App -->|JSON stderr| Promtail
  Prometheus --> Grafana
  Loki --> Grafana
```

PHP-FPM and the queue worker share Prometheus metric storage via **Redis** (`MONITORING_PROMETHEUS_CACHE_STORE=redis`) so queue and HTTP metrics appear on a single scrape.

---

## Environment variables

| Variable | Default | Description |
|----------|---------|-------------|
| `MONITORING_ENABLED` | `false` | Master switch (forced `false` in PHPUnit) |
| `MONITORING_METRICS_PATH` | `metrics` | Prometheus scrape path |
| `MONITORING_METRICS_TOKEN` | — | Optional Bearer token for scrapes |
| `MONITORING_METRICS_ALLOWED_IPS` | — | Comma-separated IPs (Spatie `AllowIps` middleware) |
| `MONITORING_DB_SLOW_MS` | `50` | Slow query log + counter threshold |
| `MONITORING_HTTP_SLOW_MS` | `500` | Slow request log threshold |
| `MONITORING_SAMPLE_DB_QUERIES` | `1.0` | Sample rate for DB histograms (0–1). |
| `MONITORING_SKIP_PER_QUERY_METRICS_ON_CHAT_SEND` | `true` | Skip per-query Prometheus writes on `POST` `api/chat/messages`, `api/direct-chat/messages`, and `api/support/messages` (aggregate HTTP + `db_queries_per_request` metrics still recorded). |
| `MONITORING_QUERIES_PER_REQUEST_WARN` | `50` | Log when query count exceeds this |
| `MONITORING_PROMETHEUS_CACHE_STORE` | `redis` | Laravel cache store for promphp registry |
| `LOG_CHANNEL` | `docker` in compose | Use `docker` for JSON stderr in containers |
| `GRAFANA_ADMIN_USER` / `GRAFANA_ADMIN_PASSWORD` | `admin` | Grafana login |

---

## Grafana dashboards

Provisioned under **Nahsenas** folder from [`docker/grafana/provisioning/dashboards/json/`](docker/grafana/provisioning/dashboards/json/). All Prometheus dashboards share `$interval`, cross-dashboard links, row sections, units, and threshold coloring.

| Dashboard | Sections | Key panels |
|-----------|----------|------------|
| **API health (RED)** | Overview → Traffic → Latency → Diagnostics | RPS/5xx/p95/slow stats; 4xx vs 5xx; p95 by `route_group` table; DB queries per request |
| **Performance & bottlenecks** | Compute → HTTP phases → Database → Cache & Redis → Queue | FPM/nginx saturation; phase p95; `table_group=other` diagnostics; slow queries; cache hit; Redis/MySQL |
| **Product KPIs** | Overview (24h) → Matching → Chat → Economy → Engagement | Match wait; queue join/leave funnel; messages/sessions; wallet spend/grant; OTP |
| **Integration** | SLI overview → Webhooks → Auth & sync | Success rate; sync failures; p95/p99 latency; dispatched events table |
| **Queue** | Overview → Throughput → Failures | Depth; processed/failed ratio; job p50/p95/p99; failed jobs table |
| **Logs explorer** | Volume → Errors & slow paths → Integration & queue → Request trace | Log volume; error rate; slow HTTP/DB; webhook/queue failures; `request_id` filter |

**Template variables:** `$interval` (all Prometheus dashboards), `$route_group` (API health), `$table_group` (Performance), `$platform` (Integration), `$level` / `$scope` / `$request_id` (Logs).

### `table_group=other` diagnostics

DB metrics label queries with `table_group` from [`DbQueryAnalyzer`](app/Services/Observability/DbQueryAnalyzer.php). When SQL targets a table outside [`monitoring.db_table_whitelist`](config/monitoring.php), the label is `other`.

The **Performance & bottlenecks** dashboard has a dedicated row for unclassified queries:

- **other query/s** and **other slow/s** — absolute rate
- **other share** gauge — fraction of all DB queries (alert: `NahsenasDbOtherHighRate` when > 10%)
- **other p95** — latency of unclassified queries

If `other` stays high after deploy, add the missing table name to `db_table_whitelist` (names must match the real schema, e.g. `coin_transactions` not `wallet_transactions`).

---

## Prometheus alerts

Rules in [`docker/prometheus/alerts/nahsenas.yml`](docker/prometheus/alerts/nahsenas.yml), loaded via `rule_files` in [`docker/prometheus/prometheus.yml`](docker/prometheus/prometheus.yml). View at http://localhost:9090/alerts.

| Alert | Condition | Severity |
|-------|-----------|----------|
| `NahsenasHigh5xxRate` | 5xx > 1% for 5m | critical |
| `NahsenasHighP95Latency` | HTTP p95 > 2s for 10m | warning |
| `NahsenasPhpFpmListenQueue` | `phpfpm_listen_queue > 0` for 2m | warning |
| `NahsenasQueueBacklogMatching` | `core_matching_random_match_process` depth > 50 for 5m | warning |
| `NahsenasQueueBacklogWebhook` | `core_integration_webhook_dispatch` depth > 200 for 5m | warning |
| `NahsenasQueueBacklogOther` | `core_direct_request_expire` or `core_admin_broadcast_deliver` or `core_admin_face_detection_scan` or `core_chat_cold_side_effects` depth > 100 for 5m | warning |
| `NahsenasRealtimeQueueBacklogWarn` | `core_realtime_broadcast` depth > 50 for 2m | warning |
| `NahsenasRealtimeQueueBacklog` | `core_realtime_broadcast` depth > 100 for 1m | critical |
| `NahsenasQueueJobFailures` | failed job rate > 0 for 5m | warning |
| `NahsenasWebhookSyncFailures` | sync failure rate > 0 for 2m | critical |
| `NahsenasWebhookLowSuccessRate` | success < 95% per platform for 10m | warning |
| `NahsenasDbOtherHighRate` | `table_group=other` > 10% of queries for 10m | warning |

Notification routing (Slack, PagerDuty, Telegram) requires Alertmanager — not bundled in Docker dev stack. Add `alertmanager` service and `alerting` block in `prometheus.yml` for production.

---

## Bottleneck playbook

1. **High API p95** → Open **Performance & bottlenecks** → check **HTTP phase** panel.
   - **`db` dominates** → Top **table_group** panel; cross-check MySQL `threads_running` and slow query logs (`performance` channel).
   - **`redis` dominates** → Read-model **hit ratio**; check Redis memory/evictions.
   - **`external_http` dominates** → **Integration** dashboard (webhook latency/failures).
   - **`app` dominates** → PHP-FPM listen queue and active/idle workers.
2. **Queue backlog** → **Queue** dashboard `nahsenas_queue_depth{queue}` + failed jobs; Loki `{app="nahsenas"} |= "Queue job failed"`. Lookup by queue:

   | Symptom | Queue | Job |
   |---------|-------|-----|
   | Slow random matching | `core_matching_random_match_process` | `ProcessRandomQueueJob` |
   | Chat WS hot path lag | `core_realtime_broadcast` | `PublishChatMessageRealtimeJob` (immediate broadcast) |
   | Chat REST persist lag | `core_chat_cold_side_effects` | `PersistChatMessageJob` (member send REST + reply-parent retry) |
   | Webhook delivery retry | `core_integration_webhook_dispatch` | `DispatchIntegrationWebhookJob` |
   | Webhook retries piling up | `core_integration_webhook_dispatch` | `DispatchIntegrationWebhookJob` |
   | Stale chat requests | `core_direct_request_expire` | `ExpireDirectRequestsJob` |
   | Admin broadcasts stuck | `core_admin_broadcast_deliver` | `DeliverSystemBroadcastJob` |
   | Admin face-detection scan stuck | `core_admin_face_detection_scan` | `AdminFaceDetectionScanJob` |

   Webhook retry jobs indicate **failed delivery attempts** — monitor `core_integration_webhook_dispatch` depth and `nahsenas_integration_webhook_http_*` success ratio. If `core_realtime_broadcast` depth exceeds 50–100, scale `NAHSENAS_QUEUE_WORKERS_REALTIME_BROADCAST` or add queue container replicas (`docker compose up --scale queue=2`).
3. **Integration delivery** → `nahsenas_integration_webhook_http_requests_total` success ratio by `platform` (recorded on every attempt and retry). Chat send API returns **201** immediately; Reverb and webhooks are processed by queue workers (not in HTTP phase).

---

## Metric catalog (application)

All metrics use the `nahsenas_` prefix.

### HTTP (RED + phases)

| Metric | Labels |
|--------|--------|
| `nahsenas_http_requests_total` | `method`, `route_group`, `status_class`, `client_platform` |
| `nahsenas_http_request_duration_seconds` | `method`, `route_group` |
| `nahsenas_http_request_phase_duration_seconds` | `route_group`, `phase` (`app`, `db`, `redis`, `external_http`) |
| `nahsenas_http_slow_requests_total` | `route_group` |

### Database

| Metric | Labels |
|--------|--------|
| `nahsenas_db_queries_total` | `connection`, `operation` |
| `nahsenas_db_query_duration_seconds` | `connection`, `operation` |
| `nahsenas_db_query_duration_by_table_seconds` | `connection`, `table_group` |
| `nahsenas_db_slow_queries_total` | `table_group`, `operation` |
| `nahsenas_db_queries_per_request` | `route_group` |

### Read models & cache

| Metric | Labels |
|--------|--------|
| `nahsenas_read_model_operations_total` | `key_family`, `operation` |
| `nahsenas_read_model_results_total` | `key_family`, `result` (`hit`/`miss`/`write`) |
| `nahsenas_read_model_duration_seconds` | `key_family`, `operation` |
| `nahsenas_cache_operations_total` | `store`, `result` |

`key_family`: `active_session`, `wallet_balance`, `random_queue`, `discovery_page`, `discovery_seen`, `discovery_unlock`.

### Queue & outbound HTTP

| Metric | Labels |
|--------|--------|
| `nahsenas_queue_jobs_total` | `job`, `queue`, `status` |
| `nahsenas_queue_job_duration_seconds` | `job`, `queue` |
| `nahsenas_queue_depth` | `connection`, `queue` |
| `nahsenas_external_http_requests_total` | `target`, `status_class` |
| `nahsenas_external_http_duration_seconds` | `target`, `status_class` |

### Product

| Metric | Labels |
|--------|--------|
| `nahsenas_random_match_completed_total` | `has_filters` |
| `nahsenas_random_match_wait_seconds` | — |
| `nahsenas_random_match_queue_join_total` | — |
| `nahsenas_random_match_queue_leave_total` | — |
| `nahsenas_random_match_reveal_total` | — |
| `nahsenas_chat_messages_sent_total` | `product_line` (`AnonymousLink`, `RandomMatch`, `DirectRequest`, `DirectChat`), `content_type` |
| `nahsenas_chat_sessions_ended_total` | **Deprecated** (no longer incremented; member sessions do not end) |
| `nahsenas_direct_requests_total` | `action` |
| `nahsenas_discovery_list_fetches_total` | `page_bucket` |
| `nahsenas_wallet_coins_spent_total` | `reason` |
| `nahsenas_wallet_coins_granted_total` | `source` |
| `nahsenas_payment_initiated_total` | `gateway` |
| `nahsenas_payment_webhook_total` | `gateway`, `result` (`accepted`, `invalid_token`, `unknown_invoice`, `malformed`) |
| `nahsenas_payment_completed_total` | `gateway` |
| `nahsenas_payment_failed_total` | `gateway`, `reason` (`gateway_error`, `amount_mismatch`, `no_amount_reported`, `expired`, `canceled`) |
| `nahsenas_payment_revenue_irr_total` | `gateway` (counter, summed Rial of paid purchases) |
| `nahsenas_integration_*` | platform / event / auth |
| `nahsenas_realtime_events_published_total` | `event`, `category` |
| `nahsenas_chat_realtime_publish_duration_seconds` | (histogram) Hot job WS publish time |
| `nahsenas_chat_persist_latency_seconds` | (histogram) Accept → `.ChatMessagePersisted` (contract 2.13.0) |
| `nahsenas_realtime_bridge_tokens_minted_total` | `platform`, `result` |
| `nahsenas_referrals_qualified_total` | — |
| `nahsenas_phone_otp_requests_total` | `action` |

**Cardinality rules:** never label with `user_id`, session IDs, phone numbers, or secrets. `route_group` uses normalized route URIs.

---

## Logging

| Channel | Output | Use |
|---------|--------|-----|
| `docker` / `json` | stderr (JSON) | Default in Docker |
| `performance` | `storage/logs/performance.log` | Slow HTTP/DB |
| `integration` | `storage/logs/integration.log` | Webhook failures |
| `security` | `storage/logs/security.log` | Auth anomalies |
| `queue` | `storage/logs/queue.log` | Failed jobs |

Shared context: `request_id`, `scope` (`http`|`queue`|`console`), `endpoint` / `route_group`, `action` (controller or job), `auth_kind` (from [`AssignRequestContext`](app/Http/Middleware/AssignRequestContext.php) / [`AssignQueueLogContext`](app/Listeners/AssignQueueLogContext.php)), `client_platform` (from [`AssignRequestPlatform`](app/Http/Middleware/AssignRequestPlatform.php) — `web`, `telegram`, `bale`, `rubika`).

Slow DB logs (`slow_db_query` event) also include `service` (calling `App\Services\*` class), `sql`, `table_group`, `operation`, `duration_ms`, and `job` when scope is `queue`.

**Never log:** integration secrets, Sanctum tokens, OTP codes, full phone numbers.

### Loki examples

```logql
{app="nahsenas"} | json | level="error"
{app="nahsenas"} |= "Slow HTTP request"
{app="nahsenas"} | json | request_id="<uuid>"
```

---

## Testing

PHPUnit sets `MONITORING_ENABLED=false` and skips observability middleware when `APP_ENV=testing`. Run:

```bash
make test
```

---

## Troubleshooting "No data" in Grafana

1. **Prometheus target `nahsenas-api` down (403)** — Docker bridge networks often use `192.168.x.x`, not only `172.16/10`. [`docker/nginx/default.conf`](docker/nginx/default.conf) must allow `192.168.0.0/16` on `/metrics`, `/nginx_status`, and `/fpm-status`. Check http://localhost:9090/targets — all jobs should be **UP**.
2. **No application traffic** — Counters like `nahsenas_http_requests_total` only appear after HTTP requests. Hit the app (`curl http://localhost:8093/up`) or use it normally; `rate()` panels need a few minutes of data.
3. **Product / integration panels empty** — Those metrics are emitted only when users match, chat, or webhooks fire. API health panels populate first under light traffic.

---

## Verify after deploy

```bash
make down && make up

# Dashboards
open http://localhost:3000   # Nahsenas folder — 6 dashboards with row sections

# Alerts loaded
open http://localhost:9090/alerts

# Queue metrics (requires queue worker + traffic)
docker compose exec queue php artisan queue:work redis --queue=core_matching_random_match_process --once 2>/dev/null || true
curl -s http://localhost:8093/metrics | grep -E 'nahsenas_queue_jobs_total|nahsenas_queue_depth'

# table_group fix — after API traffic, Performance dashboard should show real table names
curl -s http://localhost:8093/metrics | grep 'table_group' | head
```

---

## Production notes

- Rotate `GRAFANA_ADMIN_PASSWORD` and set `MONITORING_METRICS_TOKEN` for scrapes.
- Restrict `/metrics` at nginx (internal CIDR) — see [`docker/nginx/default.conf`](docker/nginx/default.conf).
- DAU/MAU are not in-process counters; use SQL/Grafana MySQL datasource (phase 2) or scheduled collectors. Admin Member analytics (contract **5.3.0**) already aggregates engagement-by-hour and presence samples in `user_activity_events` for the `/admin/members/analytics` snapshot — that SQL path is separate from Prometheus gauges. Customer 360 Analytics (contract **5.24.0**) reads the same `user_activity_events` rows scoped to one member for per-user presence trends; it does not emit Prometheus series.
- Wire Alertmanager for on-call notification of critical alerts (`NahsenasHigh5xxRate`, `NahsenasWebhookSyncFailures`).
- **Messenger hot paths (p95 targets):** `GET /api/chat/active` < 50ms (Redis read-through); `GET /api/chat/sessions` < 150ms (inbox index); `POST /api/direct-chat/messages` < 300ms (pair lookup + send). Track via `route_group` in **API health (RED)** dashboard.

---

## Related documents

| Document | Section |
|----------|---------|
| [BUSINESS.md](../business/BUSINESS.md) | KPI → metric mapping |
| [PLATFORM_INTEGRATION.md](../platform-integration/PLATFORM_INTEGRATION.md) | Webhook SLIs |
| [TESTING.md](TESTING.md) | Test env and monitoring disabled |
