import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useState,
    type ReactNode,
} from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { accountApi } from '@/api/account';
import {
    isNewUserVerifyResponse,
    phoneAuthApi,
    type PhoneSendCodeResponse,
    type PhoneVerifyCodeResponse,
} from '@/api/phone-auth';
import { clearAuth, getToken, setToken } from '@/lib/auth';
import { setUnauthorizedHandler } from '@/lib/api-client';
import type { Member } from '@/types/api';

interface AuthContextValue {
    member: Member | null;
    isLoading: boolean;
    isAuthenticated: boolean;
    sendPhoneCode: (phone: string) => Promise<PhoneSendCodeResponse>;
    verifyPhoneCode: (phone: string, code: string) => Promise<PhoneVerifyCodeResponse>;
    registerWithPhone: (
        registrationToken: string,
        displayName: string,
        gender: 'Male' | 'Female',
        birthDate: string,
        referralCode?: string,
    ) => Promise<Member>;
    completeSession: (token: string, member: Member) => Promise<Member>;
    logout: () => Promise<void>;
    refreshMember: () => Promise<Member | undefined>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

async function establishSession(token: string, member: Member): Promise<Member> {
    setToken(token);
    await accountApi.setActivePlatform();
    return member;
}

export function AuthProvider({ children }: { children: ReactNode }) {
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const [bootstrapped, setBootstrapped] = useState(false);

    const [hasToken, setHasToken] = useState(() => !!getToken());

    const { data: member, isPending, refetch } = useQuery({
        queryKey: ['member'],
        queryFn: accountApi.me,
        enabled: hasToken && bootstrapped,
        retry: false,
    });

    useEffect(() => {
        setUnauthorizedHandler(() => {
            clearAuth();
            setHasToken(false);
            queryClient.clear();
            navigate('/login', { replace: true });
        });
        setBootstrapped(true);
    }, [navigate, queryClient]);

    const completeSession = useCallback(
        async (token: string, sessionMember: Member) => {
            const member = await establishSession(token, sessionMember);
            setHasToken(true);
            queryClient.setQueryData(['member'], member);
            return member;
        },
        [queryClient],
    );

    const sendPhoneCode = useCallback((phone: string) => phoneAuthApi.sendCode(phone), []);

    const verifyPhoneCode = useCallback(
        (phone: string, code: string) => phoneAuthApi.verifyCode(phone, code),
        [],
    );

    const registerWithPhone = useCallback(
        async (
            registrationToken: string,
            displayName: string,
            gender: 'Male' | 'Female',
            birthDate: string,
            referralCode?: string,
        ) => {
            const response = await phoneAuthApi.register(
                registrationToken,
                displayName,
                gender,
                birthDate,
                referralCode,
            );
            return completeSession(response.token, response.member);
        },
        [completeSession],
    );

    const logout = useCallback(async () => {
        try {
            if (getToken()) {
                await accountApi.logout();
            }
        } finally {
            clearAuth();
            setHasToken(false);
            queryClient.clear();
            navigate('/login', { replace: true });
        }
    }, [navigate, queryClient]);

    const refreshMember = useCallback(async () => {
        const result = await refetch();
        return result.data;
    }, [refetch]);

    const isAuthResolving = !bootstrapped || (hasToken && isPending);

    const value = useMemo(
        () => ({
            member: member ?? null,
            isLoading: isAuthResolving,
            isAuthenticated: hasToken && !!member,
            sendPhoneCode,
            verifyPhoneCode,
            registerWithPhone,
            completeSession,
            logout,
            refreshMember,
        }),
        [
            member,
            isAuthResolving,
            hasToken,
            sendPhoneCode,
            verifyPhoneCode,
            registerWithPhone,
            completeSession,
            logout,
            refreshMember,
        ],
    );

    return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
    const ctx = useContext(AuthContext);
    if (!ctx) throw new Error('useAuth must be used within AuthProvider');
    return ctx;
}

export { isNewUserVerifyResponse };
