import { useCallback, useEffect, useMemo, useState } from 'react';
import { logDebug } from '@/platform/debug/debugLog';
import { isRequestFailed } from '@/platform/debug/debugApiTrace';
import { captureStateSnapshot } from '@/platform/debug/debugStateSnapshot';
import { captureStorageSnapshot, type StorageSnapshot } from '@/platform/debug/debugStorageInspect';
import {
    useDebugStore,
    type DebugLogEntry,
    type DebugRequestEntry,
    type DebugRequestTarget,
    type DebugTab,
} from '@/platform/debug/debugStore';

const TABS: { id: DebugTab; label: string }[] = [
    { id: 'requests', label: 'Requests' },
    { id: 'logs', label: 'Logs' },
    { id: 'state', label: 'State' },
    { id: 'storage', label: 'Storage' },
];

const TARGET_LABELS: Record<DebugRequestTarget, string> = {
    core: 'Core',
    platform: 'MiniApp',
    chat: 'Chat',
    ai: 'AI',
    auth: 'Auth',
    realtime: 'WS',
    other: 'Other',
};

type RequestFilter = 'all' | 'success' | 'failed';

function safeJson(value: unknown): string {
    try {
        return JSON.stringify(value, null, 2);
    } catch {
        return String(value);
    }
}

async function copyText(text: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(text);
    } catch {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
    }
}

function formatTime(ts: string): string {
    try {
        return new Date(ts).toLocaleTimeString('fa-IR', { hour12: false });
    } catch {
        return ts;
    }
}

function displayUrl(url: string): string {
    try {
        const parsed = new URL(url, window.location.origin);
        const host = parsed.host !== window.location.host ? parsed.host : '';
        return `${host}${parsed.pathname}${parsed.search}`;
    } catch {
        return url;
    }
}

function LogsTab() {
    const logs = useDebugStore((s) => s.logs);
    const clearLogs = useDebugStore((s) => s.clearLogs);

    return (
        <div className="beta-debug-tab">
            <div className="beta-debug-tab__actions">
                <button type="button" className="beta-debug-btn" onClick={() => void copyText(logs.map(formatLogLine).join('\n\n'))}>
                    Copy all
                </button>
                <button type="button" className="beta-debug-btn" onClick={clearLogs}>Clear</button>
            </div>
            <div className="beta-debug-scroll">
                {logs.length === 0 ? (
                    <p className="beta-debug-empty">No logs yet.</p>
                ) : (
                    [...logs].reverse().map((entry) => (
                        <div key={entry.id} className={`beta-debug-log beta-debug-log--${entry.level}`}>
                            <div className="beta-debug-log__meta">
                                <span>{formatTime(entry.ts)}</span>
                                <span>{entry.category}</span>
                                <span>{entry.level}</span>
                            </div>
                            <div className="beta-debug-log__message">{entry.message}</div>
                            {entry.data !== undefined ? (
                                <pre className="beta-debug-pre" dir="ltr">{safeJson(entry.data)}</pre>
                            ) : null}
                        </div>
                    ))
                )}
            </div>
        </div>
    );
}

function formatLogLine(entry: DebugLogEntry): string {
    const lines = [`[${entry.ts}] ${entry.level.toUpperCase()} ${entry.category}: ${entry.message}`];
    if (entry.data !== undefined) {
        lines.push(safeJson(entry.data));
    }
    return lines.join('\n');
}

