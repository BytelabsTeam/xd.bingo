import { getDefaultAvatarUrl, getDeletedAvatarUrl } from '@/features/stranger/helpers';
import type { ChatPartner } from '../types';
import { loadPartnerMeta } from './cache';
import { normalizePartnerAvatarUrl } from './partnerMerge';

/**
 * Resolve a chat partner's avatar: their own photo if present, otherwise the
 * gender-based boy/girl default (never the broken/empty generic). Prefer
 * partner.avatar_url from Core chat payloads; fall back to cached profile meta
 * learned when the thread was opened or enriched.
 *
 * Deleted accounts always get the ghost placeholder — never a stale photo.
 * Status check is inlined (not via partnerDeleted helpers) so this module stays
 * free of strangerStore and can be unit-tested in Vitest's node environment.
 */
export function resolvePartnerAvatar(partner?: ChatPartner | null): string {
    if (partner?.account_status === 'Deleted') {
        return getDeletedAvatarUrl();
    }

    const meta = partner?.id ? loadPartnerMeta(partner.id) : null;
    const photo =
        normalizePartnerAvatarUrl(partner?.avatar_url)
        || normalizePartnerAvatarUrl(meta?.avatar_url)
        || partner?.avatar_url
        || meta?.avatar_url;
    if (photo) {
        return photo;
    }
    return getDefaultAvatarUrl(partner?.gender || meta?.gender || undefined);
}
