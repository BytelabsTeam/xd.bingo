import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { TOKEN_USER_KEY } from '@/platform/api/endpoints';
import { apiRequest } from '@/platform/api/client';
import {
    clearStartedFlag,
    fullRestartOnboarding,
    hasBaseDataCollected,
    importMixedOnboardingPhotos,
    isChatSessionActive,
    resolveTagRestartState,
    resumeOnboardingSession,
} from './onboardingController';
import { useOnboardingStore } from '../state/onboardingStore';

function createMemoryStorage(): Storage {
    const map = new Map<string, string>();
    return {
        get length() {
            return map.size;
        },
        clear: () => map.clear(),
        getItem: (key: string) => map.get(key) ?? null,
        key: (index: number) => [...map.keys()][index] ?? null,
        removeItem: (key: string) => {
            map.delete(key);
        },
        setItem: (key: string, value: string) => {
            map.set(key, value);
        },
    };
}

vi.mock('@/platform/api/client', () => ({
    apiRequest: vi.fn(),
    apiUploadForm: vi.fn(),
    ApiError: class extends Error {
        status: number;
        data?: unknown;
        constructor(message: string, status: number, data?: unknown) {
            super(message);
            this.status = status;
            this.data = data;
        }
    },
}));

function photoPhaseStatus(photos: Array<{ id: number; is_primary?: boolean; face_detected?: boolean | null }> = []) {
    return {
        session_id: 9,
        status: 'InProgress',
        onboarding_completed: false,
        conversation_phase: 'photo',
        missing_requirements: photos.length > 0 ? [] : ['profile_photo'],
        messages: [],
        last_reply: null,
        pending_location: null,
        awaiting_location_confirmation: false,
        quick_replies: [],
        nearby_match_estimate: null,
        photos,
        photo_step_active: true,
        photo_skippable: true,
        photo_skipped: false,
        max_photos: 6,
        behavior_synthesis_pending: false,
        profile_text_synthesis_pending: false,
        match_preview: null,
        tags: { self: [], desired: [] },
    };
}

