import { useCallback, useEffect, useRef, useState } from 'react';
import { ensureAuthenticated, syncDevAuthWithCurrentUser } from '@/platform/api/client';
import { notifyBotSessionOpen } from '@/platform/api/sessionOpen';
import { routes } from '@/platform/api/endpoints';
import {
    isTagRestartSessionActive,
    setPostOnboardingHandoff,
    setTagRestartCompleteHandoff,
} from '@/platform/lib/profileCache';
import { navigateTo } from '@/platform/navigation';
import { buildDisplayMessages } from '@/platform/lib/ai-onboarding-status';
import { usableDisplayName } from '@/platform/lib/displayName';
import type { AiOnboardingMessage } from '@/platform/api/types';
import { useTelegramWebApp } from '@/platform/telegram/TelegramWebAppProvider';
import { useScrollToBottomOnKeyboard } from '@/features/chat/hooks/useScrollToBottomOnKeyboard';
import { isTelegramMockMode, resolveTelegramWebApp, setDevTelegramUserId } from '@/platform/telegram/mockTelegramWebApp';
import { applyBrutalShellChrome, BRUTAL_ROUTE_BG } from '@/features/stranger/helpers/brutalTheme';
import { BaseDataWizard } from './components/BaseDataWizard';
import { ChatComposer } from './components/ChatComposer';
import { FinalizingModal } from './components/FinalizingModal';
import { MatchPreviewStep } from './components/MatchPreviewStep';
import { MessageBubble } from './components/MessageBubble';
import { OnboardingPhotoBubble } from './components/OnboardingPhotoBubble';
import { OnboardingHeader } from './components/OnboardingHeader';
import { OnboardingBrutalGenderPick } from './components/OnboardingBrutalGenderPick';
import { OnboardingBrutalBirthPick } from './components/OnboardingBrutalBirthPick';
import { OnboardingChoiceOptions } from './components/OnboardingChoiceOptions';
import { OnboardingAppearanceSelection } from './components/OnboardingAppearanceSelection';
import { OnboardingLookingForSelection } from './components/OnboardingLookingForSelection';
import { TelegramMultiPhotoPrompt } from './components/TelegramMultiPhotoPrompt';
import { TelegramPhotoFetchingLoader } from './components/TelegramPhotoFetchingLoader';
import { TypingIndicator } from './components/TypingIndicator';
import { WelcomeSplash } from './components/WelcomeSplash';
import {
    beginOnboarding,
    checkTelegramPhoto,
    clearStartedFlag,
    executeRetry,
    fetchOnboardingStatus,
    hasBaseDataCollected,
    isChatSessionActive,
    importMixedOnboardingPhotos,
    prefetchProfileHandoff,
    refreshStatusSilently,
    resumeOnboarding,
    resumeOnboardingSession,
    selectQuickReply,
    sendLookingFor,
    sendOwnTagIds,
    sendText,
    skipPhotoStep,
    submitMatchFeedback,
} from './controllers/onboardingController';
import { RequestRetryPrompt } from './components/RequestRetryPrompt';
import { isAutoProcessing, isFinalizing, isPhotoStepSkippable, nextMatchCandidate, resolveMaxProfilePhotos, resolveOnboardingInputMode, resolveOnboardingPlaceholder } from './helpers';
import { QuickReplyOptions, quickReplyLabel } from './components/QuickReplyOptions';
import { useOnboardingStore } from './state/onboardingStore';

const AUTO_PROCESS_POLL_MS = 3000;
/** Let the member read the match-preview intro message before the sheet expands. */
const MATCH_PREVIEW_INTRO_MS = 5000;

const PENDING_REPLY_TYPING_DELAY_MS = 400;
const PENDING_REPLY_CHAR_MS = 18;

