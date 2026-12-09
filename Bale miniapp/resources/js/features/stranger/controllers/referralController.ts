import { apiGet, apiPost } from '@/platform/api/client';
import { REFERRAL_PREPARE_SHARE_URL } from '@/platform/api/endpoints';
import {
    mapReferralHubPreview,
    mapReferralRewards,
} from '@/platform/api/coreMappers';
import type {
    ReferralCode,
    ReferralInvite,
    ReferralNextMilestone,
    ReferralRewardsSummary,
} from '@/platform/api/types';
import { resolveTelegramWebApp } from '@/platform/telegram/mockTelegramWebApp';
import {
    localizeReferralMilestoneCtaKey,
    referralQualifiedProgressToast,
} from '../helpers/referralMilestoneProgress';
import { useStrangerStore } from '../state/strangerStore';
import { showScreen } from './navigationController';
import { refreshPlanMe } from './plansController';
import {
    isReferralStartParam,
    normalizeReferralCodePayload,
    parseReferralStartParam,
    resolveReferralShareUrl,
} from '../helpers/referralHelpers';

interface ReferralInvitesResponse {
    items?: ReferralInvite[];
    data?: ReferralInvite[];
}

interface PreparedReferralShare {
    id: string;
    expiration_date?: number | null;
    share_url?: string;
}

type ShareMessageOutcome = 'sent' | 'cancelled';

async function copyText(text: string): Promise<boolean> {
    if (!text) {
        return false;
    }

    try {
        await navigator.clipboard.writeText(text);
        return true;
    } catch {
        return false;
    }
}

function mapShareMessageFailure(error: string | undefined): Error {
    switch (error) {
        case 'UNSUPPORTED':
            return new Error('نسخه تلگرام شما از ارسال دعوت پشتیبانی نمی‌کند. تلگرام را به‌روزرسانی کنید.');
        case 'MESSAGE_EXPIRED':
            return new Error('پیام دعوت منقضی شد. دوباره تلاش کنید.');
        case 'MESSAGE_SEND_FAILED':
            return new Error('ارسال پیام دعوت ناموفق بود. دوباره تلاش کنید.');
        case 'UNKNOWN_ERROR':
            return new Error('ارسال دعوت ناموفق بود. دوباره تلاش کنید.');
        default:
            return new Error('ارسال دعوت ناموفق بود.');
    }
}

/**
 * Opens Telegram's native prepared-message sheet (preview + Share → chat picker).
 * @see https://core.telegram.org/bots/webapps#initializing-mini-apps
 */
function shareMessageViaTelegram(msgId: string): Promise<ShareMessageOutcome> {
    const webApp = resolveTelegramWebApp();
    const shareMessage = webApp.shareMessage;

    if (typeof shareMessage !== 'function') {
        throw new Error('ارسال دعوت از این کلاینت پشتیبانی نمی‌شود. لینک دعوت را کپی کنید.');
    }

    if (typeof webApp.isVersionAtLeast === 'function' && !webApp.isVersionAtLeast('8.0')) {
        throw new Error('نسخه تلگرام شما قدیمی است. لطفاً تلگرام را به‌روزرسانی کنید.');
    }

    return new Promise((resolve, reject) => {
        let settled = false;
        let declineTimer: ReturnType<typeof setTimeout> | null = null;

        const cleanup = (): void => {
            if (declineTimer !== null) {
                clearTimeout(declineTimer);
                declineTimer = null;
            }
            webApp.offEvent?.('shareMessageSent', onSent);
            webApp.offEvent?.('shareMessageFailed', onFailed);
        };

        const finish = (fn: () => void): void => {
            if (settled) {
                return;
            }
            settled = true;
            cleanup();
            fn();
        };

        const onSent = (): void => {
            finish(() => resolve('sent'));
        };

        const onFailed = (payload?: unknown): void => {
            const error =
                payload && typeof payload === 'object' && 'error' in payload
                    ? String((payload as { error?: unknown }).error ?? '')
                    : '';

            if (error === 'USER_DECLINED') {
                finish(() => resolve('cancelled'));
                return;
            }

            finish(() => reject(mapShareMessageFailure(error || undefined)));
        };

        try {
            webApp.onEvent?.('shareMessageSent', onSent);
            webApp.onEvent?.('shareMessageFailed', onFailed);
            // telegram-web-app.js calls callback(false) *before* emitting shareMessageFailed.
            // Ignore false here and let the event (or a short timeout) decide.
            shareMessage(msgId, (sent) => {
                if (sent) {
                    finish(() => resolve('sent'));
                    return;
                }
                declineTimer = setTimeout(() => {
                    finish(() => resolve('cancelled'));
                }, 50);
            });
        } catch (err) {
            finish(() => {
                const message = err instanceof Error ? err.message : '';
                if (message.includes('Unsupported') || message.includes('WebAppMethodUnsupported')) {
                    reject(
                        new Error(
                            'نسخه تلگرام شما از ارسال دعوت پشتیبانی نمی‌کند. تلگرام را به‌روزرسانی کنید.',
                        ),
                    );
                    return;
                }
                reject(err instanceof Error ? err : new Error('ارسال دعوت ناموفق بود.'));
            });
        }
    });
}

