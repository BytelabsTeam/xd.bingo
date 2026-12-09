import { apiGet, apiPatch, apiPost } from '@/platform/api/client';
import { setRandomSearchIncompleteAck } from '@/platform/api/coreMappers';
import { RANDOM_SEARCH_ACK_URL } from '@/platform/api/endpoints';
import { resolveTelegramWebApp } from '@/platform/telegram/mockTelegramWebApp';
import { refreshBootstrapState } from './bootstrapController';
import { requirePrimaryFaceReady } from '@/features/stranger/helpers/primaryFace';
import { useStrangerStore } from '../state/strangerStore';
import { openEditProfile } from './editProfileController';
import { showScreen } from './navigationController';

function closeMiniApp(): void {
    resolveTelegramWebApp().close();
}

/** Best-effort hydrate of queue notice — no longer embedded in slim bootstrap. */
export async function hydrateRandomMatchQueueStatus(): Promise<void> {
    try {
        const raw = await apiGet<{ state?: string }>('/random-match/status');
        const inQueue = String(raw.state ?? 'none').toLowerCase() === 'searching';
        useStrangerStore.getState().setInQueue(inQueue);
    } catch {
        // Keep prior inQueue / empty notice.
    }
}

async function openRandomSearchModeModal(): Promise<void> {
    useStrangerStore.getState().setRandomSearchModeOpen(true);
}

function shouldAskRandomSearchProfileConfirm(): boolean {
    const store = useStrangerStore.getState();
    store.syncProfileCompleteFromCache();

    if (store.profileComplete) {
        return false;
    }
    if (store.randomSearchIncompleteProfileAck) {
        return false;
    }
    return true;
}

export async function beginRandomSearchEntryFlow(): Promise<void> {
    try {
        await refreshBootstrapState();
    } catch {
        // keep going with cached bootstrap if refresh fails
    }

    await hydrateRandomMatchQueueStatus();

    const store = useStrangerStore.getState();

    if (store.hasActiveChat) {
        store.showToast('وقتی چت فعال دارید، جستجوی سرنوشت در دسترس نیست.', 'info');
        return;
    }

    if (store.inQueue) {
        store.showToast('شما الان در صف جستجو هستید.', 'info');
        return;
    }

    if (!store.cachedProfile?.has_gender_selected) {
        store.setPendingRandomSearchAfterGender(true);
        store.openGenderModal('بگو ببینم پسری یا دختری؟');
        return;
    }

    if (!requirePrimaryFaceReady()) {
        return;
    }

    if (shouldAskRandomSearchProfileConfirm()) {
        store.setRandomSearchConfirmOpen(true);
        return;
    }

    await openRandomSearchModeModal();
}

export async function afterRandomSearchGenderSaved(): Promise<void> {
    const store = useStrangerStore.getState();
    store.setPendingRandomSearchAfterGender(false);
    store.closeGenderModal();

    if (!requirePrimaryFaceReady()) {
        return;
    }

    if (shouldAskRandomSearchProfileConfirm()) {
        store.setRandomSearchConfirmOpen(true);
        return;
    }

    await openRandomSearchModeModal();
}

export async function confirmRandomSearchWithCurrentProfile(): Promise<void> {
    const store = useStrangerStore.getState();
    store.setRandomSearchConfirmOpen(false);

    try {
        await apiPatch(RANDOM_SEARCH_ACK_URL);
        setRandomSearchIncompleteAck(true);
        store.setRandomSearchIncompleteProfileAck(true);
    } catch (err) {
        store.showToast(err instanceof Error ? err.message : 'خطا', 'error');
        return;
    }

    await openRandomSearchModeModal();
}

export async function executeRandomSearchJoin(verifiedOnly: boolean): Promise<void> {
    const store = useStrangerStore.getState();
    if (store.randomSearchLoading) {
        return;
    }
    if (!requirePrimaryFaceReady()) {
        store.setRandomSearchModeOpen(false);
        return;
    }

    store.setRandomSearchLoading(true);
    store.setRandomSearchModeOpen(false);

    try {
        const body: Record<string, unknown> = {
            match_preference: 'Anyone',
        };

        if (verifiedOnly) {
            const profile = store.cachedProfile;
            const provinceId = Number(profile?.province?.id ?? 0);
            const cityId = Number(profile?.city?.id ?? 0);
            if (provinceId > 0) {
                body.filter_province_id = provinceId;
            }
            if (cityId > 0) {
                body.filter_city_id = cityId;
            }
        }

        const data = await apiPost<{
            matched?: boolean;
            state?: string;
            session?: unknown;
            close_miniapp?: boolean;
            total_charged?: number;
        }>('/random-match/join', body);

        const state = String(data.state ?? '').toLowerCase();
        const matched = Boolean(data.matched) || state === 'matched' || Boolean(data.session);
        const inQueue = matched || state === 'searching';
        const closeMiniapp = data.close_miniapp ?? inQueue;

        if (closeMiniapp) {
            closeMiniApp();
            return;
        }

        const charged = Number(data.total_charged || 0);
        if (matched) {
            store.showToast('هم‌صحبت پیدا شد! به بات بروید.', 'success');
        } else if (charged > 0) {
            store.showToast('وارد صف شدید.', 'success');
        } else {
            store.showToast('وارد صف شدید. منتظر هم‌صحبت باشید.', 'info');
        }

        showScreen('users');
    } catch (err) {
        store.showToast(err instanceof Error ? err.message : 'خطا در جستجوی سرنوشت', 'error');
    } finally {
        store.setRandomSearchLoading(false);
    }
}

export function openRandomSearchEditProfile(): void {
    const store = useStrangerStore.getState();
    store.setRandomSearchConfirmOpen(false);
    openEditProfile().catch((err) => {
        store.showToast(err instanceof Error ? err.message : 'خطا در باز کردن ویرایش', 'error');
    });
}

export function openIncompleteProfileEdit(): void {
    const store = useStrangerStore.getState();
    store.setIncompleteProfileOpen(false);
    openEditProfile().catch((err) => {
        store.showToast(err instanceof Error ? err.message : 'خطا در باز کردن ویرایش', 'error');
    });
}

export async function cancelQueueSearch(): Promise<void> {
    const store = useStrangerStore.getState();
    await apiPost('/random-match/leave');
    store.showToast('جستجو لغو شد.', 'info');
    await refreshBootstrapState();
}
