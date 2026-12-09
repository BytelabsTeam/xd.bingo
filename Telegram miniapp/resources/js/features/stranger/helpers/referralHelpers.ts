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
 * Build a Telegram Direct Mini App invite link.
 * Format: https://t.me/<bot>/<app>?startapp=ref_<CODE>
 */
export function buildTelegramMiniAppReferralUrl(code: string): string {
    const normalized = code.trim().toUpperCase();
    if (!normalized || !CODE_PATTERN.test(normalized) || normalized.length > MAX_CODE_LENGTH) {
        return '';
    }

    const bot = window.__MINIAPP_CONFIG__?.telegramBotUsername?.replace(/^@/, '').trim();
    const app = window.__MINIAPP_CONFIG__?.telegramMiniAppShortName?.trim() || 'miniapp';
    if (!bot) {
        return '';
    }

    return `https://t.me/${bot}/${app}?startapp=${referralStartParam(normalized)}`;
}

/**
 * Fix broken Core/admin templates such as:
 * - https://t.me/something/miniapp?startapp=ref_DVRVWVW7  (wrong bot)
 * - t.me/XD_AppBot/miniapp?DVRVWVW7
 * - https://t.me/Bot/miniapp?startapp=DVRVWVW7  (missing ref_)
 *
 * When TELEGRAM_BOT_USERNAME is configured, always rebuild with that bot —
 * Core templates often ship a placeholder username like "something".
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

    // Non-Telegram (e.g. Core web /invite/) — rebuild as Direct Mini App link.
    if (!/(^|\.)t\.me$/i.test(url.hostname)) {
        return configured || '';
    }

    // Prefer the platform-configured bot/app whenever available.
    if (configured) {
        return configured;
    }

    const startParam = referralStartParam(normalizedCode);
    const pathParts = url.pathname.split('/').filter(Boolean);

    if (pathParts.length >= 2) {
        url.search = '';
        url.searchParams.set('startapp', startParam);
        return url.toString();
    }

    if (pathParts.length === 1) {
        url.search = '';
        url.searchParams.set('start', startParam);
        return url.toString();
    }

    return configured || url.toString();
}

export function resolveReferralShareUrl(
    shareUrls: Partial<Record<string, string>> | undefined,
    _shareUrl: string | null | undefined,
    code?: string | null,
): string {
    // Telegram Mini App must never fall back to Core Web /invite/ URLs.
    const raw = shareUrls?.Telegram?.trim() || '';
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
        shareUrls.Telegram = shareUrl;
    }

    return {
        ...code,
        referral_code: referralCode || String(code.referral_code ?? ''),
        share_url: shareUrl || null,
        share_urls: shareUrls,
    };
}
