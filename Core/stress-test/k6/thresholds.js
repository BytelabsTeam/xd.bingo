export function buildThresholds(cfg) {
    return {
        http_req_failed: [`rate<${cfg.thresholds.errorRate}`],
        http_req_duration: [`p(95)<${cfg.thresholds.readP95Ms}`],
        'http_req_duration{area:chat_sessions}': [`p(95)<${cfg.thresholds.chatSessionsP95Ms}`],
        'http_req_duration{area:chat_send}': [`p(95)<${cfg.thresholds.chatSendP95Ms}`],
        'http_req_duration{area:read}': [`p(95)<${cfg.thresholds.readP95Ms}`],
        checks: [`rate>${1 - cfg.thresholds.errorRate}`],
        status_429_total: ['count==0'],
    };
}

export function buildChatSendOnlyThresholds(cfg) {
    return {
        http_req_failed: [`rate<${cfg.thresholds.errorRate}`],
        http_req_duration: [`p(95)<${cfg.thresholds.chatSendP95Ms}`],
        'http_req_duration{area:chat_send}': [`p(95)<${cfg.thresholds.chatSendP95Ms}`],
        checks: [`rate>${1 - cfg.thresholds.errorRate}`],
        status_429_total: ['count==0'],
    };
}