export async function tryGraceApplyFromStartParam(startParam: string): Promise<void> {
    const code = parseReferralStartParam(startParam);
    if (!code) {
        return;
    }

    try {
        await apiPost('/referral/apply', { referral_code: code });
    } catch {
        // Grace apply is best-effort; core rejects invalid or already-applied codes.
    }
}

export async function loadReferralHubPreview(): Promise<void> {
    const store = useStrangerStore.getState();

    if (store.referralHubPreviewLoading) {
        return;
    }

    store.setReferralHubPreviewLoading(true);

    try {
        const [code, summaryRaw] = await Promise.all([
            apiGet<ReferralCode>('/referral/code'),
            apiGet<Record<string, unknown>>('/referral/rewards-summary'),
        ]);
        const summary = mapReferralRewards(summaryRaw);
        store.setReferralHubPreview(mapReferralHubPreview(normalizeReferralCodePayload(code), summary));
    } catch {
        // Hub teaser is optional; keep the menu row usable without preview data.
    } finally {
        store.setReferralHubPreviewLoading(false);
    }
}

async function loadReferralScreenData(): Promise<void> {
    const store = useStrangerStore.getState();
    store.setReferralLoading(true);

    try {
        const [code, invitesRes, summaryRaw] = await Promise.all([
            apiGet<ReferralCode>('/referral/code'),
            apiGet<ReferralInvitesResponse>('/referral/invites'),
            apiGet<Record<string, unknown>>('/referral/rewards-summary'),
        ]);

        const summary = mapReferralRewards(summaryRaw);
        const normalized = normalizeReferralCodePayload(code);
        store.setReferralCode(normalized);
        store.setReferralInvites(invitesRes.items || invitesRes.data || []);
        store.setReferralSummary(summary);
        store.setReferralHubPreview(mapReferralHubPreview(normalized, summary));
    } catch (err) {
        store.showToast(err instanceof Error ? err.message : 'خطا در بارگذاری دعوت', 'error');
    } finally {
        store.setReferralLoading(false);
    }
}

/** Refresh rewards summary (and invites when on referral screen) without full-screen loading. */
export async function refreshReferralRewardsSummary(options?: {
    includeInvites?: boolean;
}): Promise<void> {
    const store = useStrangerStore.getState();
    const includeInvites =
        options?.includeInvites ?? store.currentScreen === 'referral';

    try {
        const summaryRaw = await apiGet<Record<string, unknown>>('/referral/rewards-summary');
        const summary = mapReferralRewards(summaryRaw);
        store.setReferralSummary(summary);

        let codeBase = store.referralCode;
        if (!codeBase) {
            const code = await apiGet<ReferralCode>('/referral/code');
            codeBase = normalizeReferralCodePayload(code);
            store.setReferralCode(codeBase);
        }
        store.setReferralHubPreview(mapReferralHubPreview(codeBase, summary));

        if (includeInvites) {
            const invitesRes = await apiGet<ReferralInvitesResponse>('/referral/invites');
            store.setReferralInvites(invitesRes.items || invitesRes.data || []);
        }
    } catch {
        // Best-effort realtime refresh; keep last known summary.
    }
}

function mapMilestoneKey(raw: unknown): ReferralNextMilestone['milestone_key'] {
    const key = String(raw ?? '').toLowerCase();
    if (key === 'plus' || key === 'ultra' || key === 'pro') {
        return key;
    }
    return 'pro';
}

function mapNextMilestoneFromPayload(
    raw: unknown,
): ReferralNextMilestone | null {
    if (!raw || typeof raw !== 'object') {
        return null;
    }
    const row = raw as Record<string, unknown>;
    const milestoneKey = mapMilestoneKey(row.milestone_key ?? row.plan_code);
    return {
        milestone_key: milestoneKey,
        plan_code: mapMilestoneKey(row.plan_code ?? milestoneKey),
        threshold: Math.max(0, Number(row.threshold ?? 0) || 0),
        remaining: Math.max(0, Number(row.remaining ?? 0) || 0),
    };
}

