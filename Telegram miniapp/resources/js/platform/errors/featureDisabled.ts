import { ApiError } from '@/platform/api/client';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';

export const FEATURE_DISABLED_TOAST_MESSAGE =
    'این قابلیت فعلاً غیرفعال است و تا دقایقی یا چند ساعت دیگر دوباره فعال می‌شود.';

function envelopeCode(data: unknown): string | null {
    if (!data || typeof data !== 'object') {
        return null;
    }

    const code = (data as Record<string, unknown>).code;
    return typeof code === 'string' ? code : null;
}

export function isFeatureDisabledError(err: unknown): err is ApiError {
    return err instanceof ApiError
        && err.status === 503
        && envelopeCode(err.data) === 'feature.disabled';
}

/**
 * The single entry point for a feature-disabled (503) response: show the fixed
 * warning toast. Wired globally into the API client so every gated action is
 * covered without each controller having to special-case it.
 */
export function handleFeatureDisabled(err: unknown): void {
    if (!isFeatureDisabledError(err)) {
        return;
    }

    useStrangerStore.setState({ featureDisabledShownAt: Date.now() });
    useStrangerStore.getState().showToast(FEATURE_DISABLED_TOAST_MESSAGE, 'warning');
}
