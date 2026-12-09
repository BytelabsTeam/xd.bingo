import { useEffect, useRef, useState, useSyncExternalStore, type PointerEvent as ReactPointerEvent } from 'react';
import { IconAlertCircle, IconChevronLeft, IconTrash } from '@/components/ui/AppIcon';
import type { AccountDeletionQuestion } from '@/platform/api/types';
import {
    beginDeletionSurvey,
    closeMiniApp,
    getCurrentQuestion,
    getDeleteAccountState,
    getWizardStepCount,
    goDeleteAccountStep,
    isCurrentStepValid,
    isOnConfirmationStep,
    leaveDeleteAccountWizard,
    loadDeletionSurvey,
    returnToDeletionIntro,
    setAnswerDraft,
    setConfirmation,
    submitAccountDeletion,
    subscribeDeleteAccount,
} from '@/features/stranger/controllers/deleteAccountController';
import { setOverlayLeaveGuard } from '@/features/stranger/controllers/navigationController';

const FAREWELL_SECONDS = 10;
const FREE_TEXT_MAX = 1000;

function useDeleteAccount() {
    return useSyncExternalStore(subscribeDeleteAccount, getDeleteAccountState, getDeleteAccountState);
}

function toFa(n: number): string {
    return n.toLocaleString('fa-IR');
}

function ScaleDial({
    question,
    value,
    onChange,
}: {
    question: AccountDeletionQuestion;
    value: number;
    onChange: (next: number) => void;
}) {
    const min = question.scale_min ?? 1;
    const max = question.scale_max ?? 5;
    const dragRef = useRef<{ startX: number; startValue: number } | null>(null);

    const clamp = (n: number) => Math.min(max, Math.max(min, n));

    const onPointerDown = (event: ReactPointerEvent<HTMLDivElement>) => {
        dragRef.current = { startX: event.clientX, startValue: value };
        event.currentTarget.setPointerCapture(event.pointerId);
    };

    const onPointerMove = (event: ReactPointerEvent<HTMLDivElement>) => {
        if (!dragRef.current) {
            return;
        }
        const dx = dragRef.current.startX - event.clientX;
        const steps = Math.round(dx / 36);
        onChange(clamp(dragRef.current.startValue + steps));
    };

    const onPointerUp = (event: ReactPointerEvent<HTMLDivElement>) => {
        dragRef.current = null;
        try {
            event.currentTarget.releasePointerCapture(event.pointerId);
        } catch {
            // ignore
        }
    };

    return (
        <div className="da-wizard__scale">
            <div className="da-wizard__scale-labels" aria-hidden="true">
                <span>کم</span>
                <span>زیاد</span>
            </div>
            <div className="da-wizard__scale-row">
                <button
                    type="button"
                    className="da-wizard__scale-btn"
                    aria-label="کاهش"
                    disabled={value <= min}
                    onClick={() => onChange(clamp(value - 1))}
                >
                    −
                </button>
                <div
                    className="da-wizard__scale-dial"
                    role="slider"
                    aria-valuemin={min}
                    aria-valuemax={max}
                    aria-valuenow={value}
                    aria-label="امتیاز"
                    tabIndex={0}
                    onPointerDown={onPointerDown}
                    onPointerMove={onPointerMove}
                    onPointerUp={onPointerUp}
                    onPointerCancel={onPointerUp}
                    onKeyDown={(event) => {
                        if (event.key === 'ArrowLeft' || event.key === 'ArrowDown') {
                            event.preventDefault();
                            onChange(clamp(value - 1));
                        }
                        if (event.key === 'ArrowRight' || event.key === 'ArrowUp') {
                            event.preventDefault();
                            onChange(clamp(value + 1));
                        }
                    }}
                >
                    <span className="da-wizard__scale-value">{toFa(value)}</span>
                </div>
                <button
                    type="button"
                    className="da-wizard__scale-btn"
                    aria-label="افزایش"
                    disabled={value >= max}
                    onClick={() => onChange(clamp(value + 1))}
                >
                    +
                </button>
            </div>
            <p className="da-wizard__scale-hint">
                {toFa(min)} تا {toFa(max)} — بکش یا با دکمه‌ها تنظیم کن
            </p>
        </div>
    );
}

