import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { traceFetch } from '@/platform/debug/debugApiTrace';
import type { RealtimeConfig, RealtimeConnectionState } from '../types';

declare global {
    interface Window {
        Pusher: typeof Pusher;
    }
}

window.Pusher = Pusher;

type EchoInstance = Echo<'reverb'>;

let echoInstance: EchoInstance | null = null;

/** Mutable bridge token so remint can refresh auth without tearing down the socket. */
let activeBridgeToken = '';
let activeConfigFingerprint = '';

function configFingerprint(config: RealtimeConfig): string {
    return `${config.key}|${config.host}|${config.port}|${config.scheme}|${config.auth_endpoint}`;
}

/**
 * Build an Echo client that connects directly to core Reverb using the
 * realtime config + scoped bridge token minted by our backend. The channel
 * authorizer calls core's absolute `auth_endpoint` with the bridge token —
 * the platform secret never reaches the client.
 *
 * Keeps a singleton like Core's SPA: tearing down while Pusher is still
 * connecting surfaces "WebSocket is closed before the connection is established."
 */
export function connectEcho(config: RealtimeConfig, bridgeToken: string): EchoInstance {
    activeBridgeToken = bridgeToken;
    const fingerprint = configFingerprint(config);

    if (echoInstance && activeConfigFingerprint === fingerprint) {
        return echoInstance;
    }

    disconnectEcho();
    activeConfigFingerprint = fingerprint;
    activeBridgeToken = bridgeToken;

    echoInstance = new Echo({
        broadcaster: 'reverb',
        key: config.key,
        wsHost: config.host,
        wsPort: config.port,
        wssPort: config.port,
        forceTLS: config.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        // laravel-echo's ChannelAuthorizerGenerator type is stricter than our
        // custom fetch-based authorizer; the shape is correct at runtime.
        // @ts-expect-error -- third-party authorizer typing mismatch
        authorizer: (channel: { name: string }) => ({
            authorize: (socketId: string, callback: (error: Error | null, data: unknown) => void) => {
                const body = JSON.stringify({ socket_id: socketId, channel_name: channel.name });
                traceFetch(config.auth_endpoint, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        Authorization: `Bearer ${activeBridgeToken}`,
                    },
                    body,
                }, { requestBody: body })
                    .then(async (response) => {
                        if (!response.ok) {
                            callback(new Error(`Channel auth failed (${response.status})`), null);
                            return;
                        }
                        callback(null, await response.json());
                    })
                    .catch((error: Error) => callback(error, null));
            },
        }),
    }) as EchoInstance;

    return echoInstance;
}

export function getEcho(): EchoInstance | null {
    return echoInstance;
}

export function disconnectEcho(): void {
    if (echoInstance) {
        logConnection('WS teardown');
        try {
            echoInstance.disconnect();
        } catch {
            // ignore
        }
        echoInstance = null;
    }
    activeConfigFingerprint = '';
    activeBridgeToken = '';
}

function mapPusherState(state: string | undefined): RealtimeConnectionState {
    if (state === 'connected') return 'connected';
    if (state === 'connecting') return 'connecting';
    if (state === 'unavailable' || state === 'failed') return 'reconnecting';
    return 'disconnected';
}

function logConnection(message: string, detail?: unknown): void {
    const stamp = new Date().toISOString();
    if (detail !== undefined) {
        console.debug(`[chat-realtime] ${stamp} ${message}`, detail);
        return;
    }
    console.debug(`[chat-realtime] ${stamp} ${message}`);
}

export function getPusherSocketId(echo: EchoInstance): string | null {
    const connector = echo.connector as {
        pusher?: { connection?: { socket_id?: string } };
    };
    return connector.pusher?.connection?.socket_id ?? null;
}

export function bindConnectionState(
    echo: EchoInstance,
    onState: (state: RealtimeConnectionState) => void,
): () => void {
    const connector = echo.connector as {
        pusher?: {
            connection: {
                state?: string;
                bind: (event: string, handler: (data?: unknown) => void) => void;
                unbind: (event: string, handler: (data?: unknown) => void) => void;
            };
        };
    };

    const connection = connector.pusher?.connection;
    if (!connection) {
        onState('connected');
        return () => undefined;
    }

    let previousRawState = connection.state;

    const logStateTransition = (rawState: string | undefined, mapped: RealtimeConnectionState) => {
        if (mapped === 'connected') {
            logConnection(`WS connected (socket_id=${getPusherSocketId(echo) ?? 'unknown'})`);
            return;
        }
        if (mapped === 'connecting') {
            logConnection(`WS connecting… (from: ${previousRawState ?? 'unknown'})`);
            return;
        }
        if (mapped === 'reconnecting') {
            logConnection(`WS reconnecting… (from: ${previousRawState ?? 'unknown'}, raw: ${rawState ?? 'unknown'})`);
            return;
        }
        logConnection(`WS disconnected (raw: ${rawState ?? 'unknown'})`);
    };

    // In production (behind a TLS reverse proxy whose idle timeout recycles the
    // socket) Pusher routinely passes through `connecting`/`unavailable` during
    // its own automatic reconnection cycles. These blips recover within a second
    // or two and never interrupt message delivery, so surfacing them instantly
    // makes the header flash "reconnecting" even though the user is online.
    //
    // Apply `connected` immediately (good news, no delay), but defer any
    // non-connected state by a grace window — if the socket recovers before it
    // elapses, the UI never flips. A real outage outlasts the window and is
    // still shown as "reconnecting".
    const GRACE_MS = 4000;
    let pendingTimer: ReturnType<typeof setTimeout> | null = null;
    let pendingState: RealtimeConnectionState | null = null;

    const clearPending = () => {
        if (pendingTimer) {
            clearTimeout(pendingTimer);
            pendingTimer = null;
        }
        pendingState = null;
    };

    const emit = (state: RealtimeConnectionState) => {
        if (state === 'connected') {
            clearPending();
            logStateTransition('connected', state);
            onState('connected');
            return;
        }
        // Remember the latest non-connected state; debounce surfacing it.
        pendingState = state;
        if (pendingTimer) {
            return;
        }
        pendingTimer = setTimeout(() => {
            pendingTimer = null;
            if (pendingState) {
                logStateTransition(connection.state, pendingState);
                onState(pendingState);
                pendingState = null;
            }
        }, GRACE_MS);
    };

    // state_change is the authoritative event in Pusher.js — it fires for every
    // transition and is more reliable than binding individual state-name events.
    const onStateChange = (states: { previous: string; current: string }) => {
        previousRawState = states.previous;
        emit(mapPusherState(states.current));
    };

    connection.bind('state_change', onStateChange as (data?: unknown) => void);

    // Sync immediately with whatever state Pusher is already in.
    emit(mapPusherState(connection.state));

    return () => {
        clearPending();
        connection.unbind('state_change', onStateChange as (data?: unknown) => void);
    };
}
