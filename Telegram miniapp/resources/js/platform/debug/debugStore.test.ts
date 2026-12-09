import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    disableDebugCollection,
    enableDebugCollection,
    useDebugStore,
} from '@/platform/debug/debugStore';

function createMemoryStorage(): Storage {
    const map = new Map<string, string>();
    return {
        get length() {
            return map.size;
        },
        clear: () => map.clear(),
        getItem: (key: string) => map.get(key) ?? null,
        key: (index: number) => [...map.keys()][index] ?? null,
        removeItem: (key: string) => {
            map.delete(key);
        },
        setItem: (key: string, value: string) => {
            map.set(key, value);
        },
    };
}

describe('debugStore ring buffer', () => {
    let session: Storage;

    beforeEach(() => {
        session = createMemoryStorage();
        vi.stubGlobal('sessionStorage', session);
        useDebugStore.setState({
            isBetaUser: false,
            isAdminUser: false,
            collectionEnabled: true,
            panelOpen: false,
            activeTab: 'requests',
            logs: [],
            requests: [],
            errorCount: 0,
            nextLogId: 1,
            nextRequestId: 1,
        });
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('evicts oldest logs when exceeding max entries', () => {
        for (let i = 0; i < 160; i += 1) {
            useDebugStore.getState().addLog({
                level: 'info',
                category: 'test',
                message: `log-${i}`,
            });
        }

        const logs = useDebugStore.getState().logs;
        expect(logs).toHaveLength(150);
        expect(logs[0]?.message).toBe('log-10');
        expect(logs.at(-1)?.message).toBe('log-159');
    });

    it('increments errorCount for error logs and failed requests', () => {
        useDebugStore.getState().addLog({
            level: 'error',
            category: 'bootstrap',
            message: 'failed',
        });
        useDebugStore.getState().addRequest({
            method: 'GET',
            url: '/api/foo',
            target: 'core',
            status: 500,
            durationMs: 12,
            ok: false,
        });

        expect(useDebugStore.getState().errorCount).toBe(2);
    });

    it('disableDebugCollection clears buffers and stops collection', () => {
        useDebugStore.getState().addLog({
            level: 'info',
            category: 'test',
            message: 'hello',
        });
        disableDebugCollection();

        expect(useDebugStore.getState().logs).toEqual([]);
        expect(useDebugStore.getState().collectionEnabled).toBe(false);

        useDebugStore.getState().addLog({
            level: 'info',
            category: 'test',
            message: 'ignored',
        });
        expect(useDebugStore.getState().logs).toEqual([]);
    });

    it('persists beta flag in sessionStorage', () => {
        useDebugStore.getState().setBetaUser(true);
        expect(session.getItem('nahsenas_is_beta')).toBe('1');

        useDebugStore.getState().setBetaUser(false);
        expect(session.getItem('nahsenas_is_beta')).toBeNull();
    });

    it('persists admin flag in sessionStorage', () => {
        useDebugStore.getState().setAdminUser(true);
        expect(session.getItem('nahsenas_is_admin')).toBe('1');

        useDebugStore.getState().setAdminUser(false);
        expect(session.getItem('nahsenas_is_admin')).toBeNull();
    });

    it('enableDebugCollection resumes collection', () => {
        disableDebugCollection();
        enableDebugCollection();
        useDebugStore.getState().addLog({
            level: 'info',
            category: 'test',
            message: 'back',
        });
        expect(useDebugStore.getState().logs).toHaveLength(1);
    });
});
