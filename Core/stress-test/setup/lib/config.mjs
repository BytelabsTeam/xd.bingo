import { readFileSync, existsSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import dotenv from 'dotenv';

const __dirname = dirname(fileURLToPath(import.meta.url));
export const STRESS_ROOT = join(__dirname, '../..');

export function loadEnv() {
    const envPath = join(STRESS_ROOT, '.env');
    if (existsSync(envPath)) {
        dotenv.config({ path: envPath });
    } else {
        dotenv.config({ path: join(STRESS_ROOT, '.env.example') });
    }

    return buildConfig();
}

export function buildConfig() {
    return {
        stressMode: (process.env.STRESS_MODE || 'full').toLowerCase(),
        baseUrl: (process.env.BASE_URL || 'http://localhost:8093').replace(/\/$/, ''),
        wsHost: process.env.WS_HOST || 'localhost',
        wsPort: Number(process.env.WS_PORT || 8080),
        wsScheme: process.env.WS_SCHEME || 'ws',
        reverbAppKey: process.env.REVERB_APP_KEY || 'nahsenas-local-key',
        authMode: (process.env.AUTH_MODE || 'local').toLowerCase(),
        integrationSecret: process.env.INTEGRATION_SECRET || '',
        integrationPlatform: (process.env.INTEGRATION_PLATFORM || 'bale').toLowerCase(),
        vus: Number(process.env.VUS || 50),
        wsConnections: Number(process.env.WS_CONNECTIONS || 50),
        rampUp: process.env.RAMP_UP || '1m',
        duration: process.env.DURATION || '3m',
        thinkTimeMs: Number(process.env.THINK_TIME_MS || 1000),
        enableChatSend: (process.env.ENABLE_CHAT_SEND || 'true') === 'true',
        enableRandomMatch: (process.env.ENABLE_RANDOM_MATCH || 'false') === 'true',
        enableWs: (process.env.ENABLE_WS || 'true') === 'true',
        skipBootstrap: (process.env.SKIP_BOOTSTRAP || 'false') === 'true',
        userPrefix: process.env.USER_PREFIX || 'stress',
        bootstrapConcurrency: Number(process.env.BOOTSTRAP_CONCURRENCY || 10),
        weights: {
            health: Number(process.env.WEIGHT_HEALTH || 5),
            accountMe: Number(process.env.WEIGHT_ACCOUNT_ME || 15),
            discovery: Number(process.env.WEIGHT_DISCOVERY || 20),
            chatSessions: Number(process.env.WEIGHT_CHAT_SESSIONS || 20),
            wallet: Number(process.env.WEIGHT_WALLET || 10),
            randomMatchStatus: Number(process.env.WEIGHT_RANDOM_MATCH_STATUS || 10),
            chatSend: Number(process.env.WEIGHT_CHAT_SEND || 20),
        },
        thresholds: {
            chatSendP95Ms: Number(process.env.THRESHOLD_CHAT_SEND_P95_MS || 100),
            readP95Ms: Number(process.env.THRESHOLD_READ_P95_MS || 500),
            errorRate: Number(process.env.THRESHOLD_ERROR_RATE || 0.01),
        },
        k6Image: process.env.K6_IMAGE || 'grafana/k6:latest',
        wsGraceMs: Number(process.env.WS_GRACE_MS || 45_000),
        reportDir: process.env.REPORT_DIR || '',
    };
}

export function envSnapshot(config) {
    return {
        stress_mode: config.stressMode,
        base_url: config.baseUrl,
        ws_host: config.wsHost,
        ws_port: config.wsPort,
        ws_scheme: config.wsScheme,
        auth_mode: config.authMode,
        integration_platform: config.integrationPlatform,
        vus: config.vus,
        ws_connections: config.wsConnections,
        ramp_up: config.rampUp,
        duration: config.duration,
        think_time_ms: config.thinkTimeMs,
        enable_chat_send: config.enableChatSend,
        enable_random_match: config.enableRandomMatch,
        enable_ws: config.enableWs,
        weights: config.weights,
        thresholds: config.thresholds,
    };
}

export function readBootstrapState() {
    const path = join(STRESS_ROOT, 'logs/bootstrap-state.json');
    if (!existsSync(path)) {
        throw new Error(`Bootstrap state not found: ${path}. Run bootstrap first.`);
    }

    return JSON.parse(readFileSync(path, 'utf8'));
}
