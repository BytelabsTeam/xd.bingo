import { resolveCoreAssetUrl } from '@/platform/api/coreMappers';
import type { ChatInboxItem, ChatPartner } from '../types';
import { loadPartnerMeta } from './cache';

/** Rewrite Core avatar URLs onto the MiniApp-facing Core origin when needed. */
export function normalizePartnerAvatarUrl(url?: string | null): string | null | undefined {
    if (url == null || url === '') {
        return url;
    }
    return resolveCoreAssetUrl(url) ?? url;
}

export function normalizeChatPartner(partner?: ChatPartner | null): ChatPartner | null | undefined {
    if (!partner) {
        return partner;
    }
    const avatar_url = normalizePartnerAvatarUrl(partner.avatar_url);
    if (avatar_url === partner.avatar_url) {
        return partner;
    }
    return { ...partner, avatar_url: avatar_url ?? null };
}

/**
 * Prefer incoming partner fields, but keep a previously known avatar/gender when
 * the server/WS payload omits them (null/undefined). Also fill from partner_meta.
 */
export function mergeChatPartners(
    previous?: ChatPartner | null,
    incoming?: ChatPartner | null,
): ChatPartner | null | undefined {
    if (!incoming) {
        return previous ?? incoming;
    }

    const normalizedIncoming = normalizeChatPartner(incoming) ?? incoming;
    const meta = normalizedIncoming.id ? loadPartnerMeta(normalizedIncoming.id) : null;

    return {
        ...previous,
        ...normalizedIncoming,
        avatar_url:
            normalizePartnerAvatarUrl(normalizedIncoming.avatar_url)
            ?? previous?.avatar_url
            ?? meta?.avatar_url
            ?? null,
        gender: normalizedIncoming.gender ?? previous?.gender ?? meta?.gender ?? null,
    };
}

export function mergeInboxPartnerFields(
    previous: ChatInboxItem | undefined,
    incoming: ChatInboxItem,
): ChatInboxItem {
    return {
        ...(previous ?? {}),
        ...incoming,
        partner:
            mergeChatPartners(previous?.partner, incoming.partner)
            ?? incoming.partner
            ?? previous?.partner,
    };
}