export function OnboardingChatPage() {
    const { webApp, userId } = useTelegramWebApp();

    const view = useOnboardingStore((s) => s.view);
    const status = useOnboardingStore((s) => s.status);
    const sending = useOnboardingStore((s) => s.sending);
    const photoBusy = useOnboardingStore((s) => s.photoBusy);
    const pendingPhotoPreviewUrl = useOnboardingStore((s) => s.pendingPhotoPreviewUrl);
    const error = useOnboardingStore((s) => s.error);
    const retryAction = useOnboardingStore((s) => s.retryAction);
    const optimisticUserMessage = useOnboardingStore((s) => s.optimisticUserMessage);
    const clientAssistantNotice = useOnboardingStore((s) => s.clientAssistantNotice);
    const matchFeedbackMessages = useOnboardingStore((s) => s.matchFeedbackMessages);

    const telegramFirstName = webApp.initDataUnsafe.user?.first_name ?? null;

    const telegramPhotoStatus = useOnboardingStore((s) => s.telegramPhotoStatus);
    const telegramPhotoPreviews = useOnboardingStore((s) => s.telegramPhotoPreviews);
    const lastPhotoFaceRejectCount = useOnboardingStore((s) => s.lastPhotoFaceRejectCount);

    const messagesContainerRef = useRef<HTMLDivElement>(null);

    // Messages accumulated from BaseDataWizard, persist across view transitions.
    const [baseDataMessages, setBaseDataMessages] = useState<AiOnboardingMessage[]>([]);
    // Typing indicator driven by the wizard's sequential reveal timing.
    const [wizardTyping, setWizardTyping] = useState(false);

    // Track Core message count to animate only the newest assistant message.
    const prevCoreCountRef = useRef(0);
    // Index (in baseDataMessages) of the wizard assistant message that should play
    // the typewriter animation. Updated synchronously inside the state updater so
    // the ref is correct before the re-render that will read it.
    const animateWizardIdxRef = useRef<number>(-1);
    // How many leading Core messages to skip (auto-filled base_data exchange).
    const coreStartMessageCount = useOnboardingStore((s) => s.coreStartMessageCount);
    const pendingReplyTail = useOnboardingStore((s) => s.pendingReplyTail);
    const pendingReplyQueue = useOnboardingStore((s) => s.pendingReplyQueue);
    const queuedAssistantMessages = useOnboardingStore((s) => s.queuedAssistantMessages);

    const [animatingPendingReply, setAnimatingPendingReply] = useState<string | null>(null);
    const [pendingReplyTyping, setPendingReplyTyping] = useState(false);
    /** Match-preview sheet waits 5s after the intro message so the user can read it. */
    const [matchPreviewSheetOpen, setMatchPreviewSheetOpen] = useState(false);
    const matchPreviewIntroDoneRef = useRef(false);

    // Keep quick-reply buttons (and photo footer) hidden until pending
    // assistant bubbles finish typing.
    const repliesStillAnimating =
        pendingReplyTyping
        || animatingPendingReply !== null
        || pendingReplyQueue.length > 0;

    const showTelegramPhotoPicker =
        view === 'chat'
        && status != null
        && resolveOnboardingInputMode(status) === 'photo'
        && (telegramPhotoStatus === 'available' || telegramPhotoStatus === 'unavailable')
        && !repliesStillAnimating;

    // While Telegram profile photos are downloading (often 5–6s), keep the
    // footer occupied with an explicit loader instead of a blank composer slot.
    const showTelegramPhotoFetching =
        view === 'chat'
        && status != null
        && resolveOnboardingInputMode(status) === 'photo'
        && (telegramPhotoStatus === 'unchecked' || telegramPhotoStatus === 'checking')
        && !repliesStillAnimating;

    // Derived early so scroll effects can depend on it safely.
    const autoProcessing = view !== 'base_data' && status != null && isAutoProcessing(status);

    useEffect(() => {
        const wa = resolveTelegramWebApp();
        const apply = () => applyBrutalShellChrome(BRUTAL_ROUTE_BG.onboarding, wa);
        apply();
        wa.onEvent?.('themeChanged', apply);
        return () => {
            wa.offEvent?.('themeChanged', apply);
        };
    }, []);

    useEffect(() => {
        if (animatingPendingReply !== null || pendingReplyQueue.length === 0) {
            return undefined;
        }

        setPendingReplyTyping(true);
        const delay = window.setTimeout(() => {
            setPendingReplyTyping(false);
            setAnimatingPendingReply(pendingReplyQueue[0]!);
        }, PENDING_REPLY_TYPING_DELAY_MS);

        return () => window.clearTimeout(delay);
    }, [animatingPendingReply, pendingReplyQueue]);

    useEffect(() => {
        if (!animatingPendingReply) {
            return undefined;
        }

        const duration = Math.max(animatingPendingReply.length * PENDING_REPLY_CHAR_MS, 300) + 150;
        const timer = window.setTimeout(() => {
            const store = useOnboardingStore.getState();
            store.appendQueuedAssistantMessage({ role: 'assistant', content: animatingPendingReply });
            store.setPendingReplyQueue(store.pendingReplyQueue.slice(1));
            setAnimatingPendingReply(null);
        }, duration);

        return () => window.clearTimeout(timer);
    }, [animatingPendingReply]);

    useEffect(() => {
        resolveTelegramWebApp().BackButton.hide();
        syncDevAuthWithCurrentUser();

        const shouldResume = isChatSessionActive(userId) && hasBaseDataCollected(userId);
        useOnboardingStore.getState().setView(shouldResume ? 'loading' : 'splash');

        ensureAuthenticated()
            .then(async () => {
                notifyBotSessionOpen();
                const { ensureRealtime } = await import('@/features/chat/controllers/realtimeController');
                const { waitUntilMemberRpcReady } = await import('@/features/chat/realtime/memberRpcReady');
                await ensureRealtime({});
                await waitUntilMemberRpcReady();
                // Contract 11.2.0 — geo/me over client-member-rpc after channel ready.
                void import('@/platform/geo/geoSync')
                    .then((m) => m.syncGeoWithTelegram({ telegramUserId: userId, forceRefresh: true }))
                    .catch(() => undefined);

                try {
                    const remoteStatus = await fetchOnboardingStatus(webApp);
                    // Already finished (e.g. web/Core account linked in local mock) —
                    // never keep the user on this route or start a new session.
                    if (remoteStatus.onboarding_completed || remoteStatus.completed) {
                        window.location.replace(routes.strangerChat);
                        return;
                    }
                    if (remoteStatus.status === 'InProgress' && remoteStatus.session_id != null) {
                        return resumeOnboardingSession(webApp, userId);
                    }
                } catch {
                    // Fall through to local resume / splash.
                }

                if (shouldResume) {
                    return resumeOnboardingSession(webApp, userId);
                }
            })
            .catch((err) => {
                useOnboardingStore.getState().setError(
                    err instanceof Error ? err.message : 'احراز هویت ناموفق بود.',
                );
                useOnboardingStore.getState().setView('blocked');
            });
    }, []);

    const scrollMessagesToBottom = useCallback((behavior: ScrollBehavior = 'smooth') => {
        const container = messagesContainerRef.current;
        if (!container) return;
        container.scrollTo({ top: container.scrollHeight, behavior });
    }, []);

    const { onComposerFocus: handleComposerFocus } = useScrollToBottomOnKeyboard(scrollMessagesToBottom);

    // Scroll to bottom whenever the messages list or state changes.
    useEffect(() => {
        scrollMessagesToBottom('smooth');
    }, [
        scrollMessagesToBottom,
        status?.messages.length,
        baseDataMessages.length,
        wizardTyping,
        optimisticUserMessage,
        matchFeedbackMessages.length,
        pendingReplyTail.length,
        pendingReplyQueue.length,
        queuedAssistantMessages.length,
        animatingPendingReply,
        pendingReplyTyping,
        sending,
        photoBusy,
        autoProcessing,
        pendingPhotoPreviewUrl,
        error,
        retryAction,
        clientAssistantNotice,
        showTelegramPhotoPicker,
        showTelegramPhotoFetching,
    ]);

    useEffect(() => {
        if (status?.conversation_phase !== 'match_preview') {
            useOnboardingStore.getState().clearMatchFeedbackMessages();
        }
    }, [status?.conversation_phase]);

    // Leaving match preview (or closing its sheet) must dismiss any focused field
    // so the phone keyboard does not reopen on the next outro / text step.
    const prevMatchPreviewOpenRef = useRef(false);
    useEffect(() => {
        const inMatchPreview = status?.conversation_phase === 'match_preview';
        const sheetVisible = inMatchPreview && matchPreviewSheetOpen;
        const wasOpen = prevMatchPreviewOpenRef.current;
        prevMatchPreviewOpenRef.current = sheetVisible;

        if (wasOpen && !sheetVisible) {
            const active = document.activeElement;
            if (active instanceof HTMLElement) {
                active.blur();
            }
        }
    }, [status?.conversation_phase, matchPreviewSheetOpen]);

    // First entry into match_preview: wait for intro bubbles, then pause 5s for
    // reading, then expand the candidate sheet. Later candidates open immediately.
    useEffect(() => {
        if (status?.conversation_phase !== 'match_preview') {
            matchPreviewIntroDoneRef.current = false;
            setMatchPreviewSheetOpen(false);
            return undefined;
        }

        if (repliesStillAnimating) {
            return undefined;
        }

        if (matchPreviewIntroDoneRef.current) {
            setMatchPreviewSheetOpen(true);
            return undefined;
        }

        setMatchPreviewSheetOpen(false);
        const timer = window.setTimeout(() => {
            matchPreviewIntroDoneRef.current = true;
            setMatchPreviewSheetOpen(true);
        }, MATCH_PREVIEW_INTRO_MS);

        return () => window.clearTimeout(timer);
    }, [status?.conversation_phase, repliesStillAnimating]);

    useEffect(() => {
        if (status?.conversation_phase !== 'photo') {
            if (telegramPhotoStatus !== 'unchecked') {
                useOnboardingStore.getState().setTelegramPhotoStatus('unchecked');
                useOnboardingStore.getState().setTelegramPhotoPreviews([]);
            }
            return;
        }

        if (telegramPhotoStatus === 'unchecked') {
            checkTelegramPhoto(webApp).catch(() => {});
        }
    }, [status?.conversation_phase, telegramPhotoStatus, webApp]);

    useEffect(() => {
        if (view !== 'chat' || !status || !isAutoProcessing(status)) {
            return undefined;
        }

        const timer = window.setInterval(() => {
            refreshStatusSilently(webApp).catch(() => {});
        }, AUTO_PROCESS_POLL_MS);

        return () => window.clearInterval(timer);
    }, [view, status, webApp]);

    const finalizing = view === 'completed' || (!!status && isFinalizing(status));
    const finalizeReady = view === 'completed';

    // Start prefetching profile while the finalizing outro plays.
    useEffect(() => {
        if (!finalizing) {
            return;
        }
        void prefetchProfileHandoff();
    }, [finalizing]);

    // Hard redirect (not an SPA navigate) so the stranger mini-app boots fresh
    // and re-runs the onboarding-completion gate cleanly. A soft navigate keeps
    // the current JS context, where the gate can still be mid-propagation and
    // bounce the user straight back to onboarding. Driven by the finalizing
    // outro's onDone so navigation waits for its walk-through to finish.
    const redirectAfterComplete = useCallback(async () => {
        if (isTagRestartSessionActive() || status?.session_kind === 'tag_restart') {
            setTagRestartCompleteHandoff();
            await Promise.race([
                prefetchProfileHandoff(),
                new Promise<void>((resolve) => {
                    window.setTimeout(resolve, 2000);
                }),
            ]);
            navigateTo(routes.strangerChat);
            return;
        }

        setPostOnboardingHandoff();
        await Promise.race([
            prefetchProfileHandoff(),
            new Promise<void>((resolve) => {
                window.setTimeout(resolve, 2000);
            }),
        ]);
        window.location.assign(routes.strangerChat);
    }, [status?.session_kind]);

    const handleStart = useCallback(() => {
        setBaseDataMessages([]);
        prevCoreCountRef.current = 0;
        animateWizardIdxRef.current = -1;
        beginOnboarding(webApp, userId);
    }, [webApp, userId]);

    const handleWizardMessage = useCallback((msg: AiOnboardingMessage) => {
        setBaseDataMessages((prev) => {
            if (msg.role === 'assistant') {
                // Record the index of this new assistant message so the render
                // below can give it the typewriter animation. The ref write is
                // intentionally inside the updater so it's in sync with the
                // state slice that will be used in the same render cycle.
                animateWizardIdxRef.current = prev.length;
            }
            return [...prev, msg];
        });
    }, []);

    // ── Early-exit views ────────────────────────────────────────────────────

    if (view === 'splash') {
        return (
            <div className="ai-ob-root ai-ob-root--brutal ai-ob-root--splash" dir="ltr">
                <OnboardingHeader mode="thinking" statusLine="XD منتظرته" />
                <div className="ai-ob-messages ai-ob-messages--splash ai-ob-messages--brutal">
                    <WelcomeSplash onStart={handleStart} starting={false} />
                </div>
            </div>
        );
    }

    if (view === 'loading') {
        return (
            <div className="ai-ob-root ai-ob-root--brutal" dir="ltr">
                <OnboardingHeader mode="thinking" />
                <div className="ai-ob-messages ai-ob-messages--splash ai-ob-messages--brutal">
                    <TypingIndicator />
                </div>
            </div>
        );
    }

    if (view === 'blocked') {
        return (
            <div className="ai-ob-root ai-ob-root--brutal" dir="ltr">
                <OnboardingHeader mode="understand" />
                <div className="ai-ob-messages ai-ob-messages--splash ai-ob-messages--brutal">
                    <div className="ai-ob-error-banner" role="alert">{error || 'خطایی رخ داد.'}</div>
                    <button
                        type="button"
                        className="ai-ob-cta"
                        onClick={() => resumeOnboarding(webApp, userId).catch(() => {})}
                    >
                        تلاش دوباره
                    </button>
                </div>
            </div>
        );
    }

    // ── Unified layout: base_data + chat ────────────────────────────────────

    const isBaseData = view === 'base_data';

    // Edge case: chat view before status has arrived (should be brief).
    if (!isBaseData && !status) {
        return (
            <div className="ai-ob-root ai-ob-root--brutal" dir="ltr">
                <OnboardingHeader mode="thinking" />
                <div className="ai-ob-messages ai-ob-messages--splash ai-ob-messages--brutal">
                    <TypingIndicator />
                </div>
            </div>
        );
    }

    // During the wizard, hide Core messages entirely — they haven't been generated
    // yet (or may contain a stale base_data greeting from a previous /start call).
    // After the wizard completes, skip the leading auto-filled base_data messages
    // (they duplicate the wizard UI) and show only from the first real chat prompt.
    const rawCoreMessages: AiOnboardingMessage[] = status?.messages ?? [];
    const coreMessages: AiOnboardingMessage[] = isBaseData
        ? []
        : buildDisplayMessages(
            rawCoreMessages.slice(coreStartMessageCount),
            pendingReplyTail,
        );

    const currentCoreCount = coreMessages.length + queuedAssistantMessages.length;
    const isNewCoreMsg = currentCoreCount > prevCoreCountRef.current;
    if (isNewCoreMsg) {
        prevCoreCountRef.current = currentCoreCount;
    }

    // Combined message list: wizard messages, sliced Core transcript, then queue-revealed assistant rows.
    const allMessages: AiOnboardingMessage[] = [
        ...baseDataMessages,
        ...coreMessages,
        ...queuedAssistantMessages,
    ];
    const baseDataCount = baseDataMessages.length;
    const hasPendingQueue = pendingReplyTail.length > 0;

    const inputMode = !isBaseData && status ? resolveOnboardingInputMode(status) : null;
    const matchCandidate = !isBaseData && status ? nextMatchCandidate(status) : null;
    const photoSkippable = !isBaseData && status ? isPhotoStepSkippable(status) : false;

    const usableTelegramName = usableDisplayName(telegramFirstName);

    const aiThinking =
        wizardTyping
        || pendingReplyTyping
        || animatingPendingReply !== null
        || pendingReplyQueue.length > 0
        || repliesStillAnimating
        || (!isBaseData && (sending || autoProcessing));

    const headerMode = aiThinking ? 'thinking' : 'understand';

    const composerPlaceholder = resolveOnboardingPlaceholder(status?.conversation_phase);

    const isDisplayNamePhase = status?.conversation_phase === 'base_data_display_name';
    const isGenderPhase = status?.conversation_phase === 'base_data_gender';
    const isBirthPhase = status?.conversation_phase === 'base_data_birth_date';

    const showBrutalComposer =
        !isBaseData
        && !repliesStillAnimating
        && !isGenderPhase
        && !isBirthPhase
        && (inputMode === 'text' || isDisplayNamePhase);

    const brutalQuickReply = (() => {
        if (isDisplayNamePhase && usableTelegramName) {
            return {
                label: quickReplyLabel('yes'),
                disabled: sending,
                onClick: () => void sendText(webApp, usableTelegramName),
            };
        }
        return undefined;
    })();

    const rootClassName = [
        'ai-ob-root',
        'ai-ob-root--brutal',
        showTelegramPhotoPicker ? 'ai-ob-root--photo-step' : '',
        showTelegramPhotoFetching ? 'ai-ob-root--photo-fetching' : '',
        inputMode === 'match_preview' && matchPreviewSheetOpen ? 'ai-ob-root--match-preview' : '',
    ].filter(Boolean).join(' ');

    return (
        <div className={rootClassName} dir="ltr">
            <OnboardingHeader mode={headerMode} />

            <div className="ai-ob-messages-stage">
            <div className="ai-ob-messages ai-ob-messages--brutal" ref={messagesContainerRef}>
                {status?.session_kind === 'admin_forced' && (
                    <MessageBubble
                        key="admin-forced-notice"
                        message={{
                            role: 'assistant',
                            content:
                                'با توجه به اینکه شناخت هوش مصنوعی از پارتنری که میخواید پیدا کنید و خودتون کافی نبود نیازه که این مرحله رو یک بار دیگه طی کنید( قول میدم آخرین باره دیگه :)) )',
                        }}
                        animate={false}
                    />
                )}

                {allMessages.map((message, index) => {
                    const isQueuedMsg = index >= baseDataCount + coreMessages.length;
                    const isCoreMsg = index >= baseDataCount && !isQueuedMsg;
                    const coreRelativeIdx = index - baseDataCount;
                    const isNewestCoreAssistant =
                        isCoreMsg
                        && message.role === 'assistant'
                        && coreRelativeIdx === coreMessages.length - 1
                        && isNewCoreMsg
                        && !hasPendingQueue;
                    // Wizard assistant messages get the typewriter effect too —
                    // only the most recently added one plays it (tracked by ref).
                    const isNewestWizardAssistant =
                        !isCoreMsg
                        && message.role === 'assistant'
                        && index === animateWizardIdxRef.current;

                    return (
                        <MessageBubble
                            key={isQueuedMsg
                                ? `qm-${coreRelativeIdx - coreMessages.length}`
                                : isCoreMsg
                                    ? `cm-${coreRelativeIdx}-${message.role}`
                                    : `bm-${index}`}
                            message={message}
                            animate={isNewestCoreAssistant || isNewestWizardAssistant}
                        />
                    );
                })}

                {animatingPendingReply && (
                    <MessageBubble
                        key={`pending-reply-${animatingPendingReply}`}
                        message={{ role: 'assistant', content: animatingPendingReply }}
                        animate
                    />
                )}

                {!isBaseData && matchFeedbackMessages.map((content, index) => (
                    <MessageBubble
                        key={`match-feedback-${index}`}
                        message={{ role: 'user', content }}
                        animate={false}
                    />
                ))}

                {!isBaseData && optimisticUserMessage && (
                    <MessageBubble
                        key="optimistic-user-msg"
                        message={{ role: 'user', content: optimisticUserMessage }}
                        animate={false}
                    />
                )}

                {!isBaseData && clientAssistantNotice && (
                    <MessageBubble
                        key="client-assistant-notice"
                        message={{ role: 'assistant', content: clientAssistantNotice }}
                        animate={false}
                    />
                )}

                {!isBaseData && (
                    <OnboardingPhotoBubble pendingPreviewUrl={pendingPhotoPreviewUrl} />
                )}

                {(wizardTyping
                    || pendingReplyTyping
                    || (!isBaseData
                        && (sending || autoProcessing || photoBusy)
                        && !animatingPendingReply
                        && pendingReplyQueue.length === 0)) && (
                    <TypingIndicator />
                )}

                {retryAction ? (
                    <RequestRetryPrompt
                        busy={sending || photoBusy}
                        onRetry={() => void executeRetry(webApp, userId)}
                    />
                ) : error ? (
                    <div className="ai-ob-error-banner" role="alert">{error}</div>
                ) : null}
            </div>
            </div>

            {isTelegramMockMode() && !isBaseData && status && (
                <div className="ai-ob-dev-bar">
                    <span className="ai-ob-dev-bar__label">
                        DEV · phase: <code>{status.conversation_phase ?? 'null'}</code>
                    </span>
                    <button
                        type="button"
                        className="ai-ob-dev-bar__reset"
                        onClick={() => {
                            const newId = String(Math.floor(Math.random() * 9_000_000) + 1_000_000);
                            setDevTelegramUserId(newId);
                            clearStartedFlag(newId);
                            window.location.reload();
                        }}
                    >
                        ⟳ اکانت جدید
                    </button>
                </div>
            )}

            <div className={`ai-ob-footer ai-ob-footer--brutal${showTelegramPhotoPicker || showTelegramPhotoFetching ? ' ai-ob-footer--photo-picker' : ''}`}>
                {showTelegramPhotoPicker || showTelegramPhotoFetching ? <div className="ai-ob-brutal-divider" aria-hidden="true" /> : null}

                {isBaseData && (
                    <BaseDataWizard
                        webApp={webApp}
                        telegramUserId={userId}
                        telegramFirstName={telegramFirstName}
                        onMessage={handleWizardMessage}
                        onTyping={setWizardTyping}
                    />
                )}

                {!isBaseData && status && inputMode === 'quick_replies'
                    && !repliesStillAnimating
                    && (status.quick_replies?.length ?? 0) > 0 && (
                    <QuickReplyOptions
                        options={status.quick_replies ?? []}
                        disabled={sending}
                        onSelect={(token) => selectQuickReply(webApp, token)}
                    />
                )}

                {!isBaseData && status && inputMode === 'looking_for'
                    && !repliesStillAnimating
                    && status.looking_for_options
                    && (status.looking_for_options.options?.length ?? 0) > 0 && (
                    <OnboardingLookingForSelection
                        options={status.looking_for_options}
                        disabled={sending}
                        onSubmit={(lookingFor) => void sendLookingFor(webApp, lookingFor)}
                    />
                )}

                {!isBaseData && status && inputMode === 'appearance_selection'
                    && !repliesStillAnimating
                    && status.appearance_selection
                    && (status.appearance_selection.options?.length ?? 0) > 0 && (
                    <OnboardingAppearanceSelection
                        selection={status.appearance_selection}
                        disabled={sending}
                        onSubmit={(ownTagIds) => void sendOwnTagIds(webApp, ownTagIds)}
                    />
                )}

                {!isBaseData && status && inputMode === 'choice_options'
                    && !repliesStillAnimating
                    && (status.choice_options?.length ?? 0) > 0 && (
                    <OnboardingChoiceOptions
                        options={status.choice_options ?? []}
                        disabled={sending}
                        onSubmit={(text) => sendText(webApp, text)}
                        onFocus={handleComposerFocus}
                    />
                )}

                {!isBaseData && status && inputMode === 'match_preview' && matchPreviewSheetOpen
                    && matchCandidate && status.match_preview && (
                    <MatchPreviewStep
                        key={matchCandidate.id}
                        matchPreview={status.match_preview}
                        sending={sending}
                        onFeedback={(candidateId, liked, reason) =>
                            submitMatchFeedback(webApp, candidateId, liked, reason)
                        }
                    />
                )}

                {!isBaseData && inputMode === 'photo' && showTelegramPhotoFetching && (
                    <TelegramPhotoFetchingLoader />
                )}

                {!isBaseData && inputMode === 'photo' && showTelegramPhotoPicker && (
                    <TelegramMultiPhotoPrompt
                        brutal
                        previews={telegramPhotoPreviews}
                        busy={photoBusy}
                        maxPhotos={resolveMaxProfilePhotos(status?.max_photos)}
                        existingCount={status?.photos?.length ?? 0}
                        storedPhotos={status?.photos ?? []}
                        noFaceDetected={lastPhotoFaceRejectCount > 0}
                        onConfirm={(indices, files) => importMixedOnboardingPhotos(webApp, indices, files)}
                        onSkip={photoSkippable ? () => skipPhotoStep(webApp) : undefined}
                    />
                )}

                {showBrutalComposer && (
                    <ChatComposer
                        variant="brutal"
                        placeholder={composerPlaceholder}
                        disabled={sending}
                        onSubmit={(text) => sendText(webApp, text)}
                        onFocus={handleComposerFocus}
                        quickReply={brutalQuickReply}
                    />
                )}

                {!isBaseData && isGenderPhase && !repliesStillAnimating && (
                    <OnboardingBrutalGenderPick
                        disabled={sending}
                        onSelect={(coreValue) => void sendText(webApp, coreValue)}
                    />
                )}

                {!isBaseData && isBirthPhase && !repliesStillAnimating && (
                    <OnboardingBrutalBirthPick
                        webApp={webApp}
                        disabled={sending}
                        submitting={sending}
                        submitLabel="ادامه"
                        onConfirm={(_parts, gregorianDate) => void sendText(webApp, gregorianDate)}
                    />
                )}

                {/* While Core auto-processes (inputMode === 'waiting') the header
                    shows XD thinking… — no duplicate footer note. */}
            </div>

            {finalizing && (
                <FinalizingModal ready={finalizeReady} onDone={redirectAfterComplete} />
            )}
        </div>
    );
}
