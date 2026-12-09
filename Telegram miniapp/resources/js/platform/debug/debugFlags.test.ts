import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    canFullRestartOnboarding,
    isBetaDebugEnabled,
    isBetaUser,
    setAdminUser,
    setBetaUser,
} from '@/platform/debug/debugFlags';
import { useDebugStore } from '@/platform/debug/debugStore';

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

describe('debugFlags', () => {
    let session: Storage;

    beforeEach(() => {
        session = createMemoryStorage();
        vi.stubGlobal('sessionStorage', session);
        useDebugStore.setState({
            isBetaUser: false,
            isAdminUser: false,
            collectionEnabled: true,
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

    it('isBetaDebugEnabled is always true for now', () => {
        expect(isBetaDebugEnabled()).toBe(true);
        setBetaUser(false);
        expect(isBetaDebugEnabled()).toBe(true);
    });

    it('setBetaUser stores beta flag without disabling collection', () => {
        setBetaUser(true);
        expect(isBetaUser()).toBe(true);
        expect(useDebugStore.getState().collectionEnabled).toBe(true);

        useDebugStore.getState().addLog({
            level: 'info',
            category: 'test',
            message: 'kept',
        });
        expect(useDebugStore.getState().logs).toHaveLength(1);
    });

    it('setBetaUser(false) still keeps collection enabled', () => {
        setBetaUser(false);
        expect(isBetaUser()).toBe(false);
        expect(useDebugStore.getState().collectionEnabled).toBe(true);

        useDebugStore.getState().addLog({
            level: 'info',
            category: 'test',
            message: 'still-collecting',
        });
        expect(useDebugStore.getState().logs).toHaveLength(1);
    });

    it('canFullRestartOnboarding is true for beta or admin', () => {
        expect(canFullRestartOnboarding()).toBe(false);

        setBetaUser(true);
        expect(canFullRestartOnboarding()).toBe(true);

        setBetaUser(false);
        setAdminUser(true);
        expect(canFullRestartOnboarding()).toBe(true);
    });
});
