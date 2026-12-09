import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useLocation, useNavigate, type Location } from 'react-router-dom';
import { isNewUserVerifyResponse, useAuth } from '@/hooks/useAuth';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { postAuthRedirectPath } from '@/lib/post-auth-redirect';
import {
    formatCountdown,
    formatPhoneForDisplay,
    getRemainingSeconds,
    normalizeIranPhone,
    storeOtpExpiry,
} from '@/lib/phone-auth';
import {
    parseBirthDate,
    parseGenderAnswer,
    parseYesNoAnswer,
    type RegistrationAccountIntent,
    type RegistrationFlowStep,
    type RegistrationQuickReplyId,
    type WelcomeChatMessage,
} from '@/lib/welcome-chat';
import { consumePendingReferralCode } from '@/lib/referral-pending';
import { DISPLAY_NAME_MIN_LENGTH, isValidDisplayName } from '@/lib/display-name';
import type { Member } from '@/types/api';

interface UseRegistrationChatFlowOptions {
    onAuthenticated?: (member: Member) => void;
}

function nextMessageId(counter: { current: number }): number {
    counter.current += 1;
    return counter.current;
}

export function useRegistrationChatFlow(options: UseRegistrationChatFlowOptions = {}) {
    const { onAuthenticated } = options;
    const { t } = useTranslation();
    const navigate = useNavigate();
    const location = useLocation();
    const { sendPhoneCode, verifyPhoneCode, registerWithPhone, completeSession } = useAuth();

    const idCounter = useRef(0);
    const [messages, setMessages] = useState<WelcomeChatMessage[]>(() => {
        const now = new Date().toISOString();
        return [
            {
                id: nextMessageId(idCounter),
                role: 'assistant',
                textKey: 'auth.chat.welcome',
                created_at: now,
            },
            {
                id: nextMessageId(idCounter),
                role: 'assistant',
                textKey: 'auth.chat.askHasAccount',
                created_at: new Date().toISOString(),
            },
        ];
    });

    const [step, setStep] = useState<RegistrationFlowStep>('askHasAccount');
    const [intent, setIntent] = useState<RegistrationAccountIntent | null>(null);
    const [normalizedPhone, setNormalizedPhone] = useState('');
    const [registrationToken, setRegistrationToken] = useState('');
    const [displayName, setDisplayName] = useState('');
    const [birthDate, setBirthDate] = useState<string | null>(null);
    const [expiresAt, setExpiresAt] = useState<string | null>(null);
    const [remainingSeconds, setRemainingSeconds] = useState(0);
    const [busy, setBusy] = useState(false);
    const [errorKey, setErrorKey] = useState<string | null>(null);

    const appendAssistant = useCallback((textKey: string, textParams?: Record<string, string>) => {
        setMessages((prev) => [
            ...prev,
            {
                id: nextMessageId(idCounter),
                role: 'assistant',
                textKey,
                textParams,
                created_at: new Date().toISOString(),
            },
        ]);
    }, []);

    const appendUser = useCallback((userText: string) => {
        setMessages((prev) => [
            ...prev,
            {
                id: nextMessageId(idCounter),
                role: 'user',
                userText,
                created_at: new Date().toISOString(),
            },
        ]);
    }, []);

    const redirectAfterAuth = useCallback(
        (member: Member) => {
            if (!member.onboarding_completed) {
                onAuthenticated?.(member);
                return;
            }

            const from = (location.state as { from?: Location } | null)?.from;
            navigate(postAuthRedirectPath(member.onboarding_completed, from), { replace: true });
        },
        [location.state, navigate, onAuthenticated],
    );

    const resolveErrorMessage = useCallback(
        (err: unknown): string => resolveApiErrorMessage(err, t),
        [t],
    );

    const showError = useCallback(
        (err: unknown) => {
            const description = resolveErrorMessage(err);
            setErrorKey(description);
            appendAssistant('auth.chat.error', { message: description });
        },
        [appendAssistant, resolveErrorMessage],
    );

    const beginPhoneStep = useCallback(
        (nextIntent: RegistrationAccountIntent) => {
            setIntent(nextIntent);
            setStep('enterPhone');
            appendAssistant(
                nextIntent === 'login' ? 'auth.chat.enterPhoneLogin' : 'auth.chat.enterPhoneRegister',
            );
        },
        [appendAssistant],
    );

    const handleHasAccountAnswer = useCallback(
        (answer: 'yes' | 'no') => {
            setErrorKey(null);
            appendUser(t(answer === 'yes' ? 'auth.chat.quickReplyYes' : 'auth.chat.quickReplyNo'));
            beginPhoneStep(answer === 'yes' ? 'login' : 'register');
        },
        [appendUser, beginPhoneStep, t],
    );

    const completeRegistration = useCallback(
        async (gender: 'Male' | 'Female', genderLabel: string) => {
            if (!birthDate) {
                setErrorKey(t('auth.chat.invalidBirthDate'));
                appendAssistant('auth.chat.invalidBirthDate');
                setStep('enterBirthDate');
                appendAssistant('auth.chat.enterBirthDate');
                return;
            }

            setErrorKey(null);
            appendUser(genderLabel);
            setBusy(true);
            try {
                const member = await registerWithPhone(
                    registrationToken,
                    displayName,
                    gender,
                    birthDate,
                    consumePendingReferralCode(),
                );
                redirectAfterAuth(member);
            } catch (err) {
                showError(err);
            } finally {
                setBusy(false);
            }
        },
        [
            appendAssistant,
            appendUser,
            birthDate,
            displayName,
            redirectAfterAuth,
            registerWithPhone,
            registrationToken,
            showError,
            t,
        ],
    );

    const handleGenderAnswer = useCallback(
        (gender: 'Male' | 'Female') => {
            void completeRegistration(
                gender,
                t(gender === 'Male' ? 'auth.chat.quickReplyMale' : 'auth.chat.quickReplyFemale'),
            );
        },
        [completeRegistration, t],
    );

    const handleQuickReply = useCallback(
        (replyId: RegistrationQuickReplyId) => {
            if (busy) {
                return;
            }

            if (step === 'askHasAccount' && (replyId === 'yes' || replyId === 'no')) {
                handleHasAccountAnswer(replyId);
                return;
            }

            if (step === 'enterGender' && (replyId === 'male' || replyId === 'female')) {
                handleGenderAnswer(replyId === 'male' ? 'Male' : 'Female');
            }
        },
        [busy, handleGenderAnswer, handleHasAccountAnswer, step],
    );

    const sendOtp = useCallback(
        async (normalized: string): Promise<boolean> => {
            const displayPhone = formatPhoneForDisplay(normalized);
            const response = await sendPhoneCode(displayPhone);
            setNormalizedPhone(normalized);
            setExpiresAt(response.expires_at);
            storeOtpExpiry(normalized, response.expires_at);
            setRemainingSeconds(getRemainingSeconds(response.expires_at));

            if (response.debug_code && response.auto_verify) {
                appendAssistant('auth.chat.signingIn');
                const verifyResponse = await verifyPhoneCode(displayPhone, response.debug_code);

                if (isNewUserVerifyResponse(verifyResponse)) {
                    setRegistrationToken(verifyResponse.registration_token);
                    setStep('enterDisplayName');
                    appendAssistant('auth.chat.enterDisplayName');
                    return false;
                }

                const member = await completeSession(verifyResponse.token, verifyResponse.member);
                redirectAfterAuth(member);
                return true;
            }

            if (response.debug_code) {
                console.info('[OTP mock]', response.debug_code);
            }
            setStep('enterOtp');
            appendAssistant('auth.chat.otpSent', {
                phone: displayPhone,
            });
            return false;
        },
        [
            appendAssistant,
            completeSession,
            redirectAfterAuth,
            sendPhoneCode,
            verifyPhoneCode,
        ],
    );

    const handlePhoneInput = useCallback(
        async (raw: string) => {
            const normalized = normalizeIranPhone(raw);
            if (!normalized) {
                setErrorKey(t('auth.invalidPhone'));
                appendAssistant('auth.chat.invalidPhone');
                return;
            }

            setErrorKey(null);
            appendUser(formatPhoneForDisplay(normalized));
            setBusy(true);
            try {
                await sendOtp(normalized);
            } catch (err) {
                showError(err);
            } finally {
                setBusy(false);
            }
        },
        [appendAssistant, appendUser, sendOtp, showError, t],
    );

    const handleOtpInput = useCallback(
        async (raw: string) => {
            const code = raw.replace(/\D/g, '');
            if (code.length !== 5) {
                setErrorKey(t('auth.chat.invalidOtp'));
                appendAssistant('auth.chat.invalidOtp');
                return;
            }

            setErrorKey(null);
            appendUser(code);
            setBusy(true);
            try {
                const response = await verifyPhoneCode(formatPhoneForDisplay(normalizedPhone), code);

                if (isNewUserVerifyResponse(response)) {
                    setRegistrationToken(response.registration_token);

                    if (intent === 'login') {
                        appendAssistant('auth.chat.accountNotFoundRegistering');
                    } else {
                        appendAssistant('auth.chat.enterDisplayName');
                    }

                    setStep('enterDisplayName');
                    return;
                }

                if (intent === 'register') {
                    appendAssistant('auth.chat.accountExistsLoggingIn');
                } else {
                    appendAssistant('auth.chat.signingIn');
                }

                const member = await completeSession(response.token, response.member);
                redirectAfterAuth(member);
            } catch (err) {
                showError(err);
            } finally {
                setBusy(false);
            }
        },
        [
            appendAssistant,
            appendUser,
            completeSession,
            intent,
            normalizedPhone,
            redirectAfterAuth,
            showError,
            t,
            verifyPhoneCode,
        ],
    );

    const handleDisplayNameInput = useCallback(
        async (raw: string) => {
            const name = raw.trim();
            if (!name) {
                setErrorKey(t('validation.required'));
                appendAssistant('auth.chat.nameRequired');
                return;
            }

            if (name.length < DISPLAY_NAME_MIN_LENGTH) {
                setErrorKey(t('validation.displayNameMin', { min: String(DISPLAY_NAME_MIN_LENGTH) }));
                appendAssistant('auth.chat.nameTooShort', { min: String(DISPLAY_NAME_MIN_LENGTH) });
                return;
            }

            if (!isValidDisplayName(name)) {
                setErrorKey(t('validation.displayNameCharset'));
                appendAssistant('auth.chat.nameInvalidCharset');
                return;
            }

            setErrorKey(null);
            appendUser(name);
            setDisplayName(name);
            setStep('enterBirthDate');
            appendAssistant('auth.chat.enterBirthDate');
        },
        [appendAssistant, appendUser, t],
    );

    const handleBirthDateInput = useCallback(
        async (raw: string) => {
            const date = parseBirthDate(raw);
            if (date === null) {
                setErrorKey(t('auth.chat.invalidBirthDate'));
                appendAssistant('auth.chat.invalidBirthDate');
                return;
            }

            setErrorKey(null);
            appendUser(raw.trim());
            setBirthDate(date);
            setStep('enterGender');
            appendAssistant('auth.chat.enterGender');
        },
        [appendAssistant, appendUser, t],
    );

    const handleGenderInput = useCallback(
        async (raw: string) => {
            const gender = parseGenderAnswer(raw);
            if (!gender) {
                appendAssistant('auth.chat.useGenderQuickReplies');
                return;
            }

            await completeRegistration(
                gender,
                t(gender === 'Male' ? 'auth.chat.quickReplyMale' : 'auth.chat.quickReplyFemale'),
            );
        },
        [appendAssistant, completeRegistration, t],
    );

    const handleResendOtp = useCallback(async () => {
        if (!normalizedPhone || remainingSeconds > 0 || busy) {
            return;
        }

        setBusy(true);
        try {
            const autoVerified = await sendOtp(normalizedPhone);
            if (!autoVerified) {
                appendAssistant('auth.chat.codeResent');
            }
        } catch (err) {
            showError(err);
        } finally {
            setBusy(false);
        }
    }, [appendAssistant, busy, normalizedPhone, remainingSeconds, sendOtp, showError]);

    const handleUserMessage = useCallback(
        async (raw: string) => {
            const text = raw.trim();
            if (!text || busy) {
                return;
            }

            if (step === 'askHasAccount') {
                const answer = parseYesNoAnswer(text);
                if (answer) {
                    handleHasAccountAnswer(answer);
                    return;
                }

                appendUser(text);
                appendAssistant('auth.chat.useQuickReplies');
                return;
            }

            switch (step) {
                case 'enterPhone':
                    await handlePhoneInput(text);
                    break;
                case 'enterOtp':
                    await handleOtpInput(text);
                    break;
                case 'enterDisplayName':
                    await handleDisplayNameInput(text);
                    break;
                case 'enterBirthDate':
                    await handleBirthDateInput(text);
                    break;
                case 'enterGender':
                    await handleGenderInput(text);
                    break;
                default:
                    break;
            }
        },
        [
            appendAssistant,
            appendUser,
            busy,
            handleBirthDateInput,
            handleDisplayNameInput,
            handleGenderInput,
            handleHasAccountAnswer,
            handleOtpInput,
            handlePhoneInput,
            step,
        ],
    );

    const quickReplies = useMemo((): RegistrationQuickReplyId[] => {
        if (step === 'askHasAccount') {
            return ['yes', 'no'];
        }

        if (step === 'enterGender') {
            return ['male', 'female'];
        }

        return [];
    }, [step]);

    const composerPlaceholder = useMemo(() => {
        switch (step) {
            case 'askHasAccount':
                return t('auth.chat.composerDisabled');
            case 'enterPhone':
                return t('auth.chat.composerPhone');
            case 'enterOtp':
                return t('auth.chat.composerOtp');
            case 'enterDisplayName':
                return t('auth.chat.composerName');
            case 'enterBirthDate':
                return t('auth.chat.composerBirthDate');
            case 'enterGender':
                return t('auth.chat.composerGender');
            default:
                return t('auth.chat.composerDisabled');
        }
    }, [step, t]);

    const composerDisabled = step === 'askHasAccount' || busy;

    const resendLabel =
        step === 'enterOtp' && normalizedPhone
            ? remainingSeconds > 0
                ? t('auth.resendIn', { time: formatCountdown(remainingSeconds) })
                : t('auth.resendCode')
            : null;

    useEffect(() => {
        if (!expiresAt || step !== 'enterOtp') {
            return undefined;
        }

        const tick = () => {
            setRemainingSeconds(getRemainingSeconds(expiresAt));
        };

        tick();
        const interval = window.setInterval(tick, 1000);
        return () => window.clearInterval(interval);
    }, [expiresAt, step]);

    return {
        messages,
        step,
        busy,
        errorKey,
        quickReplies,
        composerPlaceholder,
        composerDisabled,
        resendLabel,
        canResendOtp: step === 'enterOtp' && remainingSeconds === 0 && !busy,
        handleUserMessage,
        handleQuickReply,
        handleResendOtp,
        expiresAt,
        appendAssistant,
    };
}
