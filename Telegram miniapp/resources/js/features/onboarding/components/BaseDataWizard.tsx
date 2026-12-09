import { useEffect, useRef, useState } from 'react';
import type { AiOnboardingMessage } from '@/platform/api/types';
import { usableDisplayName, validateDisplayName } from '@/platform/lib/displayName';
import type { TelegramWebApp } from '@/platform/telegram/types';
import { executeRetry, submitBaseData } from '../controllers/onboardingController';
import { useOnboardingStore } from '../state/onboardingStore';
import { RequestRetryPrompt } from './RequestRetryPrompt';
import { ChatComposer } from './ChatComposer';
import { OnboardingBrutalGenderPick } from './OnboardingBrutalGenderPick';
import { OnboardingBrutalBirthPick } from './OnboardingBrutalBirthPick';

type WizardStep = 'init' | 'name' | 'gender' | 'birth_date' | 'submitting';

export interface Props {
    webApp: TelegramWebApp;
    telegramUserId: string;
    telegramFirstName: string | null;
    /** Called for each new message that should appear in the messages area. */
    onMessage: (msg: AiOnboardingMessage) => void;
    /** Called to show or hide the typing indicator in the parent. */
    onTyping: (visible: boolean) => void;
}

export function BaseDataWizard({ webApp, telegramUserId, telegramFirstName, onMessage, onTyping }: Props) {
    const error = useOnboardingStore((s) => s.error);
    const retryAction = useOnboardingStore((s) => s.retryAction);

    // Skip Telegram-name confirm unless it already passes display_name rules.
    const usableTelegramName = usableDisplayName(telegramFirstName);

    const [step, setStep] = useState<WizardStep>('init');
    const [collectedName, setCollectedName] = useState<string | null>(null);
    const [collectedGender, setCollectedGender] = useState<string | null>(null);
    const [submitting, setSubmitting] = useState(false);

    const mountedRef = useRef(true);
    const initializedRef = useRef(false);

    // Cleanup on unmount — clear any pending typing indicator.
    useEffect(() => {
        return () => {
            mountedRef.current = false;
            onTyping(false);
        };
    }, [onTyping]);

    // Start the greeting + name sequence once on mount.
    useEffect(() => {
        if (initializedRef.current) return;
        initializedRef.current = true;

        onTyping(true);

        const t1 = window.setTimeout(() => {
            if (!mountedRef.current) return;
            onTyping(false);

            const greeting = usableTelegramName
                ? `سلام ${usableTelegramName} عزیز! خوش اومدی. می‌خوام چند تا سوال ساده ازت بپرسم تا پروفایلت آماده بشه.`
                : 'سلام! خوش اومدی. می‌خوام چند تا سوال ساده ازت بپرسم تا پروفایلت آماده بشه.';

            onMessage({ role: 'assistant', content: greeting });

            onTyping(true);

            const t2 = window.setTimeout(() => {
                if (!mountedRef.current) return;
                onTyping(false);

                onMessage({
                    role: 'assistant',
                    content: 'چه نامی دوست داری توی پروفایلت نشون داده بشه؟',
                });

                setStep('name');
            }, 950);

            return () => window.clearTimeout(t2);
        }, 1100);

        return () => window.clearTimeout(t1);
    }, []); // eslint-disable-line react-hooks/exhaustive-deps

    function scheduleGenderQuestion() {
        onTyping(true);
        window.setTimeout(() => {
            if (!mountedRef.current) return;
            onTyping(false);
            onMessage({ role: 'assistant', content: 'جنسیتت چیه؟' });
            setStep('gender');
        }, 750);
    }

    function handleAcceptTelegramName() {
        const name = usableTelegramName!;
        onMessage({ role: 'user', content: name });
        setCollectedName(name);
        scheduleGenderQuestion();
    }

    function handleNameSubmit(name: string) {
        const trimmed = name.trim();
        if (!trimmed) {
            return;
        }

        onMessage({ role: 'user', content: trimmed });

        const result = validateDisplayName(trimmed);
        if (!result.ok) {
            onMessage({ role: 'assistant', content: result.message });
            return;
        }

        setCollectedName(result.value);
        scheduleGenderQuestion();
    }

    function handleGenderSelect(value: 'Male' | 'Female', label: string) {
        setCollectedGender(value);
        onMessage({ role: 'user', content: label });

        onTyping(true);
        window.setTimeout(() => {
            if (!mountedRef.current) return;
            onTyping(false);
            onMessage({ role: 'assistant', content: 'تاریخ تولدت رو انتخاب کن.' });
            setStep('birth_date');
        }, 750);
    }

    async function handleBirthDateConfirm(
        _parts: unknown,
        gregorianDate: string,
        displayLabel: string,
    ) {
        if (submitting) return;

        setSubmitting(true);
        setStep('submitting');
        onMessage({ role: 'user', content: displayLabel });
        onTyping(true);

        await submitBaseData(webApp, telegramUserId, collectedName!, collectedGender!, gregorianDate);

        if (mountedRef.current) {
            setSubmitting(false);
            setStep('birth_date');
        }
    }

    return (
        <>
            {step === 'name' && (
                <ChatComposer
                    variant="brutal"
                    placeholder="اسمت رو بنویس..."
                    disabled={submitting}
                    onSubmit={handleNameSubmit}
                    quickReply={usableTelegramName
                        ? {
                            label: 'بله، همین اسم',
                            disabled: submitting,
                            onClick: handleAcceptTelegramName,
                        }
                        : undefined}
                />
            )}

            {step === 'gender' && (
                <OnboardingBrutalGenderPick
                    disabled={submitting}
                    onSelect={handleGenderSelect}
                />
            )}

            {(step === 'birth_date' || step === 'submitting') && (
                <OnboardingBrutalBirthPick
                    webApp={webApp}
                    disabled={step === 'submitting'}
                    submitting={submitting}
                    error={error ?? undefined}
                    submitLabel="ادامه"
                    onConfirm={(_parts, gregorianDate, displayLabel) => {
                        void handleBirthDateConfirm(_parts, gregorianDate, displayLabel);
                    }}
                />
            )}

            {retryAction ? (
                <RequestRetryPrompt
                    busy={submitting}
                    onRetry={() => void executeRetry(webApp, telegramUserId)}
                />
            ) : error && step !== 'birth_date' && step !== 'submitting' ? (
                <div className="ai-ob-error-banner" role="alert">{error}</div>
            ) : null}
        </>
    );
}
