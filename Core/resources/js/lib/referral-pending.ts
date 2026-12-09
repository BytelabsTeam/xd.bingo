const STORAGE_KEY = 'nahsenas_pending_referral_code';

export function setPendingReferralCode(code: string): void {
    const normalized = code.trim().toUpperCase();
    if (!normalized) return;
    localStorage.setItem(STORAGE_KEY, normalized);
}

export function peekPendingReferralCode(): string | null {
    return localStorage.getItem(STORAGE_KEY);
}

export function consumePendingReferralCode(): string | undefined {
    const code = peekPendingReferralCode();
    if (code) {
        localStorage.removeItem(STORAGE_KEY);
    }
    return code ?? undefined;
}

export function clearPendingReferralCode(): void {
    localStorage.removeItem(STORAGE_KEY);
}