function RequestRow({ entry }: { entry: DebugRequestEntry }) {
    const [open, setOpen] = useState(false);
    const failed = isRequestFailed(entry);

    return (
        <div className={`beta-debug-req${failed ? ' beta-debug-req--error' : ' beta-debug-req--ok'}`}>
            <button
                type="button"
                className="beta-debug-req__head"
                onClick={() => setOpen((v) => !v)}
            >
                <div className="beta-debug-req__row">
                    <span className="beta-debug-req__method">{entry.method}</span>
                    <span className={`beta-debug-req__target beta-debug-req__target--${entry.target}`}>
                        {TARGET_LABELS[entry.target]}
                    </span>
                    <span className={`beta-debug-req__status${failed ? ' beta-debug-req__status--fail' : ''}`}>
                        {entry.status ?? 'ERR'}
                    </span>
                    <span className="beta-debug-req__ms">{entry.durationMs}ms</span>
                    <span className="beta-debug-req__chev">{open ? '▾' : '▸'}</span>
                </div>
                <div className="beta-debug-req__path" dir="ltr">{displayUrl(entry.url)}</div>
            </button>
            {open ? (
                <div className="beta-debug-req__body">
                    <div className="beta-debug-req__full-url" dir="ltr">{entry.url}</div>
                    <div className="beta-debug-req__ts" dir="ltr">{entry.ts}</div>
                    {entry.requestBody ? (
                        <>
                            <strong>Request</strong>
                            <pre className="beta-debug-pre" dir="ltr">{entry.requestBody}</pre>
                        </>
                    ) : null}
                    {entry.responseBody ? (
                        <>
                            <strong>Response</strong>
                            <pre className="beta-debug-pre" dir="ltr">{entry.responseBody}</pre>
                        </>
                    ) : null}
                    {entry.error ? (
                        <>
                            <strong>Error</strong>
                            <pre className="beta-debug-pre beta-debug-pre--error" dir="ltr">{entry.error}</pre>
                        </>
                    ) : null}
                </div>
            ) : null}
        </div>
    );
}

function RequestsTab() {
    const requests = useDebugStore((s) => s.requests);
    const clearRequests = useDebugStore((s) => s.clearRequests);
    const [filter, setFilter] = useState<RequestFilter>('all');

    const filtered = useMemo(() => {
        const list = [...requests].reverse();
        if (filter === 'success') {
            return list.filter((entry) => !isRequestFailed(entry));
        }
        if (filter === 'failed') {
            return list.filter((entry) => isRequestFailed(entry));
        }
        return list;
    }, [requests, filter]);

    const counts = useMemo(() => {
        const failed = requests.filter(isRequestFailed).length;
        return {
            all: requests.length,
            success: requests.length - failed,
            failed,
        };
    }, [requests]);

    return (
        <div className="beta-debug-tab">
            <div className="beta-debug-filters">
                {(['all', 'success', 'failed'] as const).map((id) => (
                    <button
                        key={id}
                        type="button"
                        className={`beta-debug-filter${filter === id ? ' beta-debug-filter--active' : ''}${id === 'failed' ? ' beta-debug-filter--fail' : ''}${id === 'success' ? ' beta-debug-filter--ok' : ''}`}
                        onClick={() => setFilter(id)}
                    >
                        {id === 'all' ? 'All' : id === 'success' ? 'OK' : 'Failed'}
                        {' '}
                        ({counts[id]})
                    </button>
                ))}
            </div>
            <div className="beta-debug-tab__actions">
                <button type="button" className="beta-debug-btn" onClick={() => void copyText(safeJson(filtered))}>
                    Copy
                </button>
                <button type="button" className="beta-debug-btn" onClick={clearRequests}>Clear</button>
            </div>
            <div className="beta-debug-scroll">
                {filtered.length === 0 ? (
                    <p className="beta-debug-empty">
                        {requests.length === 0 ? 'No requests captured yet.' : 'No requests match this filter.'}
                    </p>
                ) : (
                    filtered.map((entry) => (
                        <RequestRow key={entry.id} entry={entry} />
                    ))
                )}
            </div>
        </div>
    );
}

function StateTab() {
    const [snapshot, setSnapshot] = useState<Record<string, unknown> | null>(null);

    const refresh = useCallback(() => {
        setSnapshot(captureStateSnapshot());
    }, []);

    useEffect(() => {
        refresh();
    }, [refresh]);

    return (
        <div className="beta-debug-tab">
            <div className="beta-debug-tab__actions">
                <button type="button" className="beta-debug-btn" onClick={refresh}>Refresh</button>
                <button type="button" className="beta-debug-btn" onClick={() => snapshot && void copyText(safeJson(snapshot))}>
                    Copy
                </button>
            </div>
            <div className="beta-debug-scroll">
                {snapshot ? (
                    <pre className="beta-debug-pre" dir="ltr">{safeJson(snapshot)}</pre>
                ) : (
                    <p className="beta-debug-empty">Loading…</p>
                )}
            </div>
        </div>
    );
}

