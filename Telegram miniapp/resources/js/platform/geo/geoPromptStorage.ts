/** Local flags for the optional geo permission gate (per Telegram user). */

function skipKey(telegramUserId: string): string {
    return `geo_prompt_skipped:${telegramUserId}`;
}

function syncedKey(telegramUserId: string): string {
    return `geo_synced:${telegramUserId}`;
}

export function hasSkippedGeoPrompt(telegramUserId: string): boolean {
    if (!telegramUserId) {
        return false;
    }
    try {
        return localStorage.getItem(skipKey(telegramUserId)) === '1';
    } catch {
        return false;
    }
}

export function markGeoPromptSkipped(telegramUserId: string): void {
    if (!telegramUserId) {
        return;
    }
    try {
        localStorage.setItem(skipKey(telegramUserId), '1');
    } catch {
        // ignore quota / private mode
    }
}

export function hasSyncedGeo(telegramUserId: string): boolean {
    if (!telegramUserId) {
        return false;
    }
    try {
        return localStorage.getItem(syncedKey(telegramUserId)) === '1';
    } catch {
        return false;
    }
}

export function markGeoSynced(telegramUserId: string): void {
    if (!telegramUserId) {
        return;
    }
    try {
        localStorage.setItem(syncedKey(telegramUserId), '1');
    } catch {
        // ignore
    }
}

export function clearGeoSynced(telegramUserId: string): void {
    if (!telegramUserId) {
        return;
    }
    try {
        localStorage.removeItem(syncedKey(telegramUserId));
    } catch {
        // ignore
    }
}
