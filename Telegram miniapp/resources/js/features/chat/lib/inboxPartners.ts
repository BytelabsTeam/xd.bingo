import { loadPartnerMeta, savePartnerMeta } from '@/features/chat/lib/cache';
import { mergeChatPartners, normalizeChatPartner } from '@/features/chat/lib/partnerMerge';
import type { ChatInboxItem } from '@/features/chat/types';
import { apiGet } from '@/platform/api/client';
import { dedupeProfileFetch } from '@/platform/lib/profileViewCache';
import { mapCoreProfile } from '@/platform/api/coreMappers';

function partnerNeedsEnrichment(partnerId: number, partner?: ChatInboxItem['partner']): boolean {
    if (partnerId <= 0) {
        return false;
    }

    if (partner?.avatar_url) {
        return false;
    }

    const meta = loadPartnerMeta(partnerId);
    return !meta?.avatar_url;
}

/** Overlay cached partner_meta + normalize Core avatar URLs onto inbox rows. */
function applyCachedPartnerMeta(items: ChatInboxItem[]): ChatInboxItem[] {
    return items.map((row) => {
        if (!row.partner) {
            return row;
        }
        return {
            ...row,
            partner: mergeChatPartners(undefined, row.partner) ?? normalizeChatPartner(row.partner) ?? row.partner,
        };
    });
}

/** Enrich inbox partners via GET /profile/{id} (best-effort) when avatar_url is still missing. */
export async function enrichInboxPartners(items: ChatInboxItem[]): Promise<ChatInboxItem[]> {
    const withMeta = applyCachedPartnerMeta(items);

    const missingIds = [
        ...new Set(
            withMeta
                .filter((row) => {
                    const id = Number(row.partner?.id ?? 0);
                    return id > 0 && partnerNeedsEnrichment(id, row.partner);
                })
                .map((row) => Number(row.partner!.id)),
        ),
    ];

    if (missingIds.length === 0) {
        return withMeta;
    }

    const profiles = await Promise.all(
        missingIds.map(async (id) => {
            try {
                const profile = await dedupeProfileFetch(id, async () => {
                    const raw = await apiGet<Record<string, unknown>>(`/profile/${id}`);
                    return mapCoreProfile(raw, id);
                });
                return [id, profile] as const;
            } catch {
                return [id, null] as const;
            }
        }),
    );

    const byId = new Map(profiles.filter(([, profile]) => profile).map(([id, profile]) => [id, profile!]));

    if (byId.size === 0) {
        return withMeta;
    }

    return withMeta.map((row) => {
        const partnerId = Number(row.partner?.id ?? 0);
        const profile = byId.get(partnerId);
        if (!profile || !row.partner) {
            return row;
        }

        savePartnerMeta(partnerId, {
            gender: profile.gender ?? null,
            avatar_url: profile.avatar_url ?? null,
        });

        return {
            ...row,
            partner: {
                ...row.partner,
                gender: profile.gender ?? row.partner.gender,
                avatar_url: profile.avatar_url ?? row.partner.avatar_url,
                display_name: row.partner.display_name || profile.display_name,
            },
        };
    });
}
