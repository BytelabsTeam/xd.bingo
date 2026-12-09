import type { ReferralCode } from '@/platform/api/types';

const REF_START_PREFIX = 'ref_';
const MAX_CODE_LENGTH = 16;
const CODE_PATTERN = /^[A-Z0-9]+$/;

export function parseReferralStartParam(startParam: string): string | null {
    if (!startParam || !startParam.startsWith(REF_START_PREFIX)) {
        return null;
    }

    const code = startParam.slice(REF_START_PREFIX.length).trim().toUpperCase();

    if (!code || code.length > MAX_CODE_LENGTH || !CODE_PATTERN.test(code)) {
        return null;
    }

    return code;
}

export function isReferralStartParam(startParam: string): boolean {
    return parseReferralStartParam(startParam) !== null;
}

export function referralStartParam(code: string): string {
    return `${REF_START_PREFIX}${code.trim().toUpperCase()}`;
}

/**
 * Build a Bale Direct Mini App invite link.
 * Format: https://ble.ir/<bot>?startapp=ref_<CODE>
 */
export function buildTelegramMiniAppReferralUrl(code: string): string {
    const normalized = code.trim().toUpperCase();
    if (!normalized || !CODE_PATTERN.test(normalized) || normalized.length > MAX_CODE_LENGTH) {
        return '';
    }

    const bot = window.__MINIAPP_CONFIG__?.telegramBotUsername?.replace(/^@/, '').trim();
    if (!bot) {
        return '';
    }

    return `https://ble.ir/${bot}?startapp=${referralStartParam(normalized)}`;
}

/**
 * Fix broken Core/admin templates. Non-ble.ir hosts (t.me, web /invite/)
 * are rebuilt with the configured Bale bot username.
 */
export function normalizeTelegramReferralShareUrl(raw: string, code: string): string {
    const normalizedCode = code.trim().toUpperCase();
    if (!normalizedCode) {
        return raw.trim();
    }

    const configured = buildTelegramMiniAppReferralUrl(normalizedCode);
    let urlStr = raw.trim();
    if (!urlStr) {
        return configured;
    }

    if (!/^https?:\/\//i.test(urlStr)) {
        urlStr = `https://${urlStr.replace(/^\/\//, '')}`;
    }

    let url: URL;
    try {
        url = new URL(urlStr);
    } catch {
        return configured || raw.trim();
    }

    if (!/(^|\.)ble\.ir$/i.test(url.hostname)) {
        return configured || '';
    }

    if (configured) {
        return configured;
    }

    const startParam = referralStartParam(normalizedCode);
    const pathParts = url.pathname.split('/').filter(Boolean);

    if (pathParts.length >= 1) {
        url.search = '';
        url.searchParams.set('startapp', startParam);
        url.pathname = `/${pathParts[0]}`;
        return url.toString();
    }

    return configured || url.toString();
}

export function resolveReferralShareUrl(
    shareUrls: Partial<Record<string, string>> | undefined,
    _shareUrl: string | null | undefined,
    code?: string | null,
): string {
    const raw = shareUrls?.Bale?.trim() || '';
    const referralCode = code?.trim() || '';

    if (referralCode) {
        if (raw) {
            return normalizeTelegramReferralShareUrl(raw, referralCode);
        }
        return buildTelegramMiniAppReferralUrl(referralCode);
    }

    return raw;
}

/** Normalize Core referral payload so stored share URLs are always shareable. */
export function normalizeReferralCodePayload(code: ReferralCode): ReferralCode {
    const referralCode = String(code.referral_code ?? '').trim().toUpperCase();
    const shareUrl = resolveReferralShareUrl(code.share_urls, code.share_url, referralCode);
    const shareUrls = { ...(code.share_urls ?? {}) };

    if (shareUrl) {
        shareUrls.Bale = shareUrl;
    }

    return {
        ...code,
        referral_code: referralCode || String(code.referral_code ?? ''),
        share_url: shareUrl || null,
        share_urls: shareUrls,
    };
}
