const STORAGE_KEY = 'nahsenas_guest_sender_tokens';

type GuestTokens = Record<string, string>;

function readTokens(): GuestTokens {
    try {
        const raw = localStorage.getItem(STORAGE_KEY);
        return raw ? (JSON.parse(raw) as GuestTokens) : {};
    } catch {
        return {};
    }
}

function writeTokens(tokens: GuestTokens): void {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(tokens));
}

export function storeGuestSenderToken(threadId: number, token: string): void {
    const tokens = readTokens();
    tokens[String(threadId)] = token;
    writeTokens(tokens);
}

export function getGuestSenderToken(threadId: number): string | null {
    return readTokens()[String(threadId)] ?? null;
}

export function storeGuestSenderTokenForSlug(slug: string, token: string): void {
    const tokens = readTokens();
    tokens[`slug:${slug}`] = token;
    writeTokens(tokens);
}

export function getGuestSenderTokenForSlug(slug: string): string | null {
    return readTokens()[`slug:${slug}`] ?? null;
}

export function rememberGuestToken(threadId: number, token: string | null): void {
    if (token) storeGuestSenderToken(threadId, token);
}
