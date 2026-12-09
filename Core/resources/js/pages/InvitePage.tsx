import { useEffect } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { referralApi } from '@/api/referral';
import { useAuth } from '@/hooks/useAuth';
import { getToken } from '@/lib/auth';
import { setPendingReferralCode } from '@/lib/referral-pending';

export function InvitePage() {
    const { code } = useParams<{ code: string }>();
    const navigate = useNavigate();
    const { isAuthenticated } = useAuth();

    useEffect(() => {
        if (!code?.trim()) {
            navigate('/', { replace: true });
            return;
        }

        const normalized = code.trim().toUpperCase();
        setPendingReferralCode(normalized);

        if (!getToken() || !isAuthenticated) {
            navigate('/login', { replace: true });
            return;
        }

        void (async () => {
            try {
                await referralApi.apply({ referral_code: normalized });
            } catch {
                /* grace / already applied — login flow may still use pending code */
            }
            navigate('/', { replace: true });
        })();
    }, [code, isAuthenticated, navigate]);

    return null;
}
