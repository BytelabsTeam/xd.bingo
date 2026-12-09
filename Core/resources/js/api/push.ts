import { api, apiRequest } from '@/lib/api-client';

export type PushSubscriptionPayload = {
    endpoint: string;
    keys: {
        p256dh: string;
        auth: string;
    };
};

export const pushApi = {
    subscribe: (payload: PushSubscriptionPayload) =>
        api.post<{ status: string }>('/push-subscriptions', payload),

    unsubscribe: (endpoint: string) =>
        apiRequest<void>('/push-subscriptions', {
            method: 'DELETE',
            params: { endpoint },
        }),
};
