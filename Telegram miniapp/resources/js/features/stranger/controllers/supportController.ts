import { apiPost } from '@/platform/api/client';
import { SUPPORT_CONTACT_URL } from '@/platform/api/endpoints';
import { resolveTelegramWebApp } from '@/platform/telegram/mockTelegramWebApp';
import { useStrangerStore } from '../state/strangerStore';

function closeMiniApp(): void {
    resolveTelegramWebApp().close();
}

/**
 * Hand the user off to the Telegram bot support flow and close the Mini App.
 */
export async function openSupport(): Promise<void> {
    const store = useStrangerStore.getState();

    if (store.supportContactLoading) {
        return;
    }

    store.setSupportContactLoading(true);

    try {
        const data = await apiPost<{
            close_miniapp?: boolean;
            session_id?: number | null;
            support_url?: string | null;
        }>(SUPPORT_CONTACT_URL);

        if (data.close_miniapp) {
            closeMiniApp();
            return;
        }

        store.showToast('نشست پشتیبانی در دسترس نیست.', 'error');
    } catch (err) {
        store.showToast(
            err instanceof Error ? err.message : 'خطا در ارتباط با پشتیبانی',
            'error',
        );
    } finally {
        store.setSupportContactLoading(false);
    }
}
