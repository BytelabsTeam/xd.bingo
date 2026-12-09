import { loadConfig } from './config.js';
import { buildThresholds } from './thresholds.js';
import { activeUserScenario } from './lib/scenarios.js';
import { handleTestSummary } from './lib/report.js';

const cfg = loadConfig();

export const options = {
    scenarios: {
        active_users: {
            executor: 'ramping-vus',
            startVUs: 0,
            stages: [
                { duration: cfg.rampUp, target: cfg.vus },
                { duration: cfg.duration, target: cfg.vus },
            ],
            gracefulRampDown: '30s',
            exec: 'activeUser',
        },
    },
    thresholds: buildThresholds(cfg),
    summaryTrendStats: ['avg', 'min', 'med', 'max', 'p(90)', 'p(95)', 'p(99)'],
};

export function setup() {
    return cfg;
}

export function activeUser(data) {
    activeUserScenario(data);
}

export function handleSummary(data) {
    return handleTestSummary(data, cfg);
}
