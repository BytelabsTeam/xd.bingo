import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useQueryClient } from '@tanstack/react-query';
import { aiOnboardingApi } from '@/api/ai-onboarding';
import { useAuth } from '@/hooks/useAuth';
import {
    buildDisplayMessages,
    extractPendingAssistantReplies,
    shouldRecoverEmptyTurn,
} from '@/lib/ai-onboarding-status';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import type { WelcomeChatMessage } from '@/lib/welcome-chat';
import type { AiOnboardingChatMessage, AiOnboardingStatus, Member } from '@/types/api';

const TYPING_DELAY_MS = 700;
const TYPING_CHAR_INTERVAL_MS = 22;

const MESSAGE_ID_OFFSET = 10_000;

function mapSessionMessages(sessionMessages: AiOnboardingChatMessage[]): WelcomeChatMessage[] {
    return sessionMessages.map((entry, index) => ({
        id: MESSAGE_ID_OFFSET + index + 1,
        role: entry.role === 'user' ? 'user' : 'assistant',
        userText: entry.role === 'user' && entry.content_type !== 'image' ? entry.content : undefined,
        userPhotoUrl: entry.role === 'user' && entry.content_type === 'image' ? entry.photo_url : undefined,
        assistantText: entry.role !== 'user' ? entry.content : undefined,
        created_at: new Date().toISOString(),
    }));
}

function isPhotoPhase(status: AiOnboardingStatus | null): boolean {
    if (!status) {
        return false;
    }

    // Never show the photo strip during match_preview (or any later phase).
    if (status.conversation_phase === 'match_preview'
        || status.conversation_phase === 'behavior_synthesis'
        || status.conversation_phase === 'confirm') {
        return false;
    }

    // Soft-accept (7.3.0): once any gallery photo exists and match preview is
    // still open, do not bounce back to photo — including face_detected=false.
    const hasPhotos = (status.photos?.length ?? 0) > 0;
    const matchPreviewPending = status.missing_requirements.includes('match_feedback');
    if (hasPhotos && matchPreviewPending) {
        return false;
    }

    if (status.photo_step_active === true || status.conversation_phase === 'photo') {
        return true;
    }

    if (status.photo_step_active === false) {
        return false;
    }

    return status.missing_requirements.some((key) =>
        ['profile_photo', 'primary_photo', 'primary_photo_face', 'primary_photo_analysis'].includes(key),
    );
}

interface UseAiOnboardingChatFlowOptions {
    enabled: boolean;
    onComplete: () => void;
}