/** Contract 10.0.0 — progress only (no plan grant). */
export async function handleReferralQualifiedNotification(
    payload: Record<string, unknown>,
): Promise<void> {
    const store = useStrangerStore.getState();
    const qualifiedCount = Math.max(0, Number(payload.qualified_count ?? 0) || 0);
    const nextMilestone = mapNextMilestoneFromPayload(payload.next_milestone);
    store.showToast(referralQualifiedProgressToast(qualifiedCount, nextMilestone), 'success');
    await refreshReferralRewardsSummary();
}

/** Contract 10.0.0 — plan activated; refresh plans + summary. */
export async function handleReferralMilestoneReachedNotification(
    payload: Record<string, unknown>,
): Promise<void> {
    const store = useStrangerStore.getState();
    const ctaKey = typeof payload.cta_key === 'string' ? payload.cta_key : null;
    store.showToast(localizeReferralMilestoneCtaKey(ctaKey), 'success');
    await Promise.all([refreshPlanMe(), refreshReferralRewardsSummary()]);
}

export async function openReferral(): Promise<void> {
    const store = useStrangerStore.getState();
    store.resetReferralScreen();
    showScreen('referral');
    await loadReferralScreenData();
}

export async function applyReferralCode(code: string): Promise<boolean> {
    const store = useStrangerStore.getState();
    const trimmed = code.trim().toUpperCase();

    if (!trimmed) {
        store.showToast('کد دعوت را وارد کنید.', 'warning');
        return false;
    }

    store.setReferralApplying(true);

    try {
        const data = await apiPost<ReferralCode>('/referral/apply', { referral_code: trimmed });
        store.setReferralCode(normalizeReferralCodePayload(data));
        store.showToast('کد دعوت با موفقیت ثبت شد.', 'success');
        await loadReferralScreenData();
        return true;
    } catch (err) {
        store.showToast(err instanceof Error ? err.message : 'ثبت کد دعوت ناموفق بود.', 'error');
        return false;
    } finally {
        store.setReferralApplying(false);
    }
}

/**
 * Share invite via Telegram WebApp.shareMessage (Bot API 8.0+).
 * Backend prepares a PreparedInlineMessage; the client opens Telegram's
 * native preview modal (message + Share → pick a chat). Never copies to clipboard.
 */
export async function shareReferral(): Promise<void> {
    const store = useStrangerStore.getState();
    const code = store.referralCode;

    if (!code?.referral_code) {
        store.showToast('کد دعوت در دسترس نیست.', 'error');
        return;
    }

    const shareUrl = resolveReferralShareUrl(code.share_urls, code.share_url, code.referral_code);
    if (!shareUrl) {
        store.showToast('لینک دعوت در دسترس نیست.', 'error');
        return;
    }

    const webApp = resolveTelegramWebApp();
    if (typeof webApp.shareMessage !== 'function') {
        if (await copyText(shareUrl)) {
            store.showToast('لینک دعوت کپی شد.', 'success');
        } else {
            store.showToast('لینک دعوت در دسترس است؛ کپی پشتیبانی نشد.', 'error');
        }
        return;
    }

    try {
        // Pass link from client (already loaded via WS RPC) — platform must not
        // re-fetch Core member HTTP (retired in contract 5.0.0). Same pattern as ads.
        const prepared = await apiPost<PreparedReferralShare>(REFERRAL_PREPARE_SHARE_URL, {
            share_url: shareUrl,
            referral_code: code.referral_code,
        });
        const msgId = String(prepared?.id ?? '').trim();
        if (!msgId) {
            throw new Error('شناسه پیام دعوت دریافت نشد.');
        }

        const outcome = await shareMessageViaTelegram(msgId);
        if (outcome === 'sent') {
            store.showToast('دعوت ارسال شد.', 'success');
        }
    } catch (err) {
        store.showToast(
            err instanceof Error ? err.message : 'ارسال دعوت ناموفق بود.',
            'error',
        );
    }
}

export async function copyReferralCode(): Promise<void> {
    const store = useStrangerStore.getState();
    const code = store.referralCode?.referral_code;

    if (!code) {
        return;
    }

    if (await copyText(code)) {
        store.showToast('کد دعوت کپی شد.', 'success');
    } else {
        store.showToast('کپی ناموفق بود.', 'error');
    }
}

export async function copyReferralLink(): Promise<void> {
    const store = useStrangerStore.getState();
    const code = store.referralCode;

    if (!code) {
        return;
    }

    const shareUrl = resolveReferralShareUrl(code.share_urls, code.share_url, code.referral_code);

    if (!shareUrl) {
        store.showToast('لینک دعوت در دسترس نیست.', 'warning');
        return;
    }

    if (await copyText(shareUrl)) {
        store.showToast('لینک دعوت کپی شد.', 'success');
    } else {
        store.showToast('کپی ناموفق بود.', 'error');
    }
}

export { parseReferralStartParam, isReferralStartParam };

export type { ReferralRewardsSummary };