function QuestionBody({ question }: { question: AccountDeletionQuestion }) {
    const state = useDeleteAccount();
    const draft = state.answers[question.id] ?? {};

    if (question.type === 'SingleChoice' || question.type === 'MultiChoice') {
        const selected = new Set(draft.option_ids ?? []);
        const multi = question.type === 'MultiChoice';
        return (
            <div className="da-wizard__options" role={multi ? 'group' : 'radiogroup'}>
                {[...question.options]
                    .sort((a, b) => a.sort_order - b.sort_order)
                    .map((opt) => {
                        const on = selected.has(opt.id);
                        return (
                            <button
                                key={opt.id}
                                type="button"
                                className={`da-wizard__option${on ? ' is-on' : ''}${multi ? ' da-wizard__option--multi' : ''}`}
                                aria-pressed={on}
                                onClick={() => {
                                    if (multi) {
                                        const next = new Set(selected);
                                        if (next.has(opt.id)) {
                                            next.delete(opt.id);
                                        } else {
                                            next.add(opt.id);
                                        }
                                        setAnswerDraft(question.id, { option_ids: [...next] });
                                    } else {
                                        setAnswerDraft(question.id, { option_ids: [opt.id] });
                                    }
                                }}
                            >
                                <span className="da-wizard__option-mark" aria-hidden="true" />
                                <span className="da-wizard__option-label">{opt.label_fa}</span>
                            </button>
                        );
                    })}
            </div>
        );
    }

    if (question.type === 'FreeText') {
        const text = draft.free_text ?? '';
        return (
            <div className="da-wizard__freetext">
                <textarea
                    className="da-wizard__textarea"
                    dir="rtl"
                    rows={6}
                    maxLength={FREE_TEXT_MAX}
                    placeholder="اینجا بنویس…"
                    value={text}
                    onChange={(event) => setAnswerDraft(question.id, { free_text: event.target.value })}
                />
                <div className="da-wizard__char-count">
                    {toFa(text.length)} / {toFa(FREE_TEXT_MAX)}
                </div>
            </div>
        );
    }

    return (
        <ScaleDial
            question={question}
            value={draft.scale_value ?? Math.round(((question.scale_min ?? 1) + (question.scale_max ?? 5)) / 2)}
            onChange={(scale_value) => setAnswerDraft(question.id, { scale_value })}
        />
    );
}

function IntroView() {
    return (
        <div className="da-wizard__intro">
            <div className="da-wizard__intro-badge" aria-hidden="true">
                <IconAlertCircle width={36} height={36} />
            </div>
            <h2 className="da-wizard__intro-title">قبل از حذف حساب</h2>
            <p className="da-wizard__intro-body">
                حذف حساب <strong>قابل بازگشت نیست</strong>. همهٔ اطلاعات شخصی‌ات پاک می‌شود و دیگر نمی‌توانی
                به این حساب برگردی.
            </p>
            <p className="da-wizard__intro-sub">
                اگر مطمئنی، اول یک پرسشنامه کوتاه را پر کن تا دلیل رفتنت را بفهمیم.
            </p>
            <button
                type="button"
                className="da-wizard__btn da-wizard__btn--primary da-wizard__btn--block"
                onClick={() => beginDeletionSurvey()}
            >
                <IconAlertCircle width={18} height={18} />
                <span>ادامه بدهیم؟</span>
            </button>
        </div>
    );
}

