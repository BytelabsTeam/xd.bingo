import { textSummary } from 'https://jslib.k6.io/k6-summary/0.0.2/index.js';

function metricPercentile(values, p) {
    if (!values || values.length === 0) {
        return null;
    }

    const sorted = [...values].sort((a, b) => a - b);
    const idx = Math.ceil((p / 100) * sorted.length) - 1;
    return sorted[Math.max(0, idx)];
}

function extractAreaMetrics(data) {
    const areas = {};
    const trend = data.metrics?.area_duration_ms;

    if (trend?.values) {
        areas._global = {
            avg_ms: trend.values.avg,
            p50_ms: trend.values.med,
            p95_ms: trend.values['p(95)'],
            p99_ms: trend.values['p(99)'],
            count: trend.values.count,
        };
    }

    if (trend?.submetrics) {
        for (const [tagKey, sub] of Object.entries(trend.submetrics)) {
            const match = tagKey.match(/area:([^,}]+)/);
            if (!match) {
                continue;
            }

            areas[match[1]] = {
                avg_ms: sub.values?.avg,
                p50_ms: sub.values?.med,
                p95_ms: sub.values?.['p(95)'],
                p99_ms: sub.values?.['p(99)'],
                count: sub.values?.count,
            };
        }
    }

    return areas;
}

function thresholdResults(data) {
    const results = {};

    for (const [name, metric] of Object.entries(data.metrics || {})) {
        if (metric.thresholds) {
            results[name] = metric.thresholds;
        }
    }

    return results;
}

function buildMarkdownSummary(data, cfg, areas) {
    const isChatSendOnly = (cfg.stressMode || __ENV.STRESS_MODE || 'full') === 'chat_send';
    const title = isChatSendOnly
        ? '# Nahsenas Chat Send Stress Test Report'
        : '# Nahsenas Stress Test Report';

    const lines = [
        title,
        '',
        `**Generated:** ${new Date().toISOString()}`,
        '',
        '## Configuration',
        '',
        `- Mode: \`${cfg.stressMode || __ENV.STRESS_MODE || 'full'}\``,
        `- Base URL: \`${cfg.baseUrl || __ENV.BASE_URL}\``,
        `- VUs: ${cfg.vus || __ENV.VUS}`,
        `- Ramp up: ${cfg.rampUp || __ENV.RAMP_UP}`,
        `- Duration: ${cfg.duration || __ENV.DURATION}`,
        `- Think time: ${cfg.thinkTimeMs ?? __ENV.THINK_TIME_MS ?? 0} ms`,
        `- Auth mode: ${cfg.authMode || __ENV.AUTH_MODE}`,
        '',
        '## HTTP summary',
        '',
        `- Total requests: ${data.metrics?.http_reqs?.values?.count ?? 'n/a'}`,
        `- Failed rate: ${((data.metrics?.http_req_failed?.values?.rate ?? 0) * 100).toFixed(2)}%`,
        `- p95 latency (all): ${data.metrics?.http_req_duration?.values?.['p(95)']?.toFixed(2) ?? 'n/a'} ms`,
        `- 429 count: ${data.metrics?.status_429_total?.values?.count ?? 0}`,
        '',
        '## Response time by area',
        '',
        '| Area | Count | p50 (ms) | p95 (ms) | p99 (ms) |',
        '|------|-------|----------|----------|----------|',
    ];

    for (const [area, stats] of Object.entries(areas).sort(([a], [b]) => a.localeCompare(b))) {
        if (area === '_global') {
            continue;
        }

        lines.push(
            `| ${area} | ${stats.count ?? 'n/a'} | ${stats.p50_ms?.toFixed?.(2) ?? 'n/a'} | ${stats.p95_ms?.toFixed?.(2) ?? 'n/a'} | ${stats.p99_ms?.toFixed?.(2) ?? 'n/a'} |`,
        );
    }

    lines.push(
        '',
        '## Thresholds',
        '',
        '```json',
        JSON.stringify(thresholdResults(data), null, 2),
        '```',
        '',
        '## Notes for AI agent',
        '',
        'Analyze `summary.json`, `requests.jsonl`, and `ws-events.jsonl` in this folder.',
        'Focus on:',
        '',
        ...(isChatSendOnly
            ? [
                  '1. `POST /api/chat/messages` p95 vs SLO (< 100ms)',
                  '2. Error rate and non-201 status codes (500, 429, 409 duplicate)',
                  '3. Whether failures correlate with VU ramp-up or sustained spam',
                  '4. Throughput (http_reqs/s) — all requests should be chat_send',
                  '5. Compare min vs p95 — queue/contention vs hot-path regression',
                  '',
                  'Cross-reference with Grafana: nahsenas-api-health (route_group chat), nahsenas-performance (FPM/DB).',
              ]
            : [
                  '1. Areas where p95 exceeds SLO (chat_send < 100ms, reads < 500ms)',
                  '2. Any 429 responses — indicates rate limiting misconfiguration during test',
                  '3. Error rate spikes correlated with VU ramp-up',
                  '4. WebSocket connect latency and `ChatMessageReceived` delivery delay',
                  '5. Whether the app stayed healthy (`/up` always 200, no sustained 5xx)',
                  '',
                  'Cross-reference with Grafana dashboards: nahsenas-api-health, nahsenas-performance, nahsenas-queue.',
              ]),
        '',
    );

    return lines.join('\n');
}

export function handleTestSummary(data, cfg) {
    const areas = extractAreaMetrics(data);
    const summaryPayload = {
        generated_at: new Date().toISOString(),
        config: {
            stress_mode: cfg.stressMode || __ENV.STRESS_MODE || 'full',
            base_url: cfg.baseUrl || __ENV.BASE_URL,
            vus: Number(cfg.vus || __ENV.VUS),
            ramp_up: cfg.rampUp || __ENV.RAMP_UP,
            duration: cfg.duration || __ENV.DURATION,
            think_time_ms: Number(cfg.thinkTimeMs ?? __ENV.THINK_TIME_MS ?? 0),
            auth_mode: cfg.authMode || __ENV.AUTH_MODE,
            thresholds: cfg.thresholds,
        },
        metrics: {
            http_reqs: data.metrics?.http_reqs?.values,
            http_req_failed: data.metrics?.http_req_failed?.values,
            http_req_duration: data.metrics?.http_req_duration?.values,
            status_429_total: data.metrics?.status_429_total?.values,
            checks: data.metrics?.checks?.values,
            area_duration_ms: areas,
        },
        thresholds: thresholdResults(data),
        root_group: {
            checks: data.root_group?.checks,
            duration: data.root_group?.duration,
        },
    };

    const reportDir = cfg.reportDir || __ENV.REPORT_DIR || '/stress-test/reports/latest';

    return {
        stdout: textSummary(data, { indent: ' ', enableColors: true }),
        [`${reportDir}/summary.json`]: JSON.stringify(summaryPayload, null, 2),
        [`${reportDir}/report.md`]: buildMarkdownSummary(data, cfg, areas),
    };
}
