import { appendFileSync, mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import Pusher from 'pusher-js';
import { loadEnv, readBootstrapState, envSnapshot, STRESS_ROOT } from '../setup/lib/config.mjs';

const PusherClient = Pusher.default ?? Pusher;

const config = loadEnv();
const reportDir = config.reportDir || join(STRESS_ROOT, 'reports/latest');
const wsLogPath = join(reportDir, 'ws-events.jsonl');

mkdirSync(reportDir, { recursive: true });

function logEvent(entry) {
    appendFileSync(wsLogPath, `${JSON.stringify(entry)}\n`);
}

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

async function authorizeChannel(user, socketId, channelName) {
    const response = await fetch(`${config.baseUrl}/api/broadcasting/auth`, {
        method: 'POST',
        headers: authHeaders(user),
        body: JSON.stringify({
            socket_id: socketId,
            channel_name: channelName,
        }),
    });

    if (!response.ok) {
        const text = await response.text();
        throw new Error(`Channel auth failed (${response.status}): ${text.slice(0, 200)}`);
    }

    return response.json();
}

function parseDuration(duration) {
    const match = /^(\d+(?:\.\d+)?)(ms|s|m|h)$/.exec(duration.trim());
    if (!match) {
        return 180_000;
    }

    const value = Number(match[1]);
    const unit = match[2];

    switch (unit) {
        case 'ms':
            return value;
        case 's':
            return value * 1000;
        case 'm':
            return value * 60_000;
        case 'h':
            return value * 3_600_000;
        default:
            return 180_000;
    }
}

function createClient(user, reverb) {
    const forceTLS = reverb.scheme === 'wss' || reverb.scheme === 'https';

    return new PusherClient(reverb.key, {
        wsHost: reverb.host,
        wsPort: reverb.port,
        wssPort: reverb.port,
        forceTLS,
        enabledTransports: ['ws', 'wss'],
        cluster: 'mt1',
        authorizer: (channel) => ({
            authorize: (socketId, callback) => {
                authorizeChannel(user, socketId, channel.name)
                    .then((auth) => callback(null, auth))
                    .catch((error) => callback(error, null));
            },
        }),
    });
}

async function connectUser(user, reverb, vuIndex) {
    const started = Date.now();
    const channelName = `private-user.${user.user_id}`;
    const sessionChannelName = user.session_id ? `private-session.${user.session_id}` : null;

    return new Promise((resolve) => {
        let connected = false;
        let sessionSubscribed = false;
        const pusher = createClient(user, reverb);

        const timeout = setTimeout(() => {
            logEvent({
                ts: new Date().toISOString(),
                vu: vuIndex,
                user_id: user.user_id,
                event: 'connect_timeout',
                connect_ms: Date.now() - started,
                error: 'connection timeout after 30s',
            });
            pusher.disconnect();
            resolve();
        }, 30_000);

        pusher.connection.bind('connected', () => {
            connected = true;
            logEvent({
                ts: new Date().toISOString(),
                vu: vuIndex,
                user_id: user.user_id,
                event: 'connected',
                connect_ms: Date.now() - started,
                socket_id: pusher.connection.socket_id,
            });

            const userChannel = pusher.subscribe(channelName);
            userChannel.bind('pusher:subscription_succeeded', () => {
                logEvent({
                    ts: new Date().toISOString(),
                    vu: vuIndex,
                    user_id: user.user_id,
                    event: 'user_channel_subscribed',
                    channel: channelName,
                    connect_ms: Date.now() - started,
                });
            });

            userChannel.bind_global((eventName, data) => {
                if (eventName.startsWith('pusher:')) {
                    return;
                }

                logEvent({
                    ts: new Date().toISOString(),
                    vu: vuIndex,
                    user_id: user.user_id,
                    event: 'ws_event',
                    channel: channelName,
                    event_name: eventName,
                    payload_bytes: JSON.stringify(data || {}).length,
                });
            });

            if (sessionChannelName) {
                const sessionChannel = pusher.subscribe(sessionChannelName);
                sessionChannel.bind('pusher:subscription_succeeded', () => {
                    sessionSubscribed = true;
                    logEvent({
                        ts: new Date().toISOString(),
                        vu: vuIndex,
                        user_id: user.user_id,
                        event: 'session_channel_subscribed',
                        channel: sessionChannelName,
                        connect_ms: Date.now() - started,
                    });
                });

                sessionChannel.bind('.ChatMessageReceived', (payload) => {
                    logEvent({
                        ts: new Date().toISOString(),
                        vu: vuIndex,
                        user_id: user.user_id,
                        event: 'ChatMessageReceived',
                        channel: sessionChannelName,
                        message_id: payload?.id,
                        session_id: payload?.session_id,
                    });
                });
            }
        });

        pusher.connection.bind('error', (error) => {
            logEvent({
                ts: new Date().toISOString(),
                vu: vuIndex,
                user_id: user.user_id,
                event: 'connection_error',
                connect_ms: Date.now() - started,
                error: error?.error?.data?.message || String(error),
            });
        });

        pusher.connection.bind('disconnected', () => {
            logEvent({
                ts: new Date().toISOString(),
                vu: vuIndex,
                user_id: user.user_id,
                event: 'disconnected',
                was_connected: connected,
                session_subscribed: sessionSubscribed,
            });
        });

        const holdMs = parseDuration(config.duration) + parseDuration(config.rampUp) + config.wsGraceMs;

        setTimeout(() => {
            clearTimeout(timeout);
            pusher.disconnect();
            resolve();
        }, holdMs);
    });
}

async function main() {
    if (!config.enableWs) {
        console.log('WS load skipped (ENABLE_WS=false)');
        writeFileSync(wsLogPath, '');
        return;
    }

    const state = readBootstrapState();
    const users = state.users.slice(0, config.wsConnections);
    const reverb = state.reverb;

    console.log(`WS load: ${users.length} connections to ${reverb.scheme}://${reverb.host}:${reverb.port}`);

    logEvent({
        ts: new Date().toISOString(),
        event: 'ws_run_start',
        connections: users.length,
        reverb,
    });

    const batchSize = 20;
    const connections = [];

    for (let i = 0; i < users.length; i += batchSize) {
        const batch = users.slice(i, i + batchSize);
        for (let offset = 0; offset < batch.length; offset++) {
            connections.push(connectUser(batch[offset], reverb, i + offset + 1));
        }
        await new Promise((resolve) => setTimeout(resolve, 250));
    }

    await Promise.all(connections);

    logEvent({
        ts: new Date().toISOString(),
        event: 'ws_run_complete',
        connections: users.length,
    });

    console.log(`WS events logged to ${wsLogPath}`);
}

main().catch((error) => {
    logEvent({
        ts: new Date().toISOString(),
        event: 'ws_run_fatal',
        error: error.message,
    });
    console.error(error);
    process.exit(1);
});
