import { ApiError } from '@/platform/api/client';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';

export const PARTNER_DELETED_MESSAGE =
    'این حساب حذف شده است و امکان ارسال پیام وجود ندارد.';

function envelopeCode(data: unknown): string | null {
    if (!data || typeof data !== 'object') {
        return null;
    }

    const code = (data as Record<string, unknown>).code;
    return typeof code === 'string' ? code : null;
}

export function isPartnerDeletedError(err: unknown): err is ApiError {
    return err instanceof ApiError
        && err.status === 422
        && envelopeCode(err.data) === 'chat.partner_deleted';
}

export function partnerDeletedUserMessage(err: unknown): string {
    if (err instanceof ApiError && err.message.trim()) {
        return err.message;
    }
    return PARTNER_DELETED_MESSAGE;
}

export function handlePartnerDeleted(err: unknown): void {
    if (!isPartnerDeletedError(err)) {
        return;
    }

    useStrangerStore.getState().showToast(partnerDeletedUserMessage(err), 'error');
}

export function isPartnerAccountDeleted(accountStatus: string | null | undefined): boolean {
    return accountStatus === 'Deleted';
}
