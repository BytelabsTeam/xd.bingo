import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { randomUUID } from 'node:crypto';
import { buildConfig, envSnapshot, STRESS_ROOT } from './lib/config.mjs';

const config = buildConfig();

function authHeaders(user) {
    if (config.authMode === 'local') {
        return {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            Authorization: `Bearer ${user.token}`,
        };
    }

    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        Authorization: `Bearer ${config.integrationSecret}`,
        'X-Acting-External-User-Id': user.external_user_id,
    };
}

async function apiRequest(method, path, user, body = null) {
    const url = `${config.baseUrl}${path}`;
    const options = {
        method,
        headers: authHeaders(user),
    };

    if (body !== null) {
        options.body = JSON.stringify(body);
    }

    const started = Date.now();
    const response = await fetch(url, options);
    const durationMs = Date.now() - started;
    let json = null;
    const text = await response.text();

    try {
        json = text ? JSON.parse(text) : null;
    } catch {
        json = { raw: text };
    }

    if (!response.ok) {
        throw new Error(
            `${method} ${path} failed (${response.status}) in ${durationMs}ms: ${text.slice(0, 500)}`,
        );
    }

    return { json, durationMs, status: response.status };
}

async function loginUser(index) {
    const externalUserId = `${config.userPrefix}-${index}`;

    if (config.authMode === 'local') {
        const response = await fetch(`${config.baseUrl}/api/account/login`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                platform: 'Web',
                external_user_id: externalUserId,
                display_name: `Stress User ${index}`,
            }),
        });

        const text = await response.text();
        if (!response.ok) {
            throw new Error(`Login failed for ${externalUserId} (${response.status}): ${text}`);
        }

        const json = JSON.parse(text);

        return {
            index,
            external_user_id: externalUserId,
            user_id: json.member.id,
            token: json.token,
            session_id: null,
            partner_index: null,
        };
    }

    const user = {
        index,
        external_user_id: externalUserId,
        user_id: null,
        token: null,
        session_id: null,
        partner_index: null,
    };

    const { json } = await apiRequest('GET', '/api/account/me', user);
    user.user_id = json.id;

    return user;
}

async function createChatPair(sender, recipient) {
    const create = await apiRequest('POST', '/api/chat-requests', sender, {
        target_user_id: recipient.user_id,
    });

    const requestId = create.json.id;
    const accept = await apiRequest('POST', `/api/chat-requests/${requestId}/accept`, recipient);
    const sessionId = accept.json.chat_session_id;

    sender.session_id = sessionId;
    sender.partner_index = recipient.index;
    recipient.session_id = sessionId;
    recipient.partner_index = sender.index;
}

async function runPool(items, concurrency, worker) {
    let cursor = 0;
    const runners = Array.from({ length: Math.min(concurrency, items.length) }, async () => {
        while (cursor < items.length) {
            const i = cursor++;
            await worker(items[i], i);
        }
    });

    await Promise.all(runners);
}

async function main() {
    console.log(`Bootstrap: creating ${config.vus} users against ${config.baseUrl} (${config.authMode})`);

    if (config.authMode === 'integration' && !config.integrationSecret) {
        throw new Error('INTEGRATION_SECRET is required when AUTH_MODE=integration');
    }

    const indices = Array.from({ length: config.vus }, (_, i) => i);
    const users = new Array(config.vus);

    await runPool(indices, config.bootstrapConcurrency, async (index) => {
        users[index] = await loginUser(index);
        console.log(`  user ${index}: id=${users[index].user_id}`);
    });

    const pairs = Math.floor(config.vus / 2);
    for (let p = 0; p < pairs; p++) {
        const sender = users[p * 2];
        const recipient = users[p * 2 + 1];
        try {
            await createChatPair(sender, recipient);
            console.log(`  pair ${p}: session=${sender.session_id} (${sender.user_id} <-> ${recipient.user_id})`);
        } catch (error) {
            console.warn(`  pair ${p} skipped: ${error.message}`);
        }
    }

    let reverbKey = config.reverbAppKey;
    try {
        const sample = users[0];
        const { json } = await apiRequest('GET', '/api/realtime/config', sample);
        reverbKey = json.key || reverbKey;
    } catch (error) {
        console.warn(`  realtime/config unavailable, using REVERB_APP_KEY from env: ${error.message}`);
    }

    const state = {
        created_at: new Date().toISOString(),
        base_url: config.baseUrl,
        auth_mode: config.authMode,
        integration_platform: config.integrationPlatform,
        users,
        reverb: {
            key: reverbKey,
            host: config.wsHost,
            port: config.wsPort,
            scheme: config.wsScheme,
        },
        env: envSnapshot(config),
    };

    const logsDir = join(STRESS_ROOT, 'logs');
    mkdirSync(logsDir, { recursive: true });
    const statePath = join(logsDir, 'bootstrap-state.json');
    writeFileSync(statePath, JSON.stringify(state, null, 2));

    console.log(`Bootstrap complete: ${statePath}`);
    console.log(`  users: ${users.length}, chat pairs: ${pairs}, sessions with chat: ${users.filter((u) => u.session_id).length}`);
}

main().catch((error) => {
    console.error(error);
    process.exit(1);
});
