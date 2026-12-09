import { api } from '@/lib/api-client';
import type { VerificationStatusResponse, VerificationSubmitRequest } from '@/types/api';

export const verificationApi = {
    start: () => api.post<VerificationStatusResponse>('/verification/start'),

    submit: (data: VerificationSubmitRequest) =>
        api.post<VerificationStatusResponse>('/verification/submit', data),

    status: () => api.get<VerificationStatusResponse>('/verification/status'),
};
