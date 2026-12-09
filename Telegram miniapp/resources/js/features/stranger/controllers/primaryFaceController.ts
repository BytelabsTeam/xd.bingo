import { closePrimaryFaceRequiredModal } from '@/features/stranger/helpers/primaryFace';
import { useStrangerStore } from '../state/strangerStore';
import { openEditProfile } from './editProfileController';

export function maybeShowPrimaryFaceRequiredModal(options: { skipIfEdit?: boolean } = {}): void {
    const store = useStrangerStore.getState();
    if (store.primaryFaceReady) {
        return;
    }
    if (store.cachedProfile?.onboarding_completed === false) {
        return;
    }
    if (options.skipIfEdit) {
        return;
    }
    store.setPrimaryFaceRequiredOpen(true);
}

export function openPrimaryFaceEdit(): void {
    closePrimaryFaceRequiredModal();
    openEditProfile().catch((err) => {
        useStrangerStore.getState().showToast(
            err instanceof Error ? err.message : 'خطا در باز کردن ویرایش',
            'error',
        );
    });
}