function FarewellView() {
    const [remaining, setRemaining] = useState(FAREWELL_SECONDS);
    const progress = ((FAREWELL_SECONDS - remaining) / FAREWELL_SECONDS) * 100;

    useEffect(() => {
        setOverlayLeaveGuard(() => {
            closeMiniApp();
            return false;
        });
        const started = Date.now();
        const tick = window.setInterval(() => {
            const left = Math.max(0, FAREWELL_SECONDS - Math.floor((Date.now() - started) / 1000));
            setRemaining(left);
            if (left <= 0) {
                window.clearInterval(tick);
                closeMiniApp();
            }
        }, 200);
        return () => {
            window.clearInterval(tick);
            setOverlayLeaveGuard(null);
        };
    }, []);

    return (
        <div className="da-farewell" role="status">
            <div className="da-farewell__sky" aria-hidden="true">
                <span className="da-farewell__spark da-farewell__spark--1" />
                <span className="da-farewell__spark da-farewell__spark--2" />
                <span className="da-farewell__spark da-farewell__spark--3" />
                <span className="da-farewell__spark da-farewell__spark--4" />
                <span className="da-farewell__spark da-farewell__spark--5" />
                <span className="da-farewell__bubble da-farewell__bubble--1" />
                <span className="da-farewell__bubble da-farewell__bubble--2" />
                <span className="da-farewell__bubble da-farewell__bubble--3" />
            </div>

            <div className="da-farewell__stage">
                <div className="da-farewell__wave-wrap" aria-hidden="true">
                    <div className="da-farewell__wave-hand">👋</div>
                    <div className="da-farewell__wave-ring" />
                    <div className="da-farewell__wave-ring da-farewell__wave-ring--delay" />
                </div>

                <p className="da-farewell__kicker">خداحافظ</p>
                <h2 className="da-farewell__title">حساب شما حذف شد</h2>
                <p className="da-farewell__body da-farewell__body--1">
                    از اینکه پرسشنامه را پر کردی سپاسگزاریم.
                </p>
                <p className="da-farewell__body da-farewell__body--2">
                    متأسفیم که نتوانستیم نیازت را آن‌طور که می‌خواستی برآورده کنیم.
                </p>
                <p className="da-farewell__body da-farewell__body--3">
                    امیدواریم تجربهٔ خوبی رقم زده باشیم. مراقب خودت باش.
                </p>

                <div className="da-farewell__timer" aria-hidden="true">
                    <svg className="da-farewell__timer-ring" viewBox="0 0 72 72">
                        <circle className="da-farewell__timer-track" cx="36" cy="36" r="30" />
                        <circle
                            className="da-farewell__timer-fill"
                            cx="36"
                            cy="36"
                            r="30"
                            style={{ strokeDashoffset: `${188.4 - (188.4 * progress) / 100}` }}
                        />
                    </svg>
                    <span className="da-farewell__timer-num">{toFa(remaining)}</span>
                </div>

                <p className="da-farewell__countdown">
                    مینی‌اپ تا {toFa(remaining)} ثانیه دیگر بسته می‌شود
                </p>

                <button
                    type="button"
                    className="da-wizard__btn da-wizard__btn--ghost da-wizard__btn--block"
                    onClick={() => closeMiniApp()}
                >
                    بستن همین الان
                </button>
            </div>
        </div>
    );
}

