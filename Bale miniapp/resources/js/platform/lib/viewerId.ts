import { TOKEN_USER_KEY } from '@/platform/api/endpoints';

/**
 * Telegram external user id for client-side cache scoping.
 * Prefer the id bound to the current API token; fall back to WebApp initData.
 * Never falls back to Core member id (different ID space).
 *
 * Intentionally avoids importing initData/mock helpers to prevent circular deps
 * with chat/stranger stores that read this for cache keys.
 */
export function getTelegramViewerId(): string {
    try {
        const fromToken = localStorage.getItem(TOKEN_USER_KEY)
            || sessionStorage.getItem(TOKEN_USER_KEY);
        if (fromToken) {
            return fromToken;
        }
    } catch {
        // ignore
    }

    try {
        const initData = window.Bale?.WebApp?.initData ?? window.Telegram?.WebApp?.initData ?? '';
        if (!initData) {
            return '';
        }
        const params = new URLSearchParams(initData);
        const userJson = params.get('user');
        if (!userJson) {
            return '';
        }
        const user = JSON.parse(userJson) as { id?: number | string };
        if (user?.id === undefined || user.id === null) {
            return '';
        }
        return String(user.id);
    } catch {
        return '';
    }
}
