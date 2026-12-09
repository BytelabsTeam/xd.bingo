import { ApiError, apiGet, apiRequest, clearAuthToken } from '@/platform/api/client';
import type {
    AccountDeletionAnswerInput,
    AccountDeletionQuestion,
    AccountDeletionResult,
    AccountDeletionSurvey,
} from '@/platform/api/types';
import { resetClientSessionState } from '@/platform/lib/sessionReset';
import { resolveTelegramWebApp } from '@/platform/telegram/mockTelegramWebApp';
import { useStrangerStore } from '../state/strangerStore';
import { goBack, setOverlayLeaveGuard, showScreen } from './navigationController';

export type DeleteAccountPhase = 'loading' | 'empty' | 'error' | 'intro' | 'wizard' | 'submitting' | 'farewell';

export type DeleteAccountAnswerDraft = {
    option_ids?: number[];
    free_text?: string;
    scale_value?: number;
};

export type DeleteAccountState = {
    phase: DeleteAccountPhase;
    survey: AccountDeletionSurvey | null;
    stepIndex: number;
    answers: Record<number, DeleteAccountAnswerDraft>;
    confirmation: string;
    errorMessage: string;
};

const DEFAULT_STATE: DeleteAccountState = {
    phase: 'loading',
    survey: null,
    stepIndex: 0,
    answers: {},
    confirmation: '',
    errorMessage: '',
};

let state: DeleteAccountState = { ...DEFAULT_STATE, answers: {} };
const listeners = new Set<() => void>();

function emit(): void {
    listeners.forEach((l) => l());
}

function setState(patch: Partial<DeleteAccountState>): void {
    state = { ...state, ...patch };
    emit();
}

export function getDeleteAccountState(): DeleteAccountState {
    return state;
}

export function subscribeDeleteAccount(listener: () => void): () => void {
    listeners.add(listener);
    return () => listeners.delete(listener);
}

export function closeMiniApp(): void {
    resolveTelegramWebApp().close();
}

function sortedQuestions(survey: AccountDeletionSurvey | null): AccountDeletionQuestion[] {
    if (!survey) {
        return [];
    }
    return [...survey.questions].sort((a, b) => a.sort_order - b.sort_order);
}

export function getWizardStepCount(): number {
    const questions = sortedQuestions(state.survey);
    // questions + confirmation step
    return Math.max(1, questions.length + 1);
}

export function isOnConfirmationStep(): boolean {
    const questions = sortedQuestions(state.survey);
    return state.stepIndex >= questions.length;
}

export function getCurrentQuestion(): AccountDeletionQuestion | null {
    const questions = sortedQuestions(state.survey);
    if (state.stepIndex < 0 || state.stepIndex >= questions.length) {
        return null;
    }
    return questions[state.stepIndex] ?? null;
}

function defaultScaleValue(question: AccountDeletionQuestion): number {
    const min = question.scale_min ?? 1;
    const max = question.scale_max ?? 5;
    return Math.round((min + max) / 2);
}

function ensureAnswerDefaults(questions: AccountDeletionQuestion[]): Record<number, DeleteAccountAnswerDraft> {
    const next: Record<number, DeleteAccountAnswerDraft> = { ...state.answers };
    for (const q of questions) {
        if (next[q.id]) {
            continue;
        }
        if (q.type === 'Scale') {
            next[q.id] = { scale_value: defaultScaleValue(q) };
        } else if (q.type === 'FreeText') {
            next[q.id] = { free_text: '' };
        } else {
            next[q.id] = { option_ids: [] };
        }
    }
    return next;
}

export function resetDeleteAccountState(): void {
    state = { ...DEFAULT_STATE, answers: {} };
    emit();
}

export function openDeleteAccount(): void {
    resetDeleteAccountState();
    showScreen('delete-account');
    void loadDeletionSurvey();
}

export async function loadDeletionSurvey(): Promise<void> {
    setState({ phase: 'loading', errorMessage: '', survey: null, stepIndex: 0 });
    try {
        const survey = await apiGet<AccountDeletionSurvey>('/account/deletion-survey');
        const questions = [...(survey.questions ?? [])].sort((a, b) => a.sort_order - b.sort_order);
        if (questions.length === 0) {
            setState({
                phase: 'empty',
                survey: { ...survey, questions },
                answers: {},
            });
            return;
        }
        setState({
            phase: 'intro',
            survey: { ...survey, questions },
            answers: ensureAnswerDefaults(questions),
            stepIndex: 0,
            confirmation: '',
        });
    } catch (err) {
        const message = err instanceof Error ? err.message : 'بارگذاری پرسشنامه نشد';
        setState({ phase: 'error', errorMessage: message });
    }
}

/** Leave the irreversible-notice intro and start answering questions. */
export function beginDeletionSurvey(): void {
    if (state.phase !== 'intro' || !state.survey?.questions.length) {
        return;
    }
    setState({ phase: 'wizard', stepIndex: 0 });
}