function StorageTab() {
    const [snapshot, setSnapshot] = useState<StorageSnapshot | null>(null);
    const [loading, setLoading] = useState(false);

    const refresh = useCallback(async () => {
        setLoading(true);
        try {
            setSnapshot(await captureStorageSnapshot());
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void refresh();
    }, [refresh]);

    return (
        <div className="beta-debug-tab">
            <div className="beta-debug-tab__actions">
                <button type="button" className="beta-debug-btn" onClick={() => void refresh()} disabled={loading}>
                    {loading ? 'Loading…' : 'Refresh'}
                </button>
                <button type="button" className="beta-debug-btn" onClick={() => snapshot && void copyText(safeJson(snapshot))}>
                    Copy
                </button>
            </div>
            <div className="beta-debug-scroll">
                {snapshot ? (
                    <pre className="beta-debug-pre" dir="ltr">{safeJson(snapshot)}</pre>
                ) : (
                    <p className="beta-debug-empty">{loading ? 'Loading…' : 'No data.'}</p>
                )}
            </div>
        </div>
    );
}

export function BetaDebugDrawer() {
    const panelOpen = useDebugStore((s) => s.panelOpen);
    const activeTab = useDebugStore((s) => s.activeTab);
    const requests = useDebugStore((s) => s.requests);
    const togglePanel = useDebugStore((s) => s.togglePanel);
    const setPanelOpen = useDebugStore((s) => s.setPanelOpen);
    const setActiveTab = useDebugStore((s) => s.setActiveTab);

    const failedCount = useMemo(
        () => requests.filter(isRequestFailed).length,
        [requests],
    );

    useEffect(() => {
        logDebug('info', 'ui', 'BetaDebugDrawer mounted', {
            href: window.location.href,
            path: window.location.pathname,
        });
    }, []);

    return (
        <div className={`beta-debug-root${panelOpen ? ' beta-debug-root--open' : ''}`} aria-live="polite">
            {!panelOpen ? (
                <button
                    type="button"
                    className="beta-debug-fab"
                    onClick={togglePanel}
                    aria-label="Open debug panel"
                >
                    DBG
                    {failedCount > 0 ? (
                        <span className="beta-debug-fab__badge">{failedCount}</span>
                    ) : null}
                </button>
            ) : null}

            {panelOpen ? (
                <>
                    <button
                        type="button"
                        className="beta-debug-backdrop"
                        aria-label="Close debug panel"
                        onClick={() => setPanelOpen(false)}
                    />
                    <div className="beta-debug-sheet" role="dialog" aria-modal="true" aria-label="Debug panel">
                        <div className="beta-debug-sheet__header">
                            <strong>Debug</strong>
                            <button type="button" className="beta-debug-btn" onClick={() => setPanelOpen(false)}>
                                Close
                            </button>
                        </div>
                        <div className="beta-debug-sheet__tabs" role="tablist">
                            {TABS.map(({ id, label }) => (
                                <button
                                    key={id}
                                    type="button"
                                    role="tab"
                                    aria-selected={activeTab === id}
                                    className={`beta-debug-sheet__tab${activeTab === id ? ' beta-debug-sheet__tab--active' : ''}`}
                                    onClick={() => setActiveTab(id)}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>
                        <div className="beta-debug-sheet__body">
                            {activeTab === 'requests' ? <RequestsTab /> : null}
                            {activeTab === 'logs' ? <LogsTab /> : null}
                            {activeTab === 'state' ? <StateTab /> : null}
                            {activeTab === 'storage' ? <StorageTab /> : null}
                        </div>
                    </div>
                </>
            ) : null}
        </div>
    );
}
