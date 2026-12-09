import { useDebugStore, type DebugLogLevel } from './debugStore';

export function logDebug(
    level: DebugLogLevel,
    category: string,
    message: string,
    data?: unknown,
): void {
    if (!useDebugStore.getState().collectionEnabled) {
        return;
    }

    useDebugStore.getState().addLog({ level, category, message, data });

    const prefix = `[beta-debug:${category}]`;
    if (level === 'error') {
        console.error(prefix, message, data ?? '');
    } else if (level === 'warn') {
        console.warn(prefix, message, data ?? '');
    } else {
        console.debug(prefix, message, data ?? '');
    }
}