describe('onboarding device flags', () => {
    let local: Storage;
    let session: Storage;

    beforeEach(() => {
        local = createMemoryStorage();
        session = createMemoryStorage();
        vi.stubGlobal('localStorage', local);
        vi.stubGlobal('sessionStorage', session);
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('scopes chat session resume by Telegram user id', () => {
        session.setItem('ai_ob_chat_active:user-a', '1');
        session.setItem('ai_ob_chat_active', '1'); // legacy — ignored

        expect(isChatSessionActive('user-a')).toBe(true);
        expect(isChatSessionActive('user-b')).toBe(false);
        expect(isChatSessionActive('')).toBe(false);
    });

    it('clearStartedFlag does not touch another user chat session', () => {
        session.setItem('ai_ob_chat_active:user-a', '1');
        session.setItem('ai_ob_chat_active:user-b', '1');
        local.setItem('ai_onboarding_base_data:user-a', '1');

        clearStartedFlag('user-a');

        expect(hasBaseDataCollected('user-a')).toBe(false);
        expect(isChatSessionActive('user-a')).toBe(false);
        expect(isChatSessionActive('user-b')).toBe(true);
    });

    it('ignores legacy bare ai_ob_chat_active key', () => {
        session.setItem(TOKEN_USER_KEY, 'user-a');
        session.setItem('ai_ob_chat_active', '1');
        expect(isChatSessionActive('user-a')).toBe(false);
    });
});

describe('resolveTagRestartState', () => {
    it('returns available when restart quota is unused and onboarding is complete', () => {
        expect(resolveTagRestartState({
            onboarding_completed: true,
            onboarding_tag_restart_available: true,
            onboarding_tag_restart_used_at: null,
        })).toEqual({ available: true, disabledReason: null });
    });

    it('returns inProgress when restart is mid-flight', () => {
        expect(resolveTagRestartState({
            onboarding_completed: false,
            onboarding_tag_restart_available: false,
            onboarding_tag_restart_used_at: '2026-07-14T12:00:00Z',
        })).toEqual({ available: false, disabledReason: 'inProgress' });
    });

    it('returns used when quota is consumed', () => {
        expect(resolveTagRestartState({
            onboarding_completed: true,
            onboarding_tag_restart_available: false,
            onboarding_tag_restart_used_at: '2026-07-14T12:00:00Z',
        })).toEqual({ available: false, disabledReason: 'used' });
    });
});

describe('resumeOnboardingSession', () => {
    const webApp = { initDataUnsafe: { user: { id: 1 } } } as never;
    let local: Storage;

    beforeEach(() => {
        local = createMemoryStorage();
        vi.stubGlobal('localStorage', local);
        vi.stubGlobal('sessionStorage', createMemoryStorage());
        vi.mocked(apiRequest).mockReset();
        useOnboardingStore.setState({
            view: 'splash',
            status: null,
            error: '',
        });
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('resumes in-progress tag_restart without POST /start', async () => {
        vi.mocked(apiRequest).mockResolvedValueOnce({
            session_id: 42,
            status: 'InProgress',
            session_kind: 'tag_restart',
            onboarding_completed: false,
            conversation_phase: 'self_tags_block_1',
            missing_requirements: ['self_tags_block_1'],
            messages: [{ role: 'assistant', content: 'سلام' }],
            last_reply: null,
            pending_location: null,
            awaiting_location_confirmation: false,
            quick_replies: [],
            nearby_match_estimate: null,
            photos: [],
            photo_step_active: false,
            photo_skippable: false,
            photo_skipped: false,
            behavior_synthesis_pending: false,
            profile_text_synthesis_pending: false,
            match_preview: null,
            tags: { self: [], desired: [] },
        });

        localStorage.setItem('ai_onboarding_base_data:user-a', '1');

        await resumeOnboardingSession(webApp, 'user-a');

        expect(apiRequest).toHaveBeenCalledWith('/status', expect.any(Object), expect.any(String));
        expect(apiRequest).not.toHaveBeenCalledWith('/start', expect.any(Object), expect.any(String));
        expect(useOnboardingStore.getState().view).toBe('chat');
    });
});

describe('fullRestartOnboarding', () => {
    const webApp = { initDataUnsafe: { user: { id: 1 } } } as never;
    let local: Storage;
    let session: Storage;

    beforeEach(() => {
        local = createMemoryStorage();
        session = createMemoryStorage();
        vi.stubGlobal('localStorage', local);
        vi.stubGlobal('sessionStorage', session);
        vi.mocked(apiRequest).mockReset();
        useOnboardingStore.setState({
            view: 'chat',
            status: {
                session_id: 99,
                status: 'InProgress',
                session_kind: 'admin_forced',
                onboarding_completed: false,
                messages: [{ role: 'assistant', content: 'stale' }],
            } as never,
            error: 'old',
            coreStartMessageCount: 3,
        });
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('clears local flags and lands on splash without resuming chat', async () => {
        vi.mocked(apiRequest).mockResolvedValueOnce({
            session_id: null,
            status: null,
            onboarding_completed: false,
            messages: [],
            session_kind: 'initial',
        });

        local.setItem('ai_onboarding_base_data:user-a', '1');
        session.setItem('ai_ob_chat_active:user-a', '1');
        session.setItem('ai_ob_tag_restart', '1');
        session.setItem('nahsenas_profile_handoff:user-a', JSON.stringify({ user_id: 1 }));

        useOnboardingStore.setState({
            telegramPhotoStatus: 'available',
            telegramPhotoPreviews: [{ index: 0, url: 'https://example.com/p.jpg' }] as never,
            retryAction: { kind: 'send_text', message: 'hi' },
            retryErrorDebug: 'debug',
            howItWorksOpen: true,
            optimisticUserMessage: 'stale',
            photoBusy: true,
        });

        await fullRestartOnboarding(webApp, 'user-a');

        expect(apiRequest).toHaveBeenCalledWith('/full-restart', expect.any(Object), expect.any(String));
        expect(apiRequest).not.toHaveBeenCalledWith('/status', expect.any(Object), expect.any(String));
        expect(apiRequest).not.toHaveBeenCalledWith('/start', expect.any(Object), expect.any(String));
        expect(hasBaseDataCollected('user-a')).toBe(false);
        expect(isChatSessionActive('user-a')).toBe(false);
        expect(session.getItem('ai_ob_tag_restart')).toBeNull();
        expect(session.getItem('nahsenas_profile_handoff:user-a')).toBeNull();
        expect(useOnboardingStore.getState().view).toBe('splash');
        expect(useOnboardingStore.getState().status).toBeNull();
        expect(useOnboardingStore.getState().coreStartMessageCount).toBe(0);
        expect(useOnboardingStore.getState().telegramPhotoStatus).toBe('unchecked');
        expect(useOnboardingStore.getState().telegramPhotoPreviews).toEqual([]);
        expect(useOnboardingStore.getState().retryAction).toBeNull();
        expect(useOnboardingStore.getState().retryErrorDebug).toBeNull();
        expect(useOnboardingStore.getState().howItWorksOpen).toBe(false);
        expect(useOnboardingStore.getState().optimisticUserMessage).toBeNull();
        expect(useOnboardingStore.getState().photoBusy).toBe(false);
        expect(useOnboardingStore.getState().lastPhotoFaceRejectCount).toBe(0);
    });
});

describe('importMixedOnboardingPhotos partial reject', () => {
    const webApp = { initDataUnsafe: { user: { id: 1 } } } as never;

    beforeEach(() => {
        vi.stubGlobal('localStorage', createMemoryStorage());
        vi.stubGlobal('sessionStorage', createMemoryStorage());
        vi.mocked(apiRequest).mockReset();
        useOnboardingStore.setState({
            view: 'chat',
            status: photoPhaseStatus() as never,
            error: '',
            photoBusy: false,
            telegramPhotoStatus: 'available',
            telegramPhotoPreviews: [
                { index: 0, preview_data_url: 'data:image/jpeg;base64,aa' },
                { index: 1, preview_data_url: 'data:image/jpeg;base64,bb' },
                { index: 2, preview_data_url: 'data:image/jpeg;base64,cc' },
            ],
            lastPhotoFaceRejectCount: 0,
            retryAction: null,
        });
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('applies Core status on import even when a leftover rejected[] is present', async () => {
        const acceptedStatus = {
            ...photoPhaseStatus([
                { id: 10, is_primary: true, face_detected: true },
            ]),
            conversation_phase: 'match_preview',
            pending_replies: ['مرحله بعد'],
        };

        vi.mocked(apiRequest).mockResolvedValueOnce({
            imported: true,
            photos: [{ id: 10, is_primary: true, face_detected: true }],
            rejected: [
                { index: 1, reason: 'no_face_detected' },
            ],
            status: acceptedStatus,
        });

        const result = await importMixedOnboardingPhotos(webApp, [2, 0], []);

        expect(result).toEqual({
            submittedTelegramIndices: [0, 2],
            rejectedTelegramIndices: [2],
            rejectedLocalIndexes: [],
            hadRejections: true,
            importedAnything: true,
            keepAcceptedInPicker: false,
        });
        expect(useOnboardingStore.getState().telegramPhotoPreviews.map((p) => p.index)).toEqual([0, 1]);
        expect(useOnboardingStore.getState().lastPhotoFaceRejectCount).toBe(0);
        expect(useOnboardingStore.getState().status?.photos).toHaveLength(1);
        expect(useOnboardingStore.getState().status?.conversation_phase).toBe('match_preview');
        expect(useOnboardingStore.getState().error).toContain('ذخیره نشد');
        expect(apiRequest).toHaveBeenCalledWith(
            '/photos/telegram-import',
            expect.objectContaining({
                body: JSON.stringify({ indices: [0, 2] }),
            }),
            expect.any(String),
        );
    });

    it('soft-accepts onboarding photos without a face preflight block', async () => {
        const acceptedStatus = photoPhaseStatus([
            { id: 11, is_primary: false, face_detected: false },
        ]);

        vi.mocked(apiRequest).mockResolvedValueOnce({
            imported: true,
            photos: [{ id: 11, is_primary: false, face_detected: false }],
            rejected: [],
            status: {
                ...acceptedStatus,
                primary_face_ready: false,
            },
        });

        const result = await importMixedOnboardingPhotos(webApp, [0, 1], []);

        expect(result).toEqual({
            submittedTelegramIndices: [0, 1],
            rejectedTelegramIndices: [],
            rejectedLocalIndexes: [],
            hadRejections: false,
            importedAnything: true,
            keepAcceptedInPicker: false,
        });
        expect(useOnboardingStore.getState().status?.photos).toHaveLength(1);
        expect(useOnboardingStore.getState().status?.primary_face_ready).toBe(false);
        expect(useOnboardingStore.getState().error).toBe('');
    });

    it('treats failed persist as an error without silent success', async () => {
        vi.mocked(apiRequest).mockResolvedValueOnce({
            imported: false,
            photos: [],
            rejected: [],
        });

        const result = await importMixedOnboardingPhotos(webApp, [0, 1], []);

        expect(result).toBeNull();
        expect(useOnboardingStore.getState().error).toContain('وارد نشد');
    });
});