export function useAiOnboardingChatFlow({ enabled, onComplete }: UseAiOnboardingChatFlowOptions) {
    const { t } = useTranslation();
    const queryClient = useQueryClient();
    const { refreshMember } = useAuth();
    const onCompleteRef = useRef(onComplete);
    onCompleteRef.current = onComplete;

    const idCounter = useRef(MESSAGE_ID_OFFSET + 100);

    const [status, setStatus] = useState<AiOnboardingStatus | null>(null);
    const [messages, setMessages] = useState<WelcomeChatMessage[]>([]);
    const [loading, setLoading] = useState(false);
    const [busy, setBusy] = useState(false);
    const [initialized, setInitialized] = useState(false);
    const [typingQueue, setTypingQueue] = useState<string[]>([]);
    const [typingMessage, setTypingMessage] = useState<WelcomeChatMessage | null>(null);
    const [locationConfirmDismissed, setLocationConfirmDismissed] = useState(false);
    const typingActiveRef = useRef(false);
    const typingGenerationRef = useRef(0);
    const typingTimerRef = useRef<{ timeout?: ReturnType<typeof setTimeout>; interval?: ReturnType<typeof setInterval> }>({});
    const statusRef = useRef<AiOnboardingStatus | null>(null);
    const sessionMessagesRef = useRef<AiOnboardingChatMessage[]>([]);

    const appendAssistantKey = useCallback((textKey: string, textParams?: Record<string, string>) => {
        setMessages((prev) => [
            ...prev,
            {
                id: idCounter.current++,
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
                id: idCounter.current++,
                role: 'user',
                userText,
                created_at: new Date().toISOString(),
            },
        ]);
    }, []);

    const clearTypingState = useCallback(() => {
        clearTimeout(typingTimerRef.current.timeout);
        clearInterval(typingTimerRef.current.interval);
        typingTimerRef.current = {};
        typingActiveRef.current = false;
        typingGenerationRef.current += 1;
        setTypingMessage(null);
        setTypingQueue([]);
    }, []);

    const logGeocodingDebug = useCallback((next: AiOnboardingStatus) => {
        if (next.geocoding_debug != null && next.geocoding_debug.length > 0) {
            console.info('[geocoding_debug]', next.geocoding_debug);
        }
    }, []);

    const syncFromStatus = useCallback(
        (next: AiOnboardingStatus) => {
            clearTypingState();
            setStatus(next);
            statusRef.current = next;
            sessionMessagesRef.current = next.messages;
            setMessages(mapSessionMessages(next.messages));
            idCounter.current = MESSAGE_ID_OFFSET + 100 + next.messages.length;

            if (next.awaiting_location_confirmation !== true && next.pending_location == null) {
                setLocationConfirmDismissed(false);
            }

            logGeocodingDebug(next);
        },
        [clearTypingState, logGeocodingDebug],
    );

    const queuePendingReplies = useCallback(
        (next: AiOnboardingStatus, pendingReplies: string[]) => {
            clearTypingState();
            setStatus(next);
            statusRef.current = next;
            sessionMessagesRef.current = next.messages;

            const displayMessages = buildDisplayMessages(next.messages, pendingReplies);
            setMessages(mapSessionMessages(displayMessages));
            idCounter.current = MESSAGE_ID_OFFSET + 100 + next.messages.length;

            if (next.awaiting_location_confirmation !== true && next.pending_location == null) {
                setLocationConfirmDismissed(false);
            }

            logGeocodingDebug(next);

            typingGenerationRef.current += 1;
            setTypingQueue(pendingReplies);
        },
        [clearTypingState, logGeocodingDebug],
    );

    useEffect(() => {
        if (typingQueue.length === 0 || typingActiveRef.current) {
            return;
        }

        typingActiveRef.current = true;
        const generation = typingGenerationRef.current;
        const text = typingQueue[0]!;
        const msgId = idCounter.current;

        setTypingMessage({
            id: msgId,
            role: 'assistant',
            assistantText: '',
            typing: true,
            created_at: new Date().toISOString(),
        });

        let chars = 0;

        typingTimerRef.current.timeout = setTimeout(() => {
            if (generation !== typingGenerationRef.current) {
                return;
            }

            typingTimerRef.current.interval = setInterval(() => {
                if (generation !== typingGenerationRef.current) {
                    clearInterval(typingTimerRef.current.interval);
                    return;
                }

                chars++;
                if (chars > text.length) {
                    clearInterval(typingTimerRef.current.interval);
                    idCounter.current++;
                    setMessages((prev) => [
                        ...prev,
                        {
                            id: msgId,
                            role: 'assistant',
                            assistantText: text,
                            created_at: new Date().toISOString(),
                        },
                    ]);
                    setTypingMessage(null);
                    typingActiveRef.current = false;
                    setTypingQueue((prev) => prev.slice(1));
                } else {
                    setTypingMessage((prev) =>
                        prev ? { ...prev, assistantText: text.slice(0, chars) } : null,
                    );
                }
            }, TYPING_CHAR_INTERVAL_MS);
        }, TYPING_DELAY_MS);

        return () => {
            if (generation !== typingGenerationRef.current) {
                clearTimeout(typingTimerRef.current.timeout);
                clearInterval(typingTimerRef.current.interval);
            }
        };
    }, [typingQueue]);

    const resolveErrorMessage = useCallback(
        (err: unknown): string => resolveApiErrorMessage(err, t),
        [t],
    );

    const completeOnboardingImmediately = useCallback(async () => {
        queryClient.setQueryData<Member | undefined>(['member'], (prev) =>
            prev ? { ...prev, onboarding_completed: true } : prev,
        );
        void queryClient.invalidateQueries({ queryKey: ['profile'] });
        onCompleteRef.current();
        void refreshMember();
    }, [queryClient, refreshMember]);

    const applyStatusUpdate = useCallback(
        async (
            next: AiOnboardingStatus,
            options: { allowRecovery?: boolean; previousStatus?: AiOnboardingStatus | null } = {},
        ): Promise<boolean> => {
            const previousStatus = options.previousStatus ?? statusRef.current;

            if (next.onboarding_completed || next.completed) {
                syncFromStatus(next);
                await completeOnboardingImmediately();
                return true;
            }

            const pendingReplies = extractPendingAssistantReplies(next);

            if (pendingReplies.length > 0) {
                queuePendingReplies(next, pendingReplies);
                return false;
            }

            syncFromStatus(next);

            if (
                options.allowRecovery !== false
                && shouldRecoverEmptyTurn(previousStatus, next)
            ) {
                const recovered = await aiOnboardingApi.status();
                if (recovered.onboarding_completed || recovered.completed) {
                    syncFromStatus(recovered);
                    await completeOnboardingImmediately();
                    return true;
                }

                if (recovered.session_id === next.session_id) {
                    return applyStatusUpdate(recovered, {
                        allowRecovery: false,
                        previousStatus: next,
                    });
                }
            }

            if (
                next.profile_text_synthesis_pending
                && !next.onboarding_completed
                && !next.completed
            ) {
                const refreshed = await aiOnboardingApi.status();
                if (refreshed.onboarding_completed || refreshed.completed) {
                    syncFromStatus(refreshed);
                    await completeOnboardingImmediately();
                    return true;
                }

                if (
                    refreshed.profile_text_synthesis_pending
                    && refreshed.session_id === next.session_id
                ) {
                    return applyStatusUpdate(refreshed, {
                        allowRecovery: false,
                        previousStatus: next,
                    });
                }
            }

            return false;
        },
        [completeOnboardingImmediately, queuePendingReplies, syncFromStatus],
    );

    const applyStatusUpdateRef = useRef(applyStatusUpdate);
    applyStatusUpdateRef.current = applyStatusUpdate;

    useEffect(() => {
        if (!enabled || initialized) {
            return;
        }

        let cancelled = false;

        void (async () => {
            setLoading(true);
            try {
                const existing = await aiOnboardingApi.status();
                if (cancelled) {
                    return;
                }

                if (existing.onboarding_completed) {
                    onCompleteRef.current();
                    return;
                }

                if (existing.profile_text_synthesis_pending) {
                    const drained = await aiOnboardingApi.status();
                    if (cancelled) {
                        return;
                    }
                    if (drained.onboarding_completed || drained.completed) {
                        onCompleteRef.current();
                        return;
                    }
                    await applyStatusUpdateRef.current(drained);
                    return;
                }

                const next =
                    !existing.session_id || existing.status !== 'InProgress'
                        ? await aiOnboardingApi.start()
                        : existing;

                if (cancelled) {
                    return;
                }

                await applyStatusUpdateRef.current(next);
            } catch (err) {
                if (!cancelled) {
                    appendAssistantKey('auth.chat.error', { message: resolveErrorMessage(err) });
                }
            } finally {
                if (!cancelled) {
                    setLoading(false);
                    setInitialized(true);
                }
            }
        })();

        return () => {
            cancelled = true;
        };
    }, [appendAssistantKey, enabled, initialized, resolveErrorMessage]);

    const handleUserMessage = useCallback(
        async (raw: string) => {
            const text = raw.trim();
            if (!text || busy || !enabled) {
                return;
            }

            if (status?.appearance_selection || status?.looking_for_options) {
                return;
            }

            if (status?.profile_text_synthesis_pending) {
                setBusy(true);
                try {
                    const refreshed = await aiOnboardingApi.status();
                    if (await applyStatusUpdate(refreshed)) {
                        return;
                    }
                } catch (err) {
                    appendAssistantKey('auth.chat.error', { message: resolveErrorMessage(err) });
                } finally {
                    setBusy(false);
                }

                return;
            }

            if (status?.conversation_phase === 'match_preview') {
                const preview = status.match_preview;
                const canContinueEmptyPool =
                    preview != null
                    && preview.candidates.length === 0
                    && preview.feedback.no_candidates === true
                    && !preview.feedback.completed;
                if (!canContinueEmptyPool) {
                    return;
                }
            }

            appendUser(text);
            setBusy(true);
            const previousStatus = statusRef.current;
            try {
                // Recover when start failed earlier (e.g. stale long-lived WS worker) so the
                // user is not stuck on onboarding.no_session after registration.
                if (!statusRef.current?.session_id || statusRef.current.status !== 'InProgress') {
                    const started = await aiOnboardingApi.start();
                    await applyStatusUpdate(started, { previousStatus });
                    return;
                }

                const next = await aiOnboardingApi.sendMessage(text);

                if (await applyStatusUpdate(next, { previousStatus })) {
                    return;
                }
            } catch (err) {
                appendAssistantKey('auth.chat.error', { message: resolveErrorMessage(err) });
            } finally {
                setBusy(false);
            }
        },
        [
            appendAssistantKey,
            appendUser,
            applyStatusUpdate,
            busy,
            enabled,
            resolveErrorMessage,
            status?.appearance_selection,
            status?.looking_for_options,
            status?.profile_text_synthesis_pending,
            status?.conversation_phase,
        ],
    );

    const handleAppearanceSelection = useCallback(
        async (ownTagIds: number[]) => {
            if (busy || !enabled || ownTagIds.length === 0 || !status?.appearance_selection) {
                return;
            }

            const labels = status.appearance_selection.options
                .filter((option) => ownTagIds.includes(option.own_tag_id))
                .map((option) => option.label);
            appendUser(labels.join('، ') || '·');
            setBusy(true);
            const previousStatus = statusRef.current;
            try {
                const next = await aiOnboardingApi.sendMessage('', ownTagIds);
                if (await applyStatusUpdate(next, { previousStatus })) {
                    return;
                }
            } catch (err) {
                appendAssistantKey('auth.chat.error', { message: resolveErrorMessage(err) });
            } finally {
                setBusy(false);
            }
        },
        [
            appendAssistantKey,
            appendUser,
            applyStatusUpdate,
            busy,
            enabled,
            resolveErrorMessage,
            status?.appearance_selection,
        ],
    );

    const handleLookingForSelection = useCallback(
        async (lookingFor: import('@/types/api').LookingFor) => {
            if (busy || !enabled || !status?.looking_for_options) {
                return;
            }

            const label = status.looking_for_options.options.find((option) => option.id === lookingFor)?.label;
            appendUser(label || lookingFor);
            setBusy(true);
            const previousStatus = statusRef.current;
            try {
                const next = await aiOnboardingApi.sendMessage('', undefined, lookingFor);
                if (await applyStatusUpdate(next, { previousStatus })) {
                    return;
                }
            } catch (err) {
                appendAssistantKey('auth.chat.error', { message: resolveErrorMessage(err) });
            } finally {
                setBusy(false);
            }
        },
        [
            appendAssistantKey,
            appendUser,
            applyStatusUpdate,
            busy,
            enabled,
            resolveErrorMessage,
            status?.looking_for_options,
        ],
    );

    const handlePhotoUpload = useCallback(
        async (file: File) => {
            if (busy || !enabled) {
                return;
            }

            setBusy(true);
            const previousStatus = statusRef.current;
            try {
                const result = await aiOnboardingApi.uploadPhoto(file, true);

                if (await applyStatusUpdate(result.status, { previousStatus })) {
                    return;
                }
            } catch (err) {
                appendAssistantKey('auth.chat.error', { message: resolveErrorMessage(err) });
            } finally {
                setBusy(false);
            }
        },
        [
            appendAssistantKey,
            busy,
            enabled,
            applyStatusUpdate,
            resolveErrorMessage,
        ],
    );

    const handleDeletePhoto = useCallback(
        async (photoId: number) => {
            if (busy || !enabled) {
                return;
            }

            setBusy(true);
            try {
                const result = await aiOnboardingApi.deletePhoto(photoId);
                syncFromStatus(result.status);
            } catch (err) {
                appendAssistantKey('auth.chat.error', { message: resolveErrorMessage(err) });
            } finally {
                setBusy(false);
            }
        },
        [appendAssistantKey, busy, enabled, resolveErrorMessage, syncFromStatus],
    );

    const handleSetPrimaryPhoto = useCallback(
        async (photoId: number) => {
            if (busy || !enabled) {
                return;
            }

            setBusy(true);
            const previousStatus = statusRef.current;
            try {
                const result = await aiOnboardingApi.setPrimaryPhoto(photoId);

                if (await applyStatusUpdate(result.status, { previousStatus })) {
                    return;
                }
            } catch (err) {
                appendAssistantKey('auth.chat.error', { message: resolveErrorMessage(err) });
            } finally {
                setBusy(false);
            }
        },
        [appendAssistantKey, busy, enabled, applyStatusUpdate, resolveErrorMessage],
    );

    const handleComplete = useCallback(async () => {
        if (busy || !enabled) {
            return;
        }

        setBusy(true);
        try {
            const next = await aiOnboardingApi.complete();
            await applyStatusUpdate(next);
        } catch (err) {
            appendAssistantKey('auth.chat.error', { message: resolveErrorMessage(err) });
        } finally {
            setBusy(false);
        }
    }, [appendAssistantKey, busy, enabled, applyStatusUpdate, resolveErrorMessage]);

    const handleMatchFeedback = useCallback(
        async (candidateId: number, liked: boolean, reason = '') => {
            if (busy || !enabled) {
                return;
            }

            setBusy(true);
            const previousStatus = statusRef.current;
            try {
                const next = await aiOnboardingApi.submitMatchFeedback(candidateId, liked, reason);

                if (await applyStatusUpdate(next, { previousStatus })) {
                    return;
                }
            } catch (err) {
                appendAssistantKey('auth.chat.error', { message: resolveErrorMessage(err) });
            } finally {
                setBusy(false);
            }
        },
        [appendAssistantKey, busy, enabled, applyStatusUpdate, resolveErrorMessage],
    );

    const handleSkipPhoto = useCallback(async () => {
        if (busy || !enabled) {
            return;
        }

        setBusy(true);
        const previousStatus = statusRef.current;
        try {
            const next = await aiOnboardingApi.skipPhoto();

            if (await applyStatusUpdate(next, { previousStatus })) {
                return;
            }
        } catch (err) {
            appendAssistantKey('auth.chat.error', { message: resolveErrorMessage(err) });
        } finally {
            setBusy(false);
        }
    }, [appendAssistantKey, busy, enabled, applyStatusUpdate, resolveErrorMessage]);

    useEffect(() => {
        if (
            !enabled
            || !status?.profile_text_synthesis_pending
            || status.onboarding_completed
            || status.completed
        ) {
            return;
        }

        let cancelled = false;

        const drain = async () => {
            try {
                const next = await aiOnboardingApi.status();
                if (cancelled) {
                    return;
                }

                await applyStatusUpdate(next, { allowRecovery: false });
            } catch {
                // ignore — interval will retry
            }
        };

        void drain();

        const intervalId = window.setInterval(() => {
            void drain();
        }, 2000);

        return () => {
            cancelled = true;
            window.clearInterval(intervalId);
        };
    }, [
        enabled,
        applyStatusUpdate,
        status?.profile_text_synthesis_pending,
        status?.completed,
        status?.onboarding_completed,
    ]);

    const matchPreview = status?.match_preview ?? null;
    const matchPreviewPhase = status?.conversation_phase === 'match_preview';
    const profileTextSynthesisPending = status?.profile_text_synthesis_pending === true;
    const behaviorSynthesisStepActive = status?.conversation_phase === 'behavior_synthesis';
    const matchPreviewNoCandidates =
        matchPreviewPhase
        && matchPreview != null
        && matchPreview.candidates.length === 0
        && matchPreview.feedback.no_candidates === true
        && !matchPreview.feedback.completed;
    const matchPreviewActive =
        matchPreviewPhase
        && matchPreview != null
        && matchPreview.candidates.length > 0
        && !matchPreview.feedback.completed;

    const currentMatchCandidate = useMemo(() => {
        if (!matchPreviewActive || matchPreview == null) {
            return null;
        }

        return matchPreview.candidates[matchPreview.feedback.current_index] ?? null;
    }, [matchPreviewActive, matchPreview]);

    const awaitingLocationConfirmation =
        !locationConfirmDismissed && status?.awaiting_location_confirmation === true;
    const photoPhaseActive = isPhotoPhase(status);
    const appearanceSelection = status?.appearance_selection ?? null;
    const lookingForOptions = status?.looking_for_options ?? null;
    const composerPlaceholder = appearanceSelection || lookingForOptions
        ? t('onboarding.appearanceContinue')
        : matchPreviewNoCandidates
            ? t('onboarding.matchPreview.continuePlaceholder')
            : matchPreviewPhase
                ? t('onboarding.matchPreview.composerDisabled')
                : t('onboarding.messagePlaceholder');
    const composerDisabled =
        busy
        || (loading && messages.length === 0)
        || awaitingLocationConfirmation
        || appearanceSelection != null
        || lookingForOptions != null
        || (profileTextSynthesisPending && behaviorSynthesisStepActive)
        || (matchPreviewPhase && !matchPreviewNoCandidates);
    const canAttachPhoto = photoPhaseActive && !busy;
    const canSkipPhoto = false; // contract 7.3.0: photo step is never skippable
    const canFinish =
        (status?.missing_requirements?.length ?? 1) === 0
        && !profileTextSynthesisPending
        && !status?.onboarding_completed
        && !status?.completed;

    const quickReplies = useMemo(
        () => (status?.quick_replies ?? []).filter((id): id is 'yes' | 'no' | 'ok' =>
            id === 'yes' || id === 'no' || id === 'ok',
        ),
        [status?.quick_replies],
    );

    const handleQuickReply = useCallback(
        (replyId: 'yes' | 'no' | 'ok') => {
            if (status?.awaiting_location_confirmation === true) {
                setLocationConfirmDismissed(true);
            }

            const labelKey =
                replyId === 'yes'
                    ? status?.awaiting_location_confirmation === true
                        ? 'auth.chat.quickReplyCorrect'
                        : 'auth.chat.quickReplyYes'
                    : replyId === 'no'
                        ? 'auth.chat.quickReplyNo'
                        : 'auth.chat.quickReplyOk';
            void handleUserMessage(t(labelKey));
        },
        [handleUserMessage, status?.awaiting_location_confirmation, t],
    );

    const missingRequirements = useMemo(() => {
        const keys = status?.missing_requirements ?? [];
        const photoKeys = new Set([
            'profile_photo',
            'primary_photo',
            'primary_photo_face',
            'primary_photo_analysis',
        ]);
        // Soft-accept: once any gallery photo exists, never surface photo keys as
        // unmet — that banner made no-face uploads look like the photo step again.
        if ((status?.photos?.length ?? 0) > 0) {
            return keys.filter((key) => !photoKeys.has(key));
        }

        return keys;
    }, [status?.missing_requirements, status?.photos?.length]);

    return {
        messages,
        typingMessage,
        status,
        loading,
        busy,
        composerPlaceholder,
        composerDisabled,
        canAttachPhoto,
        canSkipPhoto,
        photoPhaseActive,
        awaitingLocationConfirmation,
        missingRequirements,
        canFinish,
        quickReplies,
        handleQuickReply,
        handleUserMessage,
        handleAppearanceSelection,
        appearanceSelection,
        handleLookingForSelection,
        lookingForOptions,
        handlePhotoUpload,
        handleDeletePhoto,
        handleSetPrimaryPhoto,
        handleSkipPhoto,
        handleComplete,
        matchPreview,
        matchPreviewActive,
        matchPreviewNoCandidates,
        profileTextSynthesisPending,
        behaviorSynthesisStepActive,
        currentMatchCandidate,
        handleMatchFeedback,
    };
}