export function DeleteAccountWizardScreen() {
    const state = useDeleteAccount();
    const [enterKey, setEnterKey] = useState(0);
    const stepValid = isCurrentStepValid();
    const onConfirm = isOnConfirmationStep();
    const question = getCurrentQuestion();
    const totalSteps = getWizardStepCount();
    const phrase = state.survey?.confirmation_phrase?.trim() || 'حذف';
    const inSurvey = state.phase === 'wizard' || state.phase === 'submitting';

    useEffect(() => {
        setEnterKey((k) => k + 1);
    }, [state.stepIndex, state.phase]);

    useEffect(() => {
        return () => {
            if (getDeleteAccountState().phase !== 'farewell') {
                setOverlayLeaveGuard(null);
            }
        };
    }, []);

    const headerBack = () => {
        if (state.phase === 'farewell') {
            closeMiniApp();
            return;
        }
        leaveDeleteAccountWizard();
    };

    if (state.phase === 'farewell') {
        return (
            <section id="screen-delete-account" className="screen active da-wizard-screen">
                <div className="da-wizard da-wizard--farewell">
                    <FarewellView />
                </div>
            </section>
        );
    }

    return (
        <section id="screen-delete-account" className="screen active da-wizard-screen">
            <div className="da-wizard">
                <header className="da-wizard__header">
                    <button
                        type="button"
                        className="da-wizard__icon-btn"
                        aria-label="بازگشت"
                        onClick={headerBack}
                    >
                        <IconChevronLeft width={22} height={22} />
                    </button>
                    <h1 className="da-wizard__title">حذف حساب</h1>
                    {inSurvey ? (
                        <span className="da-wizard__step-badge" aria-hidden="true">
                            {toFa(state.stepIndex + 1)}/{toFa(totalSteps)}
                        </span>
                    ) : (
                        <span className="da-wizard__step-badge da-wizard__step-badge--ghost" aria-hidden="true" />
                    )}
                </header>

                {inSurvey ? (
                    <div
                        className="da-wizard__progress"
                        role="progressbar"
                        aria-valuenow={state.stepIndex + 1}
                        aria-valuemin={1}
                        aria-valuemax={totalSteps}
                    >
                        {Array.from({ length: totalSteps }, (_, i) => (
                            <span
                                key={i}
                                className={
                                    `da-wizard__progress-seg${
                                        i < state.stepIndex ? ' is-done' : ''
                                    }${i === state.stepIndex ? ' is-active' : ''}`
                                }
                            />
                        ))}
                    </div>
                ) : null}

                <div className="da-wizard__body" key={enterKey}>
                    {state.phase === 'loading' ? (
                        <div className="da-wizard__status">در حال بارگذاری پرسشنامه…</div>
                    ) : null}

                    {state.phase === 'error' ? (
                        <div className="da-wizard__status da-wizard__status--error">
                            <p>{state.errorMessage || 'خطا در بارگذاری'}</p>
                            <button
                                type="button"
                                className="da-wizard__btn da-wizard__btn--primary"
                                onClick={() => void loadDeletionSurvey()}
                            >
                                تلاش دوباره
                            </button>
                        </div>
                    ) : null}

                    {state.phase === 'empty' ? (
                        <div className="da-wizard__status">
                            فعلاً امکان حذف حساب وجود ندارد. لطفاً بعداً دوباره امتحان کن.
                        </div>
                    ) : null}

                    {state.phase === 'intro' ? <IntroView /> : null}

                    {inSurvey && onConfirm ? (
                        <div className="da-wizard__confirm">
                            <div className="da-wizard__confirm-icon" aria-hidden="true">
                                <IconTrash width={28} height={28} />
                            </div>
                            <h2 className="da-wizard__prompt">تأیید نهایی حذف</h2>
                            <p className="da-wizard__hint">
                                برای حذف دائمی حساب، عبارت
                                {' '}
                                <strong className="da-wizard__phrase">{phrase}</strong>
                                {' '}
                                را در کادر زیر بنویس.
                            </p>
                            <input
                                className="da-wizard__confirm-input"
                                dir="rtl"
                                autoComplete="off"
                                placeholder={phrase}
                                value={state.confirmation}
                                onChange={(event) => setConfirmation(event.target.value)}
                                disabled={state.phase === 'submitting'}
                            />
                        </div>
                    ) : null}

                    {inSurvey && !onConfirm && question ? (
                        <div className="da-wizard__question">
                            <h2 className="da-wizard__prompt">{question.prompt_fa}</h2>
                            {question.type === 'MultiChoice' ? (
                                <p className="da-wizard__hint">می‌توانی چند مورد را انتخاب کنی.</p>
                            ) : null}
                            <QuestionBody question={question} />
                        </div>
                    ) : null}
                </div>

                {inSurvey ? (
                    <footer className="da-wizard__footer">
                        <div className="da-wizard__actions">
                            <button
                                type="button"
                                className="da-wizard__btn da-wizard__btn--ghost"
                                disabled={state.phase === 'submitting'}
                                onClick={() => {
                                    if (state.stepIndex === 0) {
                                        returnToDeletionIntro();
                                        return;
                                    }
                                    goDeleteAccountStep(-1);
                                }}
                            >
                                قبلی
                            </button>
                            {onConfirm ? (
                                <button
                                    type="button"
                                    className="da-wizard__btn da-wizard__btn--danger"
                                    disabled={!stepValid || state.phase === 'submitting'}
                                    onClick={() => void submitAccountDeletion()}
                                >
                                    {state.phase === 'submitting' ? 'در حال حذف…' : 'حذف حساب'}
                                </button>
                            ) : (
                                <button
                                    type="button"
                                    className="da-wizard__btn da-wizard__btn--primary"
                                    disabled={!stepValid}
                                    onClick={() => goDeleteAccountStep(1)}
                                >
                                    بعدی
                                </button>
                            )}
                        </div>
                    </footer>
                ) : null}

                {(state.phase === 'empty' || state.phase === 'error') && (
                    <footer className="da-wizard__footer">
                        <div className="da-wizard__actions da-wizard__actions--single">
                            <button
                                type="button"
                                className="da-wizard__btn da-wizard__btn--ghost"
                                onClick={() => leaveDeleteAccountWizard()}
                            >
                                بازگشت به تنظیمات
                            </button>
                        </div>
                    </footer>
                )}
            </div>
        </section>
    );
}
