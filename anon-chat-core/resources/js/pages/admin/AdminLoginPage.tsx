import { useEffect, useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Navigate, useLocation, useNavigate } from 'react-router-dom';
import { adminAuthApi } from '@/api/admin/auth';
import { accountApi } from '@/api/account';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useAuth } from '@/hooks/useAuth';
import { getToken, setToken } from '@/lib/auth';
import { ApiError, ValidationApiError } from '@/lib/api-client';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { useToast } from '@/components/ui/toast';

type Step = 'identify' | 'otp';

function extractErrorCode(err: unknown): string | undefined {
    if (err instanceof ValidationApiError) {
        return (err.details as { code?: string } | undefined)?.code;
    }
    if (err instanceof ApiError) {
        return (err.data as { code?: string } | undefined)?.code;
    }
    return undefined;
}

export function AdminLoginPage() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const navigate = useNavigate();
    const location = useLocation();
    const { completeSession, member, isLoading, isAuthenticated } = useAuth();

    const [step, setStep] = useState<Step>('identify');
    const [externalUserId, setExternalUserId] = useState('');
    const [code, setCode] = useState('');
    const [expiresAt, setExpiresAt] = useState<string | null>(null);
    const [debugCode, setDebugCode] = useState<string | null>(null);
    const [submitting, setSubmitting] = useState(false);

    const hasToken = !!getToken();

    useEffect(() => {
        if (!isLoading && isAuthenticated && member?.is_admin) {
            navigate('/admin', { replace: true });
        }
    }, [isAuthenticated, isLoading, member?.is_admin, navigate]);

    if (hasToken && isLoading) {
        return (
            <div className="flex min-h-dvh items-center justify-center bg-background text-sm text-muted-foreground">
                {t('common.loading')}
            </div>
        );
    }

    if (hasToken && member?.is_admin) {
        return <Navigate to="/admin" replace />;
    }

    const warnNotFound = (err: unknown) => {
        const message = resolveApiErrorMessage(err, t);
        const code = extractErrorCode(err);
        if (code === 'auth.admin_login_not_found') {
            console.warn('[admin-login] Platform user not linked or not an admin', {
                code,
                message,
                external_user_id: externalUserId.trim(),
            });
        } else if (code) {
            console.warn('[admin-login] OTP request failed', { code, message });
        }
        toast({ title: message, variant: 'destructive' });
    };

    const handleSend = async (event: FormEvent) => {
        event.preventDefault();
        const id = externalUserId.trim();
        if (!id) {
            return;
        }

        setSubmitting(true);
        try {
            const response = await adminAuthApi.sendOtp(id);
            setExpiresAt(response.expires_at);
            setDebugCode(response.debug_code ?? null);
            if (response.debug_code) {
                setCode(response.debug_code);
                console.info('[admin-login] debug_code', response.debug_code);
            }
            setStep('otp');
            toast({ title: t('admin.login.otpSent') });
        } catch (err) {
            warnNotFound(err);
        } finally {
            setSubmitting(false);
        }
    };

    const handleVerify = async (event: FormEvent) => {
        event.preventDefault();
        const id = externalUserId.trim();
        if (!id || !code.trim()) {
            return;
        }

        setSubmitting(true);
        try {
            const response = await adminAuthApi.verifyOtp(id, code.trim());
            setToken(response.token);
            await accountApi.setActivePlatform();
            const me = await accountApi.me();
            await completeSession(response.token, me);
            const from = (location.state as { from?: { pathname?: string } } | null)?.from;
            navigate(from?.pathname?.startsWith('/admin') ? from.pathname : '/admin', {
                replace: true,
            });
        } catch (err) {
            warnNotFound(err);
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <div className="flex min-h-dvh items-center justify-center bg-background px-4">
            <div className="w-full max-w-md space-y-6 rounded-2xl border border-border bg-card p-6 shadow-sm">
                <div className="space-y-2 text-center sm:text-start">
                    <h1 className="text-xl font-semibold text-foreground">{t('admin.login.title')}</h1>
                    <p className="text-sm text-muted-foreground">{t('admin.login.description')}</p>
                </div>

                {step === 'identify' ? (
                    <form className="space-y-4" onSubmit={(e) => void handleSend(e)}>
                        <div className="space-y-2">
                            <label className="text-sm font-medium" htmlFor="admin-external-user-id">
                                {t('admin.login.externalUserIdLabel')}
                            </label>
                            <Input
                                id="admin-external-user-id"
                                value={externalUserId}
                                onChange={(e) => setExternalUserId(e.target.value)}
                                placeholder={t('admin.login.externalUserIdPlaceholder')}
                                autoComplete="off"
                                disabled={submitting}
                                required
                            />
                            <p className="text-xs text-muted-foreground">{t('admin.login.externalUserIdHint')}</p>
                        </div>
                        <Button type="submit" className="w-full" disabled={submitting}>
                            {submitting ? t('common.loading') : t('admin.login.sendOtp')}
                        </Button>
                    </form>
                ) : (
                    <form className="space-y-4" onSubmit={(e) => void handleVerify(e)}>
                        <div className="space-y-2">
                            <label className="text-sm font-medium" htmlFor="admin-otp-code">
                                {t('admin.login.codeLabel')}
                            </label>
                            <Input
                                id="admin-otp-code"
                                value={code}
                                onChange={(e) => setCode(e.target.value)}
                                placeholder="12345"
                                inputMode="numeric"
                                maxLength={5}
                                disabled={submitting}
                                required
                            />
                            {expiresAt ? (
                                <p className="text-xs text-muted-foreground">
                                    {t('admin.login.expiresHint', { at: expiresAt })}
                                </p>
                            ) : null}
                            {debugCode ? (
                                <p className="text-xs text-muted-foreground">
                                    {t('admin.login.debugCodeHint', { code: debugCode })}
                                </p>
                            ) : null}
                        </div>
                        <div className="flex flex-col gap-2 sm:flex-row">
                            <Button
                                type="button"
                                variant="outline"
                                className="w-full"
                                disabled={submitting}
                                onClick={() => {
                                    setStep('identify');
                                    setCode('');
                                    setDebugCode(null);
                                    setExpiresAt(null);
                                }}
                            >
                                {t('admin.login.back')}
                            </Button>
                            <Button type="submit" className="w-full" disabled={submitting}>
                                {submitting ? t('common.loading') : t('admin.login.verify')}
                            </Button>
                        </div>
                    </form>
                )}
            </div>
        </div>
    );
}
