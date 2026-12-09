import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Loader2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useNavigate, useParams } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { chatApi } from '@/api/chat';
import { gamesApi } from '@/api/games';
import { matchApi } from '@/api/match';
import { profileApi } from '@/api/profile';
import { ChatGameActionBar } from '@/components/chat/game/ChatGameActionBar';
import { ChatComposerToolbar } from '@/components/chat/game/ChatComposerToolbar';
import { ChatGamePinnedBar } from '@/components/chat/game/ChatGamePinnedBar';
import { ChatGameStartSheet } from '@/components/chat/game/ChatGameStartSheet';
import { ChatGameThemeLayer } from '@/components/chat/game/ChatGameThemeLayer';
import { ChatComposer } from '@/components/chat/ChatComposer';
import { ChatMediaComposeSheet } from '@/components/chat/ChatMediaComposeSheet';
import { ChatPhotoViewer } from '@/components/chat/ChatPhotoViewer';
import { ChatVideoPlayer } from '@/components/chat/ChatVideoPlayer';
import { ChatVideoViewer } from '@/components/chat/ChatVideoViewer';
import { ChatVoiceRecorderOverlay } from '@/components/chat/ChatVoiceRecorderOverlay';
import { ChatEditDeleteConfirmDialog } from '@/components/chat/ChatEditDeleteConfirmDialog';
import { ChatEditPreview } from '@/components/chat/ChatEditPreview';
import { ChatReplyPreview } from '@/components/chat/ChatReplyPreview';
import { ChatHeader } from '@/components/chat/ChatHeader';
import { ChatMessageList } from '@/components/chat/ChatMessageList';
import { ChatMessageActionMenu } from '@/components/chat/ChatMessageActionMenu';
import { ChatReactionBurstLayer } from '@/components/chat/ChatReactionBurstLayer';
import { ChatProfilePanel } from '@/components/chat/ChatProfilePanel';
import { ChatOnboardingTour } from '@/components/chat/ChatOnboardingTour';
import { ChatScrollToBottom } from '@/components/chat/ChatScrollToBottom';
import { ChatWallpaperSurface } from '@/components/chat/ChatWallpaperSurface';
import { DirectChatAcceptBar } from '@/components/direct-chat/DirectChatAcceptBar';
import { DirectMessageComposeSheet } from '@/components/direct-chat/DirectMessageComposeSheet';
import { DirectMessageResendBar } from '@/components/direct-chat/DirectMessageResendBar';
import { hasSeenChatTour } from '@/lib/chat-wallpaper';
import { hasChatDeliveryWarning } from '@/lib/chat-delivery-warning';
import { mapToBubbleMessages } from '@/lib/chat-bubble-mapper';
import { ConfirmSheet } from '@/components/ui/confirm-sheet';
import { useBlockChatContextMenuOnWindow } from '@/hooks/useBlockChatContextMenu';
import { useActiveGameSession, setActiveGameSessionCache } from '@/hooks/useActiveGameSession';
import { useChatGameTheme } from '@/hooks/useChatGameTheme';
import { useAuth } from '@/hooks/useAuth';
import { useChatScrollbarVisibility } from '@/hooks/useChatScrollbarVisibility';
import { useChatScrollManager } from '@/hooks/useChatScrollManager';
import { useChatOutboundActions } from '@/hooks/useChatOutboundActions';
import { useChatReactions } from '@/hooks/useChatReactions';
import { useChatMediaUrlHydration } from '@/hooks/useChatMediaUrlHydration';
import { useChatMediaViewers } from '@/hooks/useChatMediaViewers';
import { useChatOutboxReplay } from '@/hooks/useChatOutboxReplay';
import { useMessagePolling } from '@/hooks/useMessagePolling';
import { useTimedMediaViewer } from '@/hooks/useTimedMediaViewer';
import { useVoiceRecorder } from '@/hooks/useVoiceRecorder';
import { usePartnerPresenceState } from '@/hooks/usePartnerPresence';
import { resolvePartnerPresenceSubtitle } from '@/lib/chat-partner-presence';
import { resolveEffectivePartnerPresence } from '@/lib/chat-partner-presence-expiry';
import { sendTypingIndicator } from '@/lib/realtime-commands';
import { useRecentSessionPolling } from '@/hooks/useMatchPolling';
import { useRealtimeOptional } from '@/providers/RealtimeProvider';
import { useLocale } from '@/hooks/useLocale';
import { useToast } from '@/components/ui/toast';
import { cn, formatChatDayLabel } from '@/lib/utils';
import { isPlanGateError } from '@/lib/api-client';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { publicProfileInitials } from '@/lib/public-profile-display';
import { isVerifiedMember } from '@/lib/verification';
import type { ChatMessage, ChatSession, TruthOrDareGameAction, TruthOrDareMode } from '@/types/api';


