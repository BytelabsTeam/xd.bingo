import { loadConfig } from './config.js';
import { buildChatSendOnlyThresholds } from './thresholds.js';
import { chatSendSpamScenario } from './lib/scenarios.js';
import { handleTestSummary } from './lib/report.js';

const cfg = loadConfig();

export const options = {
    scenarios: {
        chat_send_spam: {
            executor: 'ramping-vus',
            startVUs: 0,
            stages: [
                { duration: cfg.rampUp, target: cfg.vus },
                { duration: cfg.duration, target: cfg.vus },
            ],
            gracefulRampDown: '30s',
            exec: 'chatSendSpam',
        },
    },
    thresholds: buildChatSendOnlyThresholds(cfg),
    summaryTrendStats: ['avg', 'min', 'med', 'max', 'p(90)', 'p(95)', 'p(99)'],
};

export function setup() {
    return cfg;
}

export function chatSendSpam(data) {
    chatSendSpamScenario(data);
}

export function handleSummary(data) {
    return handleTestSummary(data, cfg);
}