/** From first survey question, return to the intro notice. */
export function returnToDeletionIntro(): void {
    if (state.phase !== 'wizard') {
        return;
    }
    setState({ phase: 'intro', stepIndex: 0 });
}

export function setAnswerDraft(questionId: number, draft: DeleteAccountAnswerDraft): void {
    setState({
        answers: {
            ...state.answers,
            [questionId]: { ...state.answers[questionId], ...draft },
        },
    });
}

export function setConfirmation(value: string): void {
    setState({ confirmation: value });
}

export function isCurrentStepValid(): boolean {
    if (state.phase !== 'wizard' && state.phase !== 'submitting') {
        return false;
    }
    if (isOnConfirmationStep()) {
        const phrase = state.survey?.confirmation_phrase?.trim() ?? 'حذف';
        return state.confirmation.trim() === phrase;
    }
    const question = getCurrentQuestion();
    if (!question) {
        return false;
    }
    const draft = state.answers[question.id];
    if (!draft) {
        return false;
    }
    if (question.type === 'SingleChoice') {
        return (draft.option_ids?.length ?? 0) === 1;
    }
    if (question.type === 'MultiChoice') {
        return (draft.option_ids?.length ?? 0) >= 1;
    }
    if (question.type === 'FreeText') {
        const text = draft.free_text?.trim() ?? '';
        return text.length > 0 && text.length <= 1000;
    }
    if (question.type === 'Scale') {
        const min = question.scale_min ?? 1;
        const max = question.scale_max ?? 5;
        const value = draft.scale_value;
        return typeof value === 'number' && Number.isInteger(value) && value >= min && value <= max;
    }
    return false;
}

export function goDeleteAccountStep(delta: number): void {
    if (state.phase !== 'wizard') {
        return;
    }
    const maxIndex = getWizardStepCount() - 1;
    const next = Math.min(maxIndex, Math.max(0, state.stepIndex + delta));
    if (delta > 0 && !isCurrentStepValid()) {
        return;
    }
    setState({ stepIndex: next });
}

function buildAnswersPayload(): AccountDeletionAnswerInput[] {
    const questions = sortedQuestions(state.survey);
    return questions.map((q) => {
        const draft = state.answers[q.id] ?? {};
        if (q.type === 'FreeText') {
            return { question_id: q.id, free_text: (draft.free_text ?? '').trim() };
        }
        if (q.type === 'Scale') {
            return { question_id: q.id, scale_value: draft.scale_value ?? defaultScaleValue(q) };
        }
        return { question_id: q.id, option_ids: draft.option_ids ?? [] };
    });
}

function mapDeleteError(err: unknown): string {
    if (err instanceof ApiError) {
        const code = err.code ?? (typeof err.data === 'object' && err.data && 'code' in err.data
            ? String((err.data as { code?: unknown }).code ?? '')
            : '');
        if (code === 'account.deletion_confirmation_invalid') {
            return 'عبارت تأیید درست نیست. دقیقاً همان عبارت خواسته‌شده را بنویس.';
        }
        if (code === 'account.deletion_survey_incomplete') {
            return 'همهٔ سوالات پرسشنامه باید پاسخ داده شوند.';
        }
        if (code === 'account.deletion_survey_invalid_answer') {
            return 'یکی از پاسخ‌ها معتبر نیست. لطفاً بررسی کن و دوباره بفرست.';
        }
        if (code === 'account.deleted') {
            return 'این حساب قبلاً حذف شده است.';
        }
        return err.message || 'حذف حساب انجام نشد';
    }
    return err instanceof Error ? err.message : 'حذف حساب انجام نشد';
}

export async function submitAccountDeletion(): Promise<void> {
    if (state.phase === 'submitting') {
        return;
    }
    if (state.phase !== 'wizard' || !isOnConfirmationStep() || !isCurrentStepValid()) {
        return;
    }
    setState({ phase: 'submitting' });
    try {
        await apiRequest<AccountDeletionResult>('/account/delete', {
            method: 'POST',
            body: JSON.stringify({
                confirmation: state.confirmation.trim(),
                answers: buildAnswersPayload(),
            }),
        });
        clearAuthToken();
        resetClientSessionState();
        setOverlayLeaveGuard(() => {
            closeMiniApp();
            return false;
        });
        setState({ phase: 'farewell' });
    } catch (err) {
        setState({ phase: 'wizard' });
        useStrangerStore.getState().showToast(mapDeleteError(err), 'error');
    }
}

/** Leave wizard back to Settings — discard answers. */
export function leaveDeleteAccountWizard(): void {
    setOverlayLeaveGuard(null);
    resetDeleteAccountState();
    goBack();
}

export function __resetDeleteAccountForTests(): void {
    resetDeleteAccountState();
}
