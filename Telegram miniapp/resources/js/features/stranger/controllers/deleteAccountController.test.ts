import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const apiGet = vi.hoisted(() => vi.fn());
const apiRequest = vi.hoisted(() => vi.fn());
const clearAuthToken = vi.hoisted(() => vi.fn());
const showScreen = vi.hoisted(() => vi.fn());
const goBack = vi.hoisted(() => vi.fn());
const setOverlayLeaveGuard = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
const resetClientSessionState = vi.hoisted(() => vi.fn());
const close = vi.hoisted(() => vi.fn());

vi.mock('@/platform/api/client', () => ({
    ApiError: class ApiError extends Error {
        status: number;
        data: unknown;
        code?: string;
        constructor(message: string, status: number, data?: unknown, code?: string) {
            super(message);
            this.status = status;
            this.data = data;
            this.code = code;
        }
    },
    apiGet,
    apiRequest,
    clearAuthToken,
}));

vi.mock('./navigationController', () => ({
    showScreen,
    goBack,
    setOverlayLeaveGuard,
}));

vi.mock('@/platform/lib/sessionReset', () => ({
    resetClientSessionState,
}));

vi.mock('@/platform/telegram/mockTelegramWebApp', () => ({
    resolveTelegramWebApp: () => ({ close }),
}));

vi.mock('../state/strangerStore', () => ({
    useStrangerStore: {
        getState: () => ({ showToast }),
    },
}));

import {
    __resetDeleteAccountForTests,
    beginDeletionSurvey,
    getDeleteAccountState,
    goDeleteAccountStep,
    isCurrentStepValid,
    isOnConfirmationStep,
    loadDeletionSurvey,
    openDeleteAccount,
    setAnswerDraft,
    setConfirmation,
    submitAccountDeletion,
} from './deleteAccountController';

const survey = {
    confirmation_phrase: 'حذف',
    questions: [
        {
            id: 1,
            prompt_fa: 'دلیل؟',
            type: 'SingleChoice' as const,
            sort_order: 0,
            scale_min: null,
            scale_max: null,
            options: [
                { id: 10, label_fa: 'الف', sort_order: 0 },
                { id: 11, label_fa: 'ب', sort_order: 1 },
            ],
        },
        {
            id: 2,
            prompt_fa: 'توضیح',
            type: 'FreeText' as const,
            sort_order: 1,
            scale_min: null,
            scale_max: null,
            options: [],
        },
    ],
};

describe('deleteAccountController', () => {
    beforeEach(() => {
        __resetDeleteAccountForTests();
        apiGet.mockReset();
        apiRequest.mockReset();
        clearAuthToken.mockReset();
        showScreen.mockReset();
        goBack.mockReset();
        setOverlayLeaveGuard.mockReset();
        showToast.mockReset();
        resetClientSessionState.mockReset();
        close.mockReset();
    });

    afterEach(() => {
        __resetDeleteAccountForTests();
    });

    it('opens screen and loads survey into intro', async () => {
        apiGet.mockResolvedValueOnce(survey);
        openDeleteAccount();
        expect(showScreen).toHaveBeenCalledWith('delete-account');
        await vi.waitFor(() => expect(getDeleteAccountState().phase).toBe('intro'));
        expect(getDeleteAccountState().survey?.questions).toHaveLength(2);
    });

    it('blocks delete when survey is empty', async () => {
        apiGet.mockResolvedValueOnce({ confirmation_phrase: 'حذف', questions: [] });
        await loadDeletionSurvey();
        expect(getDeleteAccountState().phase).toBe('empty');
    });

    it('requires answer before next and reaches confirmation', async () => {
        apiGet.mockResolvedValueOnce(survey);
        await loadDeletionSurvey();
        beginDeletionSurvey();
        expect(getDeleteAccountState().phase).toBe('wizard');
        expect(isCurrentStepValid()).toBe(false);
        setAnswerDraft(1, { option_ids: [10] });
        expect(isCurrentStepValid()).toBe(true);
        goDeleteAccountStep(1);
        expect(getDeleteAccountState().stepIndex).toBe(1);
        setAnswerDraft(2, { free_text: 'کند بود' });
        goDeleteAccountStep(1);
        expect(isOnConfirmationStep()).toBe(true);
        expect(isCurrentStepValid()).toBe(false);
        setConfirmation('حذف');
        expect(isCurrentStepValid()).toBe(true);
    });

    it('submits delete and enters farewell', async () => {
        apiGet.mockResolvedValueOnce(survey);
        await loadDeletionSurvey();
        beginDeletionSurvey();
        setAnswerDraft(1, { option_ids: [10] });
        goDeleteAccountStep(1);
        setAnswerDraft(2, { free_text: 'کند بود' });
        goDeleteAccountStep(1);
        setConfirmation('حذف');
        apiRequest.mockResolvedValueOnce({
            account_status: 'Deleted',
            deleted_at: '2026-09-15T10:00:00+00:00',
            deletion_reason: 'self_delete',
        });
        await submitAccountDeletion();
        expect(apiRequest).toHaveBeenCalledWith(
            '/account/delete',
            expect.objectContaining({ method: 'POST' }),
        );
        expect(clearAuthToken).toHaveBeenCalled();
        expect(resetClientSessionState).toHaveBeenCalled();
        expect(getDeleteAccountState().phase).toBe('farewell');
    });
});