export function ChatPage() {
    const { sessionId: paramSessionId } = useParams();
    const { t } = useTranslation();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const { member, refreshMember } = useAuth();
    const { locale } = useLocale();
    const { toast } = useToast();

    const [text, setText] = useState('');
    const [profileOpen, setProfileOpen] = useState(false);
    const [revealOpen, setRevealOpen] = useState(false);
    const [revealError, setRevealError] = useState<string | null>(null);
    const [revealing, setRevealing] = useState(false);
    const [sharingProfile, setSharingProfile] = useState(false);
    const [tourOpen, setTourOpen] = useState(false);
    const [replyTo, setReplyTo] = useState<ChatMessage | null>(null);
    const [editingMessage, setEditingMessage] = useState<ChatMessage | null>(null);
    const [editDeleteConfirmOpen, setEditDeleteConfirmOpen] = useState(false);
    const [gameStartOpen, setGameStartOpen] = useState(false);
    const [gameMode, setGameMode] = useState<TruthOrDareMode | null>('with_moderator');
    const [startingGame, setStartingGame] = useState(false);
    const [gameStartError, setGameStartError] = useState<string | null>(null);
    const [gameEndOpen, setGameEndOpen] = useState(false);
    const [endingGame, setEndingGame] = useState(false);
    const [aiSuggesting, setAiSuggesting] = useState(false);
    const [gameAiAsking, setGameAiAsking] = useState(false);
    const [dmComposeOpen, setDmComposeOpen] = useState(false);
    const [voiceCancelProgress, setVoiceCancelProgress] = useState(0);
    const voiceStartXRef = useRef(0);
    const voiceCancelProgressRef = useRef(0);
    const voiceEndingRef = useRef(false);
    const bottomRef = useRef<HTMLDivElement>(null);
    const topSentinelRef = useRef<HTMLDivElement>(null);
    const listRef = useRef<HTMLDivElement>(null);

    const paramId = paramSessionId ? Number(paramSessionId) : NaN;
    const validParam = Number.isFinite(paramId) && paramId > 0;

    const {
        data: session,
        isLoading: sessionLoading,
        isError: sessionError,
    } = useQuery({
        queryKey: ['chat-session', paramId],
        queryFn: () => chatApi.getSession(paramId),
        enabled: validParam,
    });

    const realtime = useRealtimeOptional();
    const connectionState = realtime?.connectionState ?? 'disconnected';

    const {
        presence: partnerPresence,
        isPartnerTyping,
        recentActivity,
        recentActivityAt,
        handlePresenceUpdated,
        handleTypingUpdated,
        handlePartnerMessage,
    } = usePartnerPresenceState(
        session?.partner?.id
            ? resolveEffectivePartnerPresence(session.partner.id, session.partner.presence)
            : session?.partner?.presence,
        session?.partner?.id,
    );

    const sessionRealtimeCallbacks = useMemo(
        () => ({
            onTypingUpdated: (payload: { user_id: number; is_typing: boolean }) => {
                handleTypingUpdated(payload.is_typing);
            },
            onPartnerMessage: handlePartnerMessage,
        }),
        [handlePartnerMessage, handleTypingUpdated],
    );

    useEffect(() => {
        if (session?.partner?.presence && session.partner.id) {
            handlePresenceUpdated(
                resolveEffectivePartnerPresence(session.partner.id, session.partner.presence)
                    ?? session.partner.presence,
            );
        }
    }, [handlePresenceUpdated, session?.partner?.id, session?.partner?.presence]);

    const typingDebounceRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const typingRefreshRef = useRef<ReturnType<typeof setInterval> | null>(null);
    const typingActiveRef = useRef(false);

    useRecentSessionPolling(validParam);

    const sessionId = validParam ? paramId : null;
    const isSessionActive = session?.status === 'Active';
    const directChatGate = session?.direct_chat_gate ?? null;
    const showAcceptPrompt = Boolean(directChatGate?.show_accept_prompt);
    const showResendCta = Boolean(directChatGate?.show_resend_cta);
    const canCompose = directChatGate
        ? Boolean(directChatGate.can_compose)
        : Boolean(isSessionActive);
    const canPollMessages = Boolean(sessionId && isSessionActive);

    useEffect(() => {
        if (!sessionId || !canCompose || connectionState !== 'connected') {
            if (typingActiveRef.current && sessionId) {
                sendTypingIndicator(sessionId, false, true);
                typingActiveRef.current = false;
            }
            if (typingRefreshRef.current) {
                clearInterval(typingRefreshRef.current);
                typingRefreshRef.current = null;
            }
            return;
        }

        if (typingDebounceRef.current) {
            clearTimeout(typingDebounceRef.current);
        }

        const trimmed = text.trim();
        if (trimmed.length === 0) {
            if (typingActiveRef.current) {
                sendTypingIndicator(sessionId, false, true);
                typingActiveRef.current = false;
            }
            if (typingRefreshRef.current) {
                clearInterval(typingRefreshRef.current);
                typingRefreshRef.current = null;
            }
            return;
        }

        typingDebounceRef.current = setTimeout(() => {
            if (!typingActiveRef.current) {
                sendTypingIndicator(sessionId, true, true);
                typingActiveRef.current = true;
            }
        }, 150);

        if (!typingRefreshRef.current) {
            typingRefreshRef.current = setInterval(() => {
                if (text.trim().length > 0) {
                    sendTypingIndicator(sessionId, true, true);
                }
            }, 2000);
        }

        return () => {
            if (typingDebounceRef.current) {
                clearTimeout(typingDebounceRef.current);
            }
        };
    }, [canCompose, connectionState, sessionId, text]);

    const { data: activeGame, refetch: refetchActiveGame } = useActiveGameSession(
        sessionId,
        Boolean(sessionId && isSessionActive),
    );
    const isGameActive = activeGame?.status === 'active';
    const gameTheme = useChatGameTheme(sessionId, activeGame?.category_code);
    const canStartGame =
        canCompose &&
        !isGameActive &&
        (session?.product_line === 'DirectChat' || session?.product_line === 'RandomMatch');

    const { data: gamesCatalog } = useQuery({
        queryKey: ['games-catalog'],
        queryFn: gamesApi.catalog,
        enabled: canStartGame || gameStartOpen,
        staleTime: 60_000,
    });

    const canGameAiAsk = Boolean(
        isGameActive && activeGame?.allowed_actions.includes('ai_ask'),
    );

    const truthOrDareCatalog = gamesCatalog?.games.find((game) => game.id === 'truth_or_dare');
    const gameModes = useMemo(
        () =>
            truthOrDareCatalog?.modes.map((mode) => ({
                id: mode.id,
                label: t(mode.name_key),
                description:
                    mode.id === 'with_moderator'
                        ? t('games.truthOrDare.modeWithModeratorDesc')
                        : t('games.truthOrDare.modeUsersAskDesc'),
            })) ?? [
                {
                    id: 'with_moderator' as const,
                    label: t('games.truthOrDare.modeWithModerator'),
                    description: t('games.truthOrDare.modeWithModeratorDesc'),
                },
                {
                    id: 'users_ask_each_other' as const,
                    label: t('games.truthOrDare.modeUsersAsk'),
                    description: t('games.truthOrDare.modeUsersAskDesc'),
                },
            ],
        [truthOrDareCatalog?.modes, t],
    );

    useBlockChatContextMenuOnWindow(Boolean(session && !sessionLoading));

    const { scrollbarVisible, runProgrammaticScroll } = useChatScrollbarVisibility(
        listRef,
        Boolean(sessionId),
    );

    useEffect(() => {
        setReplyTo(null);
        setEditingMessage(null);
        setEditDeleteConfirmOpen(false);
    }, [sessionId]);

    const {
        messages,
        hasMore,
        loadingMore,
        loadOlder,
        enqueuePending,
        bindServerMessage,
        acknowledgeSent,
        acknowledgeSentIfPending,
        markFailed,
        markPending,
        patchMessage,
        mergeMediaUrls,
        refetch: refetchMessages,
        wsConnected,
        isEntrySyncing,
        deletingKeys,
        deleteMessage,
        editMessage,
    } = useMessagePolling(sessionId, member?.id, canPollMessages, sessionRealtimeCallbacks);

    useChatMediaUrlHydration(sessionId, messages, mergeMediaUrls, canPollMessages);

    const handleMediaUrlsResolved = useCallback(
        (mediaRef: string, urls: { media_url: string | null; thumbnail_url: string | null }) => {
            mergeMediaUrls({ [mediaRef]: urls });
        },
        [mergeMediaUrls],
    );

    const {
        actionAnchor,
        setActionAnchor,
        reactionBursts,
        handleOpenActions,
        handleReactionPick,
        handleRemoveReaction,
        dismissBurst,
    } = useChatReactions({
        sessionId,
        isSessionActive: Boolean(canCompose),
        wsConnected,
        locale,
        patchMessage,
        toast,
        t,
    });

    const closeActionMenu = useCallback(() => setActionAnchor(null), [setActionAnchor]);

    const {
        isAtBottom,
        unreadBelowCount,
        scrollToSentMessage,
        handleJumpToBottom,
        resetScrollState,
    } = useChatScrollManager({
        sessionId,
        sessionLoading,
        messages,
        memberId: member?.id,
        hasMore,
        loadingMore,
        loadOlder,
        listRef,
        topSentinelRef,
        bottomRef,
        runProgrammaticScroll,
        wsConnected,
        queryClient,
        onActionMenuClose: closeActionMenu,
    });

    const outbound = useChatOutboundActions({
        sessionId,
        memberId: member?.id,
        isSessionActive: Boolean(canCompose),
        messages,
        wsConnected,
        enqueuePending,
        patchMessage,
        bindServerMessage,
        acknowledgeSent,
        acknowledgeSentIfPending,
        markFailed,
        markPending,
        scrollToSentMessage,
        toast,
        t,
        replyTo,
        setReplyTo,
        text,
        setText,
    });

    useChatOutboxReplay({
        sessionId,
        enabled: Boolean(canCompose && sessionId),
        wsConnected,
        bindServerMessage,
        acknowledgeSent,
        acknowledgeSentIfPending,
        markFailed,
        onReplaySuccess: () => {
            void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
        },
    });

    const voiceRecorder = useVoiceRecorder();

    const timedMedia = useTimedMediaViewer({
        sessionId,
        wsConnected,
        onMessagePatch: patchMessage,
        onExpired: (message) => {
            toast({
                title:
                    message.media_view_mode === 'ViewOnce'
                        ? t('chat.viewOnceExpiredToast')
                        : t('chat.timedMediaExpiredToast'),
            });
        },
        onOpenFailed: () => {
            toast({
                title: t('chat.timedMediaOpenFailed'),
                variant: 'destructive',
            });
        },
    });

    const {
        activePhoto,
        setActivePhoto,
        activeVideo,
        setActiveVideo,
        handleOpenTimedMedia,
        handleOpenPhoto,
        handleOpenVideo,
    } = useChatMediaViewers({ messages, timedMedia });

    const isRandomMatch = session?.product_line === 'RandomMatch';
    const isSupportChat = session?.product_line === 'Support';
    const partnerAnonymous = isSupportChat || session?.partner?.visibility === 'Anonymous';
    const partnerId = session?.partner?.id;
    const partnerLabel = isSupportChat
        ? t('support.partnerLabel')
        : session?.partner?.visibility === 'Revealed' && session.partner.display_name
          ? session.partner.display_name
          : t('common.anonymous');

    const { data: partnerPublicProfile } = useQuery({
        queryKey: ['public-profile', partnerId],
        queryFn: () => profileApi.getPublic(partnerId!),
        enabled: !partnerAnonymous && partnerId != null,
    });

    const partnerInitial = useMemo(() => {
        if (partnerPublicProfile) {
            return publicProfileInitials(partnerPublicProfile, partnerLabel);
        }
        return partnerLabel.trim().charAt(0) || '?';
    }, [partnerPublicProfile, partnerLabel]);

    const partnerAvatarUrl = partnerPublicProfile?.avatar_url ?? null;
    const partnerVerified = isVerifiedMember(partnerPublicProfile?.verification_status);

    const partnerStatusSubtitle = useMemo(
        () =>
            resolvePartnerPresenceSubtitle({
                connectionState,
                isSyncing: isEntrySyncing,
                presence: partnerPresence,
                isPartnerTyping,
                recentActivity,
                recentActivityAt,
                t,
                locale,
            }),
        [
            connectionState,
            isEntrySyncing,
            isPartnerTyping,
            locale,
            partnerPresence,
            recentActivity,
            recentActivityAt,
            t,
        ],
    );

    const refreshSessionCaches = useCallback(
        (sid: number, pid?: number | null) => {
            void queryClient.invalidateQueries({ queryKey: ['chat-session', sid] });
            void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
            void queryClient.invalidateQueries({ queryKey: ['chat-active'] });
            void queryClient.invalidateQueries({ queryKey: ['match-status'] });
            if (pid != null) {
                void queryClient.invalidateQueries({ queryKey: ['public-profile', pid] });
            }
        },
        [queryClient],
    );

    useEffect(() => {
        if (!validParam) {
            navigate('/chat', { replace: true });
        }
    }, [validParam, navigate]);

    useEffect(() => {
        if (sessionError) {
            toast({ title: t('chat.noActiveChat'), variant: 'destructive' });
            navigate('/chat', { replace: true });
        }
    }, [sessionError, navigate, toast, t]);

    useEffect(() => {
        if (!sessionLoading && sessionId && !hasSeenChatTour()) {
            setTourOpen(true);
        }
    }, [sessionLoading, sessionId]);

    useEffect(() => {
        resetScrollState();
        setActionAnchor(null);
        setProfileOpen(false);
        outbound.clearPendingMedia();
        // eslint-disable-next-line react-hooks/exhaustive-deps -- session switch only
    }, [sessionId]);

    const dayLabels = useMemo(
        () => ({
            today: t('chat.today'),
            yesterday: t('chat.yesterday'),
        }),
        [t],
    );

    const formatDayLabel = useCallback(
        (iso: string) => formatChatDayLabel(iso, locale, dayLabels),
        [locale, dayLabels],
    );

    const bubbleMessages = useMemo(
        () => mapToBubbleMessages(messages, member?.id),
        [messages, member?.id],
    );

    const handleReply = (msg: {
        id: number;
        content_type: string;
        client_message_id?: string;
    }) => {
        if (!canCompose || msg.content_type === 'System') return;
        const full =
            messages.find((m) => m.id === msg.id)
            ?? (msg.client_message_id
                ? messages.find((m) => m.client_message_id === msg.client_message_id)
                : undefined);
        if (full) {
            setEditingMessage(null);
            setReplyTo(full);
        }
    };

    const handleEdit = (msg: {
        id: number;
        content_type: string;
        client_message_id?: string;
        body?: string | null;
    }) => {
        if (!canCompose || msg.content_type === 'System') return;
        const full =
            messages.find((m) => m.id === msg.id)
            ?? (msg.client_message_id
                ? messages.find((m) => m.client_message_id === msg.client_message_id)
                : undefined);
        if (!full) return;
        setReplyTo(null);
        setEditingMessage(full);
        setText(full.body ?? '');
    };

    const clearEditMode = useCallback(() => {
        setEditingMessage(null);
        setText('');
    }, []);

    const handleComposerSend = useCallback(() => {
        if (editingMessage) {
            const body = text.trim();
            if (!body) {
                setEditDeleteConfirmOpen(true);
                return;
            }
            const target = editingMessage;
            clearEditMode();
            void editMessage(target, body);
            return;
        }
        outbound.handleSend();
    }, [clearEditMode, editMessage, editingMessage, outbound, text]);

    const handleVoicePressStart = useCallback(
        async (clientX: number) => {
            voiceStartXRef.current = clientX;
            voiceCancelProgressRef.current = 0;
            setVoiceCancelProgress(0);
            const ok = await voiceRecorder.startRecording();
            if (!ok) {
                toast({ title: t('chat.micPermissionDenied'), variant: 'destructive' });
            }
        },
        [t, toast, voiceRecorder],
    );

    const handleVoicePressMove = useCallback((clientX: number) => {
        if (voiceRecorder.state !== 'recording') return;

        const isRtl = document.documentElement.dir === 'rtl';
        const delta = isRtl ? clientX - voiceStartXRef.current : voiceStartXRef.current - clientX;
        const progress = Math.min(1, Math.max(0, delta / 120));
        voiceCancelProgressRef.current = progress;
        setVoiceCancelProgress(progress);
    }, [voiceRecorder.state]);

    const handleVoicePressEnd = useCallback(async () => {
        if (voiceRecorder.state !== 'recording' || voiceEndingRef.current) {
            return;
        }

        voiceEndingRef.current = true;

        try {
            if (voiceCancelProgressRef.current > 0.35) {
                voiceRecorder.cancelRecording();
                voiceCancelProgressRef.current = 0;
                setVoiceCancelProgress(0);
                return;
            }

            const file = await voiceRecorder.finishRecording();
            voiceCancelProgressRef.current = 0;
            setVoiceCancelProgress(0);
            if (!file) {
                if (voiceRecorder.durationMs > 0 && voiceRecorder.durationMs < 1000) {
                    toast({ title: t('chat.voiceTooShort'), variant: 'destructive' });
                }
                return;
            }

            await outbound.sendVoiceFile(file);
        } finally {
            voiceEndingRef.current = false;
        }
    }, [outbound, t, toast, voiceRecorder]);

    useEffect(() => {
        if (voiceRecorder.state !== 'recording') {
            return;
        }

        const handleMove = (event: PointerEvent) => {
            handleVoicePressMove(event.clientX);
        };
        const handleEnd = () => {
            void handleVoicePressEnd();
        };

        window.addEventListener('pointermove', handleMove);
        window.addEventListener('pointerup', handleEnd);
        window.addEventListener('pointercancel', handleEnd);

        return () => {
            window.removeEventListener('pointermove', handleMove);
            window.removeEventListener('pointerup', handleEnd);
            window.removeEventListener('pointercancel', handleEnd);
        };
    }, [handleVoicePressEnd, handleVoicePressMove, voiceRecorder.state]);

    const handleGameAction = async (action: TruthOrDareGameAction, categoryCode?: string) => {
        if (!sessionId) return;
        try {
            const game = await gamesApi.action(sessionId, action, categoryCode);
            setActiveGameSessionCache(queryClient, sessionId, game);
            await refreshMember();
            void refetchMessages();
        } catch (err) {
            if (isPlanGateError(err)) {
                toast({ title: resolveApiErrorMessage(err, t) });
                navigate('/plans');
            } else {
                toast({
                    title: t('common.error'),
                    description: resolveApiErrorMessage(err, t),
                    variant: 'destructive',
                });
            }
            throw err;
        }
    };

    const handleStartGame = async () => {
        if (!sessionId || !gameMode) return;
        setStartingGame(true);
        setGameStartError(null);
        try {
            const game = await gamesApi.start(sessionId, gameMode);
            setActiveGameSessionCache(queryClient, sessionId, game);
            await refreshMember();
            setGameStartOpen(false);
            void refetchMessages();
        } catch (err) {
            if (isPlanGateError(err)) {
                const message = resolveApiErrorMessage(err, t);
                setGameStartError(message);
                toast({ title: message });
                navigate('/plans');
            } else {
                const message = resolveApiErrorMessage(err, t);
                setGameStartError(message);
                toast({ title: t('common.error'), description: message, variant: 'destructive' });
            }
        } finally {
            setStartingGame(false);
        }
    };

    const handleAiSuggest = async () => {
        if (!sessionId || aiSuggesting) return;
        setAiSuggesting(true);
        try {
            const result = await chatApi.suggestReply(sessionId);
            if (result.text) {
                setText(result.text);
            }
            await refreshMember();
        } catch (err) {
            if (isPlanGateError(err)) {
                toast({ title: resolveApiErrorMessage(err, t) });
                navigate('/plans');
            } else {
                toast({
                    title: t('common.error'),
                    description: resolveApiErrorMessage(err, t),
                    variant: 'destructive',
                });
            }
        } finally {
            setAiSuggesting(false);
        }
    };

    const handleGameAiAsk = async () => {
        if (!sessionId || gameAiAsking) return;
        setGameAiAsking(true);
        try {
            const game = await gamesApi.aiGenerateQuestion(sessionId);
            setActiveGameSessionCache(queryClient, sessionId, game);
            await refreshMember();
            void refetchMessages();
        } catch (err) {
            if (isPlanGateError(err)) {
                toast({ title: resolveApiErrorMessage(err, t) });
                navigate('/plans');
            } else {
                toast({
                    title: t('common.error'),
                    description: resolveApiErrorMessage(err, t),
                    variant: 'destructive',
                });
            }
        } finally {
            setGameAiAsking(false);
        }
    };

    useEffect(() => {
        if (!isGameActive && sessionId) {
            void refetchActiveGame();
        }
    }, [isGameActive, sessionId, refetchActiveGame, messages.length]);

    const handleShareProfile = async () => {
        if (!sessionId) return;
        setSharingProfile(true);
        try {
            const message = await chatApi.shareProfile(sessionId);
            refreshSessionCaches(sessionId, partnerId);
            void refetchMessages();
            toast({ title: t('chat.profileShared') });
            if (hasChatDeliveryWarning(message)) {
                toast({
                    title: t('chat.deliveryPendingTitle'),
                    description: t('chat.deliveryPendingDesc'),
                });
            }
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setSharingProfile(false);
        }
    };

    const handleReveal = async () => {
        if (!sessionId) return;
        setRevealing(true);
        setRevealError(null);
        try {
            const status = await matchApi.reveal(sessionId);
            await refreshMember();

            if (status.session?.partner) {
                queryClient.setQueryData(
                    ['chat-session', sessionId],
                    (old: ChatSession | undefined) =>
                        old ? { ...old, partner: status.session!.partner } : old,
                );
            }

            refreshSessionCaches(sessionId, status.session?.partner?.id ?? partnerId);
            setRevealOpen(false);
            setRevealError(null);
            setProfileOpen(true);
        } catch (err) {
            const message = resolveApiErrorMessage(err, t);
            setRevealError(message);

            if (isPlanGateError(err)) {
                toast({ title: message });
                navigate('/plans');
            } else {
                toast({ title: t('common.error'), description: message, variant: 'destructive' });
            }
        } finally {
            setRevealing(false);
        }
    };

    if (sessionLoading || !session) {
        return (
            <ChatWallpaperSurface className="flex h-full min-h-0 flex-1 items-center justify-center">
                <Loader2 className="h-8 w-8 animate-spin text-brand" />
            </ChatWallpaperSurface>
        );
    }

    return (
        <ChatWallpaperSurface className="relative flex h-full min-h-0 flex-1 flex-col">
            <ChatGameThemeLayer
                active={isGameActive}
                categoryCode={activeGame?.category_code ?? gameTheme?.categoryCode}
            />
            <ChatMessageActionMenu
                anchor={actionAnchor}
                onClose={closeActionMenu}
                onReply={handleReply}
                onReactionPick={handleReactionPick}
                onEdit={handleEdit}
                onDelete={(message) => {
                    void deleteMessage(message);
                }}
            />

            <ChatEditDeleteConfirmDialog
                open={editDeleteConfirmOpen}
                onOpenChange={setEditDeleteConfirmOpen}
                onConfirm={() => {
                    if (!editingMessage) {
                        return;
                    }
                    const target = editingMessage;
                    clearEditMode();
                    void deleteMessage(target);
                }}
            />

            <ChatReactionBurstLayer
                bursts={reactionBursts}
                onDone={dismissBurst}
            />

            <ChatMessageList
                listRef={listRef}
                topSentinelRef={topSentinelRef}
                bottomRef={bottomRef}
                messages={bubbleMessages}
                sessionId={sessionId}
                actionTarget={actionAnchor}
                onOpenActions={handleOpenActions}
                onReply={handleReply}
                onRemoveReaction={handleRemoveReaction}
                onOpenTimedMedia={handleOpenTimedMedia}
                onOpenPhoto={handleOpenPhoto}
                onOpenVideo={handleOpenVideo}
                onRetryFailed={outbound.handleRetryFailed}
                onMediaUrlsResolved={handleMediaUrlsResolved}
                openingTimedMediaMessageId={timedMedia.openingMessageId}
                locale={locale}
                systemLabel={t('chat.systemMessage')}
                formatDayLabel={formatDayLabel}
                loadingMore={loadingMore}
                scrollbarVisible={scrollbarVisible}
                headerInset
                deletingKeys={deletingKeys}
            />

            <input
                ref={outbound.fileInputRef}
                type="file"
                accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.txt"
                className="hidden"
                onChange={outbound.handleFileSelected}
            />

            <ChatMediaComposeSheet
                open={outbound.pendingMedia != null}
                file={outbound.pendingMedia?.file ?? null}
                mediaKind={outbound.pendingMedia?.mediaKind ?? null}
                previewUrl={outbound.pendingMedia?.previewUrl ?? null}
                caption={outbound.mediaCaption}
                mediaViewMode={outbound.mediaViewMode}
                mediaViewDurationSeconds={outbound.mediaViewDurationSeconds}
                onCaptionChange={outbound.setMediaCaption}
                onMediaViewModeChange={outbound.setMediaViewMode}
                onMediaViewDurationChange={outbound.setMediaViewDurationSeconds}
                onSend={() => void outbound.handleMediaComposeSend()}
                onCancel={outbound.handleMediaComposeCancel}
                sending={false}
                replyPreview={
                    replyTo ? (
                        <ChatReplyPreview
                            reply={{
                                id: replyTo.id,
                                sender_id: replyTo.sender_id,
                                content_type: replyTo.content_type,
                                body: replyTo.body,
                                media_ref: replyTo.media_ref,
                            }}
                            isFromSelf={
                                replyTo.sender_id != null &&
                                replyTo.sender_id === member?.id
                            }
                            onClear={() => setReplyTo(null)}
                            className="mx-0 mb-0"
                        />
                    ) : undefined
                }
            />

            <div className="relative shrink-0">
                <ChatScrollToBottom
                    visible={!isAtBottom}
                    unreadCount={unreadBelowCount}
                    ariaLabel={t('chat.scrollToBottom')}
                    onClick={handleJumpToBottom}
                    className="-top-14"
                />
                <ChatVoiceRecorderOverlay
                    active={voiceRecorder.state === 'recording'}
                    durationMs={voiceRecorder.durationMs}
                    cancelProgress={voiceCancelProgress}
                />
                {showAcceptPrompt && sessionId ? (
                    <DirectChatAcceptBar sessionId={sessionId} />
                ) : showResendCta ? (
                    <DirectMessageResendBar onClick={() => setDmComposeOpen(true)} />
                ) : (
                    <>
                        {isGameActive && activeGame && sessionId ? (
                            <ChatGameActionBar
                                game={activeGame}
                                sessionId={sessionId}
                                onAction={handleGameAction}
                            />
                        ) : null}
                        <ChatComposerToolbar
                            locale={locale}
                            onChatAiSuggest={
                                canCompose && !outbound.pendingMedia
                                    ? () => void handleAiSuggest()
                                    : undefined
                            }
                            chatAiSuggesting={aiSuggesting}
                            chatAiSuggestLabel={t('games.aiSuggestReply')}
                            showGameAi={isGameActive}
                            onGameAiAsk={
                                !outbound.pendingMedia ? () => void handleGameAiAsk() : undefined
                            }
                            gameAiAskEnabled={canGameAiAsk && !outbound.pendingMedia}
                            gameAiAsking={gameAiAsking}
                            gameAiAskLabel={t('games.aiGenerateQuestion')}
                            onOpenGames={
                                canStartGame
                                    ? () => {
                                          setGameStartError(null);
                                          setGameMode(gameModes[0]?.id ?? 'with_moderator');
                                          setGameStartOpen(true);
                                      }
                                    : undefined
                            }
                            gamesLabel={t('games.title')}
                        />
                        <ChatComposer
                            value={text}
                            onChange={setText}
                            onSend={handleComposerSend}
                            textDirection={locale === 'fa' ? 'rtl' : 'ltr'}
                            onAttach={
                                canCompose && !outbound.pendingMedia && !editingMessage
                                    ? outbound.handleAttachClick
                                    : undefined
                            }
                            attachLabel={t('chat.attachMedia')}
                            onVoicePressStart={
                                canCompose && !outbound.pendingMedia && !editingMessage
                                    ? handleVoicePressStart
                                    : undefined
                            }
                            onVoicePressMove={handleVoicePressMove}
                            voiceRecording={voiceRecorder.state === 'recording'}
                            sending={false}
                            disabled={!canCompose || outbound.pendingMedia != null}
                            placeholder={
                                canCompose
                                    ? t('chat.typeMessage')
                                    : session?.unmatched
                                      ? t('chat.unmatchedSession')
                                      : t('chat.sessionEnded')
                            }
                            replyPreview={
                                editingMessage && !outbound.pendingMedia ? (
                                    <ChatEditPreview
                                        body={editingMessage.body}
                                        onClear={clearEditMode}
                                    />
                                ) : replyTo && !outbound.pendingMedia ? (
                                    <ChatReplyPreview
                                        reply={{
                                            id: replyTo.id,
                                            sender_id: replyTo.sender_id,
                                            content_type: replyTo.content_type,
                                            body: replyTo.body,
                                            media_ref: replyTo.media_ref,
                                        }}
                                        isFromSelf={
                                            replyTo.sender_id != null &&
                                            replyTo.sender_id === member?.id
                                        }
                                        onClear={() => setReplyTo(null)}
                                    />
                                ) : undefined
                            }
                        />
                    </>
                )}
            </div>

            {partnerId != null ? (
                <DirectMessageComposeSheet
                    userId={partnerId}
                    open={dmComposeOpen}
                    onOpenChange={setDmComposeOpen}
                    targetVerified={partnerVerified}
                    navigateOnSend={false}
                    onSent={() => {
                        if (sessionId) {
                            void queryClient.invalidateQueries({
                                queryKey: ['chat-session', sessionId],
                            });
                            void refetchMessages();
                        }
                    }}
                />
            ) : null}

            <ChatPhotoViewer
                open={activePhoto != null}
                src={activePhoto?.url ?? null}
                allowSave={activePhoto?.allowSave ?? true}
                onClose={() => setActivePhoto(null)}
            />

            <ChatVideoViewer
                open={activeVideo != null}
                src={activeVideo}
                onClose={() => setActiveVideo(null)}
            />

            <ChatPhotoViewer
                open={timedMedia.photoViewer != null}
                src={timedMedia.photoViewer?.mediaUrl ?? null}
                allowSave={false}
                onClose={() => void timedMedia.closePhoto()}
            />

            {timedMedia.videoViewer ? (
                <div className="fixed inset-0 z-[300] flex items-center justify-center bg-black/95 p-4">
                    <div className="w-full max-w-lg">
                        <ChatVideoPlayer
                            src={timedMedia.videoViewer.mediaUrl}
                            countdownSeconds={timedMedia.videoViewer.durationSeconds}
                            onCountdownEnd={() => void timedMedia.closeVideo()}
                            className="max-h-[80vh]"
                        />
                    </div>
                </div>
            ) : null}

            <div
                className={cn(
                    'pointer-events-none absolute inset-x-0 top-0 flex flex-col',
                    profileOpen ? 'z-[190]' : 'z-20',
                )}
            >
                <ChatHeader
                    className="pointer-events-auto"
                    partnerLabel={partnerLabel}
                    partnerVerified={partnerVerified}
                    partnerInitial={partnerInitial}
                    partnerAvatarUrl={partnerAvatarUrl}
                    statusSubtitle={partnerStatusSubtitle}
                    profileExpanded={profileOpen}
                    matchedViaLike={Boolean(session?.matched_via_like)}
                    onBack={() => navigate('/chat')}
                    onOpenProfile={() => setProfileOpen((open) => !open)}
                />

                {isGameActive && activeGame ? (
                    <ChatGamePinnedBar
                        game={activeGame}
                        memberId={member?.id}
                        onEndGame={() => setGameEndOpen(true)}
                    />
                ) : null}

                <ChatProfilePanel
                    className="pointer-events-auto"
                    open={profileOpen}
                    onOpenChange={setProfileOpen}
                    partnerLabel={partnerLabel}
                    partnerInitial={partnerInitial}
                    partnerAnonymous={partnerAnonymous}
                    partnerId={partnerId}
                    isRandomMatch={isRandomMatch}
                    productLine={session?.product_line}
                    sessionId={sessionId}
                    startedAt={session?.started_at}
                    locale={locale}
                    canUnmatch={
                        Boolean(sessionId && partnerId) &&
                        session?.product_line !== 'Support' &&
                        session?.status === 'Active' &&
                        !session?.unmatched
                    }
                    onReveal={
                        isRandomMatch && partnerAnonymous
                            ? () => {
                                  setRevealError(null);
                                  setRevealOpen(true);
                              }
                            : undefined
                    }
                    onShareProfile={isRandomMatch ? () => void handleShareProfile() : undefined}
                    sharingProfile={sharingProfile}
                    onUnmatched={() => {
                        setProfileOpen(false);
                        navigate('/chat');
                    }}
                />
            </div>

            <ChatOnboardingTour open={tourOpen} onClose={() => setTourOpen(false)} />

            <ConfirmSheet
                open={revealOpen}
                onOpenChange={(open) => {
                    setRevealOpen(open);
                    if (!open) setRevealError(null);
                }}
                title={t('chat.revealProfile')}
                description={t('chat.revealConfirm')}
                error={revealError}
                cancelLabel={t('common.cancel')}
                confirmLabel={t('common.confirm')}
                onConfirm={handleReveal}
                confirming={revealing}
            />

            <ChatGameStartSheet
                open={gameStartOpen}
                onOpenChange={setGameStartOpen}
                modes={gameModes}
                selectedMode={gameMode}
                onSelectMode={setGameMode}
                onStart={() => void handleStartGame()}
                starting={startingGame}
                error={gameStartError}
            />

            <ConfirmSheet
                open={gameEndOpen}
                onOpenChange={setGameEndOpen}
                title={t('games.endConfirmTitle')}
                description={t('games.endConfirmDesc')}
                cancelLabel={t('common.cancel')}
                confirmLabel={t('games.actions.end')}
                destructive
                confirming={endingGame}
                onConfirm={() => {
                    if (!sessionId) return;
                    setEndingGame(true);
                    void handleGameAction('end_game')
                        .then(() => setGameEndOpen(false))
                        .finally(() => setEndingGame(false));
                }}
            />
        </ChatWallpaperSurface>
    );
}
