import { ApiError, clearAuthToken } from '@/platform/api/client';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';

export const ACCOUNT_DELETED_MESSAGE =
    'حساب شما حذف شده است و دیگر امکان استفاده از برنامه وجود ندارد.';

function envelopeCode(data: unknown): string | null {
    if (!data || typeof data !== 'object') {
        return null;
    }

    const code = (data as Record<string, unknown>).code;
    return typeof code === 'string' ? code : null;
}

export function isAccountDeletedError(err: unknown): err is ApiError {
    return err instanceof ApiError
        && err.status === 403
        && envelopeCode(err.data) === 'account.deleted';
}

export function handleAccountDeleted(err: unknown): void {
    if (!isAccountDeletedError(err)) {
        return;
    }

    clearAuthToken();
    void import('@/platform/lib/sessionReset').then((m) => m.resetClientSessionState());
    useStrangerStore.getState().showToast(ACCOUNT_DELETED_MESSAGE, 'error');
}
