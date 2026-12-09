import { useEffect, useRef, useState } from 'react';
import { useChatStore } from '@/features/chat/state/chatStore';

type BannerPhase = 'hidden' | 'disconnected' | 'ok';
type BannerTone = 'down' | 'connecting' | 'ok';

const OK_VISIBLE_MS = 2000;

function IconOffline() {
    return (
        <svg className="socket-status-banner__svg" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <g className="socket-status-banner__offline-waves" stroke="currentColor" strokeWidth={2.1} strokeLinecap="round" strokeLinejoin="round">
                <path d="M5 12.55a11 11 0 0114.08 0" />
                <path d="M1.42 9a16 16 0 0121.16 0" />
                <path d="M8.53 16.11a6 6 0 016.95 0" />
            </g>
            <circle className="socket-status-banner__offline-dot" cx="12" cy="20" r="1.35" fill="currentColor" />
            <path className="socket-status-banner__offline-slash" d="M4 4l16 16" stroke="currentColor" strokeWidth={2.3} strokeLinecap="round" />
        </svg>
    );
}

function IconConnecting() {
    return (
        <span className="socket-status-banner__radar" aria-hidden="true">
            <span className="socket-status-banner__radar-ring" />
            <span className="socket-status-banner__radar-ring socket-status-banner__radar-ring--delayed" />
            <span className="socket-status-banner__radar-core" />
            <span className="socket-status-banner__radar-arc" />
        </span>
    );
}

function IconOnline() {
    return (
        <svg className="socket-status-banner__svg" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle className="socket-status-banner__ok-ring" cx="12" cy="12" r="9" stroke="currentColor" strokeWidth={2} />
            <polyline
                className="socket-status-banner__ok-check"
                points="8 12.5 11 15.5 16.5 9.5"
                stroke="currentColor"
                strokeWidth={2.4}
                strokeLinecap="round"
                strokeLinejoin="round"
            />
        </svg>
    );
}

/**
 * Global socket indicator (contract 5.0.0). Hidden while connected.
 * Shows disconnect/reconnecting; after reconnect shows brief OK then hides.
 * Stays hidden through cold-start / bootstrap until the socket has connected once.
 */
export function SocketStatusBanner() {
    const connection = useChatStore((s) => s.connection);
    const hasEverConnected = useChatStore((s) => s.hasEverConnected);
    const [phase, setPhase] = useState<BannerPhase>('hidden');
    const sawDisconnectRef = useRef(false);
    const okTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => {
        if (okTimerRef.current) {
            clearTimeout(okTimerRef.current);
            okTimerRef.current = null;
        }

        // Initial store state is `disconnected` before Echo boots — do not treat that as a drop.
        if (!hasEverConnected) {
            setPhase('hidden');
            return;
        }

        if (connection === 'disconnected' || connection === 'reconnecting') {
            sawDisconnectRef.current = true;
            setPhase('disconnected');
            return;
        }

        if (connection === 'connecting') {
            if (sawDisconnectRef.current) {
                setPhase('disconnected');
            }
            return;
        }

        if (connection === 'connected') {
            if (sawDisconnectRef.current) {
                sawDisconnectRef.current = false;
                setPhase('ok');
                okTimerRef.current = setTimeout(() => {
                    setPhase('hidden');
                    okTimerRef.current = null;
                }, OK_VISIBLE_MS);
                return;
            }
            setPhase('hidden');
        }
    }, [connection, hasEverConnected]);

    useEffect(() => () => {
        if (okTimerRef.current) {
            clearTimeout(okTimerRef.current);
        }
    }, []);

    if (phase === 'hidden') {
        return null;
    }

    const isConnecting = connection === 'reconnecting' || connection === 'connecting';
    const tone: BannerTone = phase === 'ok' ? 'ok' : isConnecting ? 'connecting' : 'down';
    const label = tone === 'ok'
        ? 'متصل شد'
        : tone === 'connecting'
            ? 'در حال اتصال…'
            : 'قطع شد';

    return (
        <div className="socket-status-banner-host" role="status" aria-live="polite">
            <div className={`socket-status-banner socket-status-banner--${tone}`} key={tone}>
                <div className="socket-status-banner__icon" aria-hidden="true">
                    {tone === 'connecting' ? <IconConnecting /> : tone === 'ok' ? <IconOnline /> : <IconOffline />}
                </div>
                <span className="socket-status-banner__text">{label}</span>
            </div>
        </div>
    );
}
