import { apiRequest } from '@/platform/api/client';
import { invalidateOwnProfileView, putProfileViewCache } from '@/platform/lib/profileViewCache';
import { useStrangerStore } from '../state/strangerStore';

export interface DiscoveryBoostResult {
    boost_expires_at: string;
    duration_hours: number;
}

export function isBoostActive(expiresAt?: string | null): boolean {
    if (!expiresAt) {
        return false;
    }
    const ms = Date.parse(expiresAt);
    return Number.isFinite(ms) && ms > Date.now();
}

/** Live countdown label from remaining milliseconds (HH:MM:SS or MM:SS). */
export function formatBoostRemaining(ms: number): string {
    const totalSec = Math.max(0, Math.floor(ms / 1000));
    const hours = Math.floor(totalSec / 3600);
    const minutes = Math.floor((totalSec % 3600) / 60);
    const seconds = totalSec % 60;
    const pad = (n: number) => String(n).padStart(2, '0');
    if (hours > 0) {
        return `${pad(hours)}:${pad(minutes)}:${pad(seconds)}`;
    }
    return `${pad(minutes)}:${pad(seconds)}`;
}

/** Activate or extend Discovery Boost. Plan gate is handled globally. */
export async function activateDiscoveryBoost(): Promise<DiscoveryBoostResult> {
    const store = useStrangerStore.getState();
    const raw = await apiRequest<Record<string, unknown>>('/discovery/boost', {
        method: 'POST',
    });

    const result: DiscoveryBoostResult = {
        boost_expires_at: String(raw.boost_expires_at ?? ''),
        duration_hours: Math.max(0, Number(raw.duration_hours ?? 0)),
    };
    const profile = store.cachedProfile;
    if (profile) {
        const next = {
            ...profile,
            boost_expires_at: result.boost_expires_at || null,
        };
        store.setCachedProfile(next);
        if (next.user_id) {
            invalidateOwnProfileView(next.user_id);
            putProfileViewCache(next.user_id, next);
        }
    }

    store.triggerBoostEffect();
    store.showToast('بوست فعال شد', 'success');

    return result;
}
