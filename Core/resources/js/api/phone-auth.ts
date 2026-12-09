import { api } from '@/lib/api-client';
import type { AccountLoginResponse } from '@/types/api';

export interface PhoneSendCodeResponse {
    expires_at: string;
    retry_after_seconds: number;
    debug_code?: string;
    /** When true with debug_code: client should verify immediately (admin + OTP mock). */
    auto_verify?: boolean;
}

export interface PhoneVerifyNewUserResponse {
    is_new_user: true;
    registration_token: string;
}

export type PhoneVerifyCodeResponse = AccountLoginResponse | PhoneVerifyNewUserResponse;

export function isNewUserVerifyResponse(
    response: PhoneVerifyCodeResponse,
): response is PhoneVerifyNewUserResponse {
    return 'is_new_user' in response && response.is_new_user === true;
}

export const phoneAuthApi = {
    sendCode: (phone: string) =>
        api.post<PhoneSendCodeResponse>('/auth/phone/send-code', { phone }),

    verifyCode: (phone: string, code: string) =>
        api.post<PhoneVerifyCodeResponse>('/auth/phone/verify-code', { phone, code }),

    register: (
        registrationToken: string,
        displayName: string,
        gender: 'Male' | 'Female',
        birthDate: string,
        referralCode?: string,
    ) =>
        api.post<AccountLoginResponse>('/auth/phone/register', {
            registration_token: registrationToken,
            display_name: displayName,
            gender,
            birth_date: birthDate,
            ...(referralCode ? { referral_code: referralCode } : {}),
        }),
};
