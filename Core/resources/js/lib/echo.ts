import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { getToken } from '@/lib/auth';

declare global {
    interface Window {
        Pusher: typeof Pusher;
        Echo?: Echo<'reverb'>;
    }
}

window.Pusher = Pusher;

let echoInstance: Echo<'reverb'> | null = null;

const inflightChannelAuth = new Map<string, Promise<Record<string, unknown>>>();

function reverbKey(): string {
    return import.meta.env.VITE_REVERB_APP_KEY ?? '';
}

function reverbHost(): string {
    const host = import.meta.env.VITE_REVERB_HOST;
    return host && host.length > 0 ? host : window.location.hostname;
}

function reverbPort(): number {
    const raw = import.meta.env.VITE_REVERB_PORT;
    if (raw === undefined || raw === '') {
        return 8080;
    }

    return Number(raw);
}

function reverbScheme(): string {
    return import.meta.env.VITE_REVERB_SCHEME ?? 'http';
}

async function authorizeChannel(
    socketId: string,
    channelName: string,
): Promise<Record<string, unknown>> {
    const key = `${socketId}:${channelName}`;
    const pending = inflightChannelAuth.get(key);
    if (pending) {
        return pending;
    }

    const request = fetch('/api/broadcasting/auth', {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            Authorization: `Bearer ${getToken() ?? ''}`,
        },
        body: JSON.stringify({
            socket_id: socketId,
            channel_name: channelName,
        }),
    }).then(async (response) => {
        if (!response.ok) {
            throw new Error(`Channel auth failed (${response.status})`);
        }

        return (await response.json()) as Record<string, unknown>;
    });

    inflightChannelAuth.set(key, request);

    try {
        return await request;
    } finally {
        inflightChannelAuth.delete(key);
    }
}

export function createEcho(): Echo<'reverb'> {
    const key = reverbKey();
    if (!key) {
        throw new Error('VITE_REVERB_APP_KEY is not configured');
    }

    const scheme = reverbScheme();
    const port = reverbPort();

    return new Echo({
        broadcaster: 'reverb',
        key,
        wsHost: reverbHost(),
        wsPort: port,
        wssPort: port,
        forceTLS: scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        authorizer: (channel) => ({
            authorize: (socketId, callback) => {
                void authorizeChannel(socketId, channel.name)
                    .then((auth) => {
                        callback(null, auth);
                    })
                    .catch((error: Error) => {
                        callback(error, null);
                    });
            },
        }),
    });
}

export function getEcho(): Echo<'reverb'> | null {
    return echoInstance;
}

/** Returns a singleton Echo instance; does not disconnect an existing connection. */
export function connectEcho(): Echo<'reverb'> {
    if (echoInstance) {
        return echoInstance;
    }

    echoInstance = createEcho();

    return echoInstance;
}

export function disconnectEcho(): void {
    if (echoInstance) {
        echoInstance.disconnect();
        echoInstance = null;
    }

    inflightChannelAuth.clear();
}

export type RealtimeConnectionState =
    | 'disconnected'
    | 'connecting'
    | 'reconnecting'
    | 'connected';

export function bindEchoConnectionHandlers(
    echo: Echo<'reverb'>,
    onStateChange: (state: RealtimeConnectionState) => void,
): () => void {
    const connector = echo.connector as {
        pusher?: {
            connection: {
                state: string;
                bind: (event: string, handler: () => void) => void;
                unbind: (event: string, handler: () => void) => void;
            };
        };
    };

    const connection = connector.pusher?.connection;
    if (!connection) {
        onStateChange('connected');
        return () => undefined;
    }

    const mapState = (raw: string): RealtimeConnectionState => {
        if (raw === 'connected') {
            return 'connected';
        }

        if (raw === 'connecting') {
            return 'connecting';
        }

        if (raw === 'unavailable' || raw === 'failed') {
            return 'reconnecting';
        }

        return 'disconnected';
    };

    const handleStateChange = () => {
        onStateChange(mapState(connection.state));
    };

    connection.bind('state_change', handleStateChange);
    connection.bind('connected', handleStateChange);
    connection.bind('connecting', handleStateChange);
    connection.bind('unavailable', handleStateChange);
    connection.bind('failed', handleStateChange);
    connection.bind('disconnected', handleStateChange);

    onStateChange(mapState(connection.state));

    return () => {
        connection.unbind('state_change', handleStateChange);
        connection.unbind('connected', handleStateChange);
        connection.unbind('connecting', handleStateChange);
        connection.unbind('unavailable', handleStateChange);
        connection.unbind('failed', handleStateChange);
        connection.unbind('disconnected', handleStateChange);
    };
}
