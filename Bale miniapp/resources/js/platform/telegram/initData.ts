import { isTelegramMockMode, resolveTelegramWebApp } from './mockTelegramWebApp';

export function getTelegramInitData(): string {
    try {
        return resolveTelegramWebApp().initData || '';
    } catch {
        return '';
    }
}

export function parseTelegramUserIdFromInitData(initData: string): string | null {
    if (!initData) {
        return null;
    }

    try {
        const params = new URLSearchParams(initData);
        const userJson = params.get('user');
        if (!userJson) {
            return null;
        }

        const user = JSON.parse(userJson) as { id?: number | string };
        if (user?.id === undefined || user.id === null) {
            return null;
        }

        return String(user.id);
    } catch {
        return null;
    }
}

export async function waitForTelegramInitData(timeoutMs = 3000, intervalMs = 50): Promise<string> {
    if (isTelegramMockMode()) {
        return getTelegramInitData();
    }

    const deadline = Date.now() + timeoutMs;

    while (Date.now() < deadline) {
        const initData = getTelegramInitData();
        if (initData) {
            return initData;
        }

        await new Promise((resolve) => {
            window.setTimeout(resolve, intervalMs);
        });
    }

    return getTelegramInitData();
}

export function shouldBlockOnAuthFailure(): boolean {
    return !isTelegramMockMode() && !window.__MINIAPP_CONFIG__?.appDebug;
}

export function getPathBasedStartParam(): string {
    const match = window.location.pathname.match(/\/miniapp\/stranger-chat\/([^/]+)\/?$/);
    if (!match?.[1]) {
        return '';
    }

    return decodeURIComponent(match[1]);
}
