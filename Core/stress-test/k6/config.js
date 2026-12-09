export function loadConfig() {
    const env = __ENV;

    return {
        stressMode: (env.STRESS_MODE || 'full').toLowerCase(),
        baseUrl: (env.BASE_URL || 'http://localhost:8093').replace(/\/$/, ''),
        authMode: (env.AUTH_MODE || 'local').toLowerCase(),
        integrationSecret: env.INTEGRATION_SECRET || '',
        vus: Number(env.VUS || 100),
        rampUp: env.RAMP_UP || '1m',
        duration: env.DURATION || '3m',
        thinkTimeMs: Number(env.THINK_TIME_MS || 1000),
        enableChatSend: (env.ENABLE_CHAT_SEND || 'true') === 'true',
        enableRandomMatch: (env.ENABLE_RANDOM_MATCH || 'false') === 'true',
        reportDir: env.REPORT_DIR || '/stress-test/reports/latest',
        weights: {
            health: Number(env.WEIGHT_HEALTH || 5),
            accountMe: Number(env.WEIGHT_ACCOUNT_ME || 15),
            discovery: Number(env.WEIGHT_DISCOVERY || 20),
            chatSessions: Number(env.WEIGHT_CHAT_SESSIONS || 40),
            wallet: Number(env.WEIGHT_WALLET || 10),
            randomMatchStatus: Number(env.WEIGHT_RANDOM_MATCH_STATUS || 10),
            chatSend: Number(env.WEIGHT_CHAT_SEND || 20),
        },
        thresholds: {
            chatSendP95Ms: Number(env.THRESHOLD_CHAT_SEND_P95_MS || 100),
            chatSessionsP95Ms: Number(env.THRESHOLD_CHAT_SESSIONS_P95_MS || 100),
            readP95Ms: Number(env.THRESHOLD_READ_P95_MS || 100),
            errorRate: Number(env.THRESHOLD_ERROR_RATE || 0.01),
        },
    };
}
