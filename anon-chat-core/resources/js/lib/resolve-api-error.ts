import type { TFunction } from 'i18next';
import { ApiError, ValidationApiError } from '@/lib/api-client';

type ApiErrorPayload = {
    code?: string;
    params?: Record<string, string | number | boolean | null | undefined>;
};

export type ResolveApiErrorOptions = Record<string, unknown>;

function firstValidationError(err: ValidationApiError): string {
    const first = Object.values(err.details.errors ?? {}).flat()[0];
    return first ?? err.message;
}

function translateByCode(
    t: TFunction,
    code: string,
    params?: ApiErrorPayload['params'],
): string | null {
    if (code === 'feature.disabled' && params?.feature) {
        const featureKey = `errors.feature.disabled.${String(params.feature)}`;
        const featureSpecific = t(featureKey, { defaultValue: '' });
        if (featureSpecific) {
            return featureSpecific;
        }
    }

    const key = `errors.${code}`;
    const translated = t(key, { ...params, defaultValue: '' });
    return translated || null;
}

export function resolveApiErrorMessage(
    err: unknown,
    t: TFunction,
    _options: ResolveApiErrorOptions = {},
): string {
    if (err instanceof ValidationApiError) {
        const payload = err.details as ApiErrorPayload | undefined;
        if (payload?.code) {
            const translated = translateByCode(t, payload.code, payload.params);
            if (translated) {
                return translated;
            }
        }

        return firstValidationError(err);
    }

    if (err instanceof ApiError) {
        const payload = err.data as ApiErrorPayload | undefined;
        const code = payload?.code;
        if (code) {
            const translated = translateByCode(t, code, payload?.params);
            if (translated) {
                return translated;
            }
        }

        return err.message;
    }

    return t('common.error');
}
