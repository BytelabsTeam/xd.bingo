import { create } from 'zustand';

export const BETA_STORAGE_KEY = 'nahsenas_is_beta';
export const ADMIN_STORAGE_KEY = 'nahsenas_is_admin';

export type DebugLogLevel = 'info' | 'warn' | 'error';
export type DebugTab = 'logs' | 'requests' | 'state' | 'storage';

export interface DebugLogEntry {
    id: number;
    ts: string;
    level: DebugLogLevel;
    category: string;
    message: string;
    data?: unknown;
}

export interface DebugRequestEntry {
    id: number;
    ts: string;
    method: string;
    url: string;
    target: DebugRequestTarget;
    status: number | null;
    durationMs: number;
    ok: boolean;
    requestBody?: string;
    responseBody?: string;
    error?: string;
}

export type DebugRequestTarget = 'core' | 'platform' | 'chat' | 'ai' | 'auth' | 'realtime' | 'other';

const MAX_ENTRIES = 150;

function readPersistedFlag(key: string): boolean {
    try {
        return sessionStorage.getItem(key) === '1';
    } catch {
        return false;
    }
}

function persistFlag(key: string, value: boolean): void {
    try {
        if (value) {
            sessionStorage.setItem(key, '1');
        } else {
            sessionStorage.removeItem(key);
        }
    } catch {
        // non-fatal
    }
}

interface DebugState {
    isBetaUser: boolean;
    isAdminUser: boolean;
    /** Collect logs/requests until beta status is known; stays on for beta/dev. */
    collectionEnabled: boolean;
    panelOpen: boolean;
    activeTab: DebugTab;
    logs: DebugLogEntry[];
    requests: DebugRequestEntry[];
    errorCount: number;
    nextLogId: number;
    nextRequestId: number;

    setBetaUser: (value: boolean) => void;
    setAdminUser: (value: boolean) => void;
    setPanelOpen: (open: boolean) => void;
    togglePanel: () => void;
    setActiveTab: (tab: DebugTab) => void;
    addLog: (entry: Omit<DebugLogEntry, 'id' | 'ts'>) => void;
    addRequest: (entry: Omit<DebugRequestEntry, 'id' | 'ts'> & Partial<Pick<DebugRequestEntry, 'target' | 'ok'>>) => void;
    clearLogs: () => void;
    clearRequests: () => void;
    clearAll: () => void;
}

function pushRing<T>(items: T[], entry: T, max: number): T[] {
    const next = [...items, entry];
    return next.length > max ? next.slice(next.length - max) : next;
}

export const useDebugStore = create<DebugState>((set, get) => ({
    isBetaUser: readPersistedFlag(BETA_STORAGE_KEY),
    isAdminUser: readPersistedFlag(ADMIN_STORAGE_KEY),
    collectionEnabled: true,
    panelOpen: false,
    activeTab: 'requests',
    logs: [],
    requests: [],
    errorCount: 0,
    nextLogId: 1,
    nextRequestId: 1,

    setBetaUser: (value) => {
        persistFlag(BETA_STORAGE_KEY, value);
        set({ isBetaUser: value });
    },

    setAdminUser: (value) => {
        persistFlag(ADMIN_STORAGE_KEY, value);
        set({ isAdminUser: value });
    },

    setPanelOpen: (open) => set({ panelOpen: open }),

    togglePanel: () => set({ panelOpen: !get().panelOpen }),

    setActiveTab: (tab) => set({ activeTab: tab }),

    addLog: (entry) => {
        if (!get().collectionEnabled) {
            return;
        }
        const id = get().nextLogId;
        const log: DebugLogEntry = {
            id,
            ts: new Date().toISOString(),
            ...entry,
        };
        set((s) => ({
            nextLogId: id + 1,
            logs: pushRing(s.logs, log, MAX_ENTRIES),
            errorCount: entry.level === 'error' ? s.errorCount + 1 : s.errorCount,
        }));
    },

    addRequest: (entry) => {
        if (!get().collectionEnabled) {
            return;
        }
        const id = get().nextRequestId;
        const failed = entry.error != null
            || entry.status == null
            || entry.status >= 400
            || entry.ok === false;
        const req: DebugRequestEntry = {
            ...entry,
            id,
            ts: new Date().toISOString(),
            target: entry.target ?? 'other',
            ok: entry.ok ?? (!failed && entry.status != null && entry.status < 400),
        };
        set((s) => ({
            nextRequestId: id + 1,
            requests: pushRing(s.requests, req, MAX_ENTRIES),
            errorCount: failed ? s.errorCount + 1 : s.errorCount,
        }));
    },

    clearLogs: () => set({ logs: [], errorCount: 0 }),

    clearRequests: () => set({ requests: [], errorCount: 0 }),

    clearAll: () => set({ logs: [], requests: [], errorCount: 0 }),
}));

/** Stop collecting and wipe buffers when the user is confirmed non-beta. */
export function disableDebugCollection(): void {
    useDebugStore.setState({
        collectionEnabled: false,
        logs: [],
        requests: [],
        errorCount: 0,
    });
}

/** Resume collection for beta/dev users. */
export function enableDebugCollection(): void {
    useDebugStore.setState({ collectionEnabled: true });
}
