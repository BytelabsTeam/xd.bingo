import http from 'k6/http';
import { check, sleep } from 'k6';
import { Trend, Counter } from 'k6/metrics';
import { authHeaders, getUserForVu } from './auth.js';

const areaDuration = new Trend('area_duration_ms', true);
const status429 = new Counter('status_429_total');

const REQUEST_LOG_PREFIX = '@@REQUEST@@';

function uuidv4() {
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = (Math.random() * 16) | 0;
        const v = c === 'x' ? r : (r & 0x3) | 0x8;
        return v.toString(16);
    });
}

function logRequest(entry) {
    console.log(`${REQUEST_LOG_PREFIX}${JSON.stringify(entry)}`);
}

function request(user, method, path, area, body = null, tags = {}) {
    const url = `${__ENV.BASE_URL.replace(/\/$/, '')}${path}`;
    const params = {
        headers: authHeaders(user),
        tags: {
            area,
            name: path,
            ...tags,
        },
    };

    const started = Date.now();
    let response;

    if (body === null) {
        response = method === 'GET' ? http.get(url, params) : http.del(url, null, params);
    } else if (method === 'POST') {
        response = http.post(url, JSON.stringify(body), params);
    } else {
        response = http.request(method, url, JSON.stringify(body), params);
    }

    const durationMs = Date.now() - started;
    areaDuration.add(durationMs, { area });

    if (response.status === 429) {
        status429.add(1);
    }

    logRequest({
        ts: new Date().toISOString(),
        vu: __VU,
        iter: __ITER,
        scenario: 'active_users',
        method,
        url: path,
        area,
        status: response.status,
        duration_ms: durationMs,
        error: response.status >= 400 ? response.body?.slice?.(0, 200) : undefined,
    });

    return response;
}

function pickWeightedAction(weights, cfg) {
    const actions = [];

    actions.push({ key: 'health', weight: cfg.weights.health, fn: () => hitHealth });
    actions.push({ key: 'account_me', weight: cfg.weights.accountMe, fn: () => hitAccountMe });
    actions.push({ key: 'discovery', weight: cfg.weights.discovery, fn: () => hitDiscovery });
    actions.push({ key: 'chat_sessions', weight: cfg.weights.chatSessions, fn: () => hitChatSessions });
    actions.push({ key: 'wallet', weight: cfg.weights.wallet, fn: () => hitWallet });
    actions.push({ key: 'random_match_status', weight: cfg.weights.randomMatchStatus, fn: () => hitRandomMatchStatus });

    if (cfg.enableChatSend) {
        actions.push({ key: 'chat_send', weight: cfg.weights.chatSend, fn: () => hitChatSend });
    }

    const total = actions.reduce((sum, a) => sum + a.weight, 0);
    let roll = Math.random() * total;

    for (const action of actions) {
        roll -= action.weight;
        if (roll <= 0) {
            return action;
        }
    }

    return actions[0];
}

function hitHealth(user) {
    const res = request(user, 'GET', '/up', 'health', null, { area: 'read' });
    check(res, { 'health ok': (r) => r.status === 200 });
}

function hitAccountMe(user) {
    const res = request(user, 'GET', '/api/account/me', 'account_me', null, { area: 'read' });
    check(res, { 'account/me ok': (r) => r.status === 200 });
}

function hitDiscovery(user) {
    const res = request(user, 'GET', '/api/discovery/list?page=1', 'discovery', null, { area: 'read' });
    check(res, { 'discovery ok': (r) => r.status === 200 });
}

function hitChatSessions(user) {
    const res = request(user, 'GET', '/api/chat/sessions?per_page=50', 'chat_sessions', null, {
        area: 'chat_sessions',
    });
    check(res, { 'chat/sessions ok': (r) => r.status === 200 });
}

function hitWallet(user) {
    const res = request(user, 'GET', '/api/wallet/balance', 'wallet', null, { area: 'read' });
    check(res, { 'wallet ok': (r) => r.status === 200 });
}

function hitRandomMatchStatus(user, cfg) {
    const res = request(user, 'GET', '/api/random-match/status', 'random_match_status', null, { area: 'read' });
    check(res, { 'random-match/status ok': (r) => r.status === 200 });

    if (cfg.enableRandomMatch && Math.random() < 0.1) {
        const join = request(user, 'POST', '/api/random-match/join', 'random_match_join', {}, { area: 'write' });
        check(join, { 'random-match/join ok': (r) => r.status === 200 || r.status === 409 });
    }
}

function hitChatSend(user) {
    if (!user.session_id) {
        return;
    }

    const clientMessageId = uuidv4();
    const res = request(
        user,
        'POST',
        '/api/chat/messages',
        'chat_send',
        {
            session_id: user.session_id,
            content_type: 'Text',
            body: `stress-${__VU}-${__ITER}-${Date.now()}`,
            client_message_id: clientMessageId,
        },
        { area: 'chat_send' },
    );

    check(res, { 'chat/messages created': (r) => r.status === 201 });
}

export function activeUserScenario(cfg) {
    const user = getUserForVu(__VU);
    const action = pickWeightedAction(null, cfg);

    switch (action.key) {
        case 'health':
            hitHealth(user);
            break;
        case 'account_me':
            hitAccountMe(user);
            break;
        case 'discovery':
            hitDiscovery(user);
            break;
        case 'chat_sessions':
            hitChatSessions(user);
            break;
        case 'wallet':
            hitWallet(user);
            break;
        case 'random_match_status':
            hitRandomMatchStatus(user, cfg);
            break;
        case 'chat_send':
            hitChatSend(user);
            break;
        default:
            hitAccountMe(user);
    }

    sleep(cfg.thinkTimeMs / 1000);
}

export function chatSendSpamScenario(cfg) {
    const user = getUserForVu(__VU);
    hitChatSend(user);

    if (cfg.thinkTimeMs > 0) {
        sleep(cfg.thinkTimeMs / 1000);
    }
}
