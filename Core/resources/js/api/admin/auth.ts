import { api } from '@/lib/api-client';

export interface AdminOtpSendResponse {
    expires_at: string;
    retry_after_seconds: number;
    debug_code?: string;
}

export interface AdminOtpVerifyResponse {
    token: string;
    admin: {
        id: number;
        display_name: string | null;
        email: string | null;
    };
}

export const adminAuthApi = {
    sendOtp: (externalUserId: string, platform = 'Telegram') =>
        api.post<AdminOtpSendResponse>('/admin/auth/otp/send', {
            external_user_id: externalUserId,
            platform,
        }),

    verifyOtp: (externalUserId: string, code: string, platform = 'Telegram') =>
        api.post<AdminOtpVerifyResponse>('/admin/auth/otp/verify', {
            external_user_id: externalUserId,
            code,
            platform,
        }),
};
