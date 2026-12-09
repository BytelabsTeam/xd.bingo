import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { useLocation, useNavigate, type Location } from 'react-router-dom';
import { accountApi } from '@/api/account';
import { devApi } from '@/api/dev';
import { RegistrationChatHeader } from '@/components/auth/RegistrationChatHeader';
import { RegistrationChatMatchPreview } from '@/components/auth/RegistrationChatMatchPreview';
import { RegistrationChatPhotoStrip } from '@/components/auth/RegistrationChatPhotoStrip';
import { RegistrationChatQuickReplies } from '@/components/auth/RegistrationChatQuickReplies';
import { OnboardingAppearanceChips } from '@/components/onboarding/OnboardingAppearanceChips';
import { OnboardingLookingForChips } from '@/components/onboarding/OnboardingLookingForChips';
import { RegistrationLocationConfirmCard } from '@/components/auth/RegistrationLocationConfirmCard';
import { RegistrationGeocodingDebugPanel } from '@/components/auth/RegistrationGeocodingDebugPanel';
import type { ChatBubbleMessage } from '@/components/chat/ChatBubble';
import { ChatComposer } from '@/components/chat/ChatComposer';
import { ChatMessageList } from '@/components/chat/ChatMessageList';
import { ChatWallpaperSurface } from '@/components/chat/ChatWallpaperSurface';
import { PageTransition } from '@/components/layout/PageTransition';
import { useAiOnboardingChatFlow } from '@/hooks/useAiOnboardingChatFlow';
import { useAuth } from '@/hooks/useAuth';
import { useChatScrollbarVisibility } from '@/hooks/useChatScrollbarVisibility';
import { useLocale } from '@/hooks/useLocale';
import { useRegistrationChatFlow } from '@/hooks/useRegistrationChatFlow';
import { postAuthRedirectPath } from '@/lib/post-auth-redirect';
import { welcomeMessageText } from '@/lib/welcome-chat';
import { cn, formatChatDayLabel } from '@/lib/utils';

type WelcomePhase = 'auth' | 'onboarding';

function formatMissingRequirement(
    key: string,
    t: (translationKey: string, options?: { defaultValue?: string }) => string,
): string {
    const translated = t(`onboarding.missing.${key}`, { defaultValue: '' });
    return translated || key;
}

export function LoginPage() {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const navigate = useNavigate();
    const location = useLocation();
    const { isAuthenticated, isLoading, member, completeSession } = useAuth();
    const isDev = import.meta.env.DEV;

    const [phase, setPhase] = useState<WelcomePhase>('auth');
    const [draft, setDraft] = useState('');
    const [devLoading, setDevLoading] = useState(false);
    const fileInputRef = useRef<HTMLInputElement>(null);
    const listRef = useRef<HTMLDivElement>(null);
    const bottomRef = useRef<HTMLDivElement>(null);
    const { scrollbarVisible } = useChatScrollbarVisibility(listRef, true);

    const handleAuthenticated = useCallback(() => {
        setPhase('onboarding');
    }, []);

    const handleOnboardingComplete = useCallback(() => {
        const from = (location.state as { from?: Location } | null)?.from;
        navigate(postAuthRedirectPath(true, from), { replace: true });
    }, [location.state, navigate]);

    const authFlow = useRegistrationChatFlow({ onAuthenticated: handleAuthenticated });

    const onboardingEnabled =
        phase === 'onboarding' && isAuthenticated && !!member && !member.onboarding_completed;

    const onboardingFlow = useAiOnboardingChatFlow({
        enabled: onboardingEnabled,
        onComplete: handleOnboardingComplete,
    });

    useEffect(() => {
        if (isLoading) {
            return;
        }

        if (isAuthenticated && member?.onboarding_completed) {
            handleOnboardingComplete();
            return;
        }

        if (isAuthenticated && member && !member.onboarding_completed) {
            setPhase('onboarding');
            return;
        }

        if (!isAuthenticated) {
            setPhase('auth');
        }
    }, [handleOnboardingComplete, isAuthenticated, isLoading, member]);

    const { data: seedLogins = [] } = useQuery({
        queryKey: ['dev-seed-logins'],
        queryFn: devApi.seedLogins,
        enabled: isDev,
        retry: false,
    });

    const activeMessages =
        phase === 'auth'
            ? authFlow.messages
            : [
                  ...authFlow.messages,
                  ...onboardingFlow.messages,
                  ...(onboardingFlow.typingMessage ? [onboardingFlow.typingMessage] : []),
              ];

    const bubbleMessages = useMemo<ChatBubbleMessage[]>(
        () =>
            activeMessages.map((message) => {
                const photoUrl = message.userPhotoUrl;
                const text = photoUrl ? null : welcomeMessageText(message, t);

                return {
                    id: message.id,
                    sender_id: message.role === 'user' ? 1 : 0,
                    content_type: photoUrl ? 'Image' : 'Text',
                    body: text,
                    media_kind: photoUrl ? 'Image' : null,
                    media_url: photoUrl ?? null,
                    system_event: null,
                    created_at: message.created_at,
                    isOwn: message.role === 'user',
                    typing: message.typing,
                };
            }),
        [activeMessages, t],
    );

    const dayLabels = useMemo(
        () => ({
            today: t('chat.today'),
            yesterday: t('chat.yesterday'),
        }),
        [t],
    );

    const formatDayLabel = useCallback(
        (iso: string) => formatChatDayLabel(iso, locale, dayLabels),
        [dayLabels, locale],
    );

    useEffect(() => {
        bottomRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }, [bubbleMessages.length, authFlow.quickReplies.length, onboardingFlow.quickReplies.length, authFlow.busy, onboardingFlow.busy, onboardingFlow.typingMessage]);

    const isOnboardingPhase = phase === 'onboarding';
    const busy = isOnboardingPhase ? onboardingFlow.busy : authFlow.busy;
    const composerDisabled = isOnboardingPhase ? onboardingFlow.composerDisabled : authFlow.composerDisabled;
    const composerPlaceholder = isOnboardingPhase
        ? onboardingFlow.composerPlaceholder
        : authFlow.composerPlaceholder;
    const canAttachPhoto = onboardingEnabled && onboardingFlow.canAttachPhoto;

    const handleSend = () => {
        const text = draft.trim();
        if (!text || composerDisabled) {
            return;
        }

        setDraft('');
        if (isOnboardingPhase) {
            void onboardingFlow.handleUserMessage(text);
            return;
        }

        void authFlow.handleUserMessage(text);
    };

    const handleAttach = () => {
        if (!canAttachPhoto) {
            return;
        }

        fileInputRef.current?.click();
    };

    const handleSeedLogin = async (externalUserId: string) => {
        setDevLoading(true);
        try {
            const response = await accountApi.login(externalUserId);
            const sessionMember = await completeSession(response.token, response.member);
            if (!sessionMember.onboarding_completed) {
                setPhase('onboarding');
                return;
            }

            const from = (location.state as { from?: Location } | null)?.from;
            navigate(postAuthRedirectPath(true, from), { replace: true });
        } finally {
            setDevLoading(false);
        }
    };

    if (isLoading) {
        return (
            <PageTransition className="mx-auto flex h-dvh w-full max-w-[430px] flex-col overflow-hidden bg-background shadow-xl shadow-black/5">
                <RegistrationChatHeader subtitleKey="auth.chat.assistantSubtitle" />
                <div className="flex flex-1 flex-col gap-4 p-6">
                    <div className="h-12 w-3/4 animate-pulse rounded-2xl bg-muted" />
                    <div className="h-12 w-2/3 animate-pulse self-end rounded-2xl bg-muted" />
                </div>
            </PageTransition>
        );
    }

    return (
        <PageTransition className="mx-auto flex h-dvh w-full max-w-[430px] flex-col overflow-hidden bg-background shadow-xl shadow-black/5">
            <RegistrationChatHeader
                subtitleKey={
                    isOnboardingPhase ? 'auth.chat.onboardingSubtitle' : 'auth.chat.assistantSubtitle'
                }
            />
            <ChatWallpaperSurface className="flex min-h-0 flex-1 flex-col">
                {isOnboardingPhase && onboardingFlow.missingRequirements.length > 0 && !onboardingFlow.profileTextSynthesisPending && (
                    <div className="z-10 shrink-0 px-3 pt-2">
                        <div className="rounded-2xl border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-sm">
                            <p className="font-medium">{t('onboarding.missingTitle')}</p>
                            <p className="mt-1 text-muted-foreground">
                                {onboardingFlow.missingRequirements
                                    .map((key) => formatMissingRequirement(key, t))
                                    .join('، ')}
                            </p>
                        </div>
                    </div>
                )}

                {isOnboardingPhase && onboardingFlow.loading && onboardingFlow.messages.length === 0 && (
                    <div className="z-10 shrink-0 px-3 pt-2 text-center text-sm text-muted-foreground">
                        {t('auth.chat.onboardingLoading')}
                    </div>
                )}

                <ChatMessageList
                    listRef={listRef}
                    bottomRef={bottomRef}
                    messages={bubbleMessages}
                    locale={locale}
                    systemLabel={t('chat.systemMessage')}
                    formatDayLabel={formatDayLabel}
                    loadingMore={false}
                    scrollbarVisible={scrollbarVisible}
                />

                {!isOnboardingPhase && authFlow.canResendOtp && authFlow.resendLabel ? (
                    <div className="z-10 shrink-0 px-4 pb-2 text-center">
                        <button
                            type="button"
                            onClick={() => void authFlow.handleResendOtp()}
                            disabled={busy}
                            className="text-sm font-medium text-brand hover:underline disabled:opacity-50"
                        >
                            {authFlow.resendLabel}
                        </button>
                    </div>
                ) : !isOnboardingPhase && authFlow.resendLabel && !authFlow.canResendOtp ? (
                    <div className="z-10 shrink-0 px-4 pb-2 text-center text-sm text-muted-foreground" dir="ltr">
                        {authFlow.resendLabel}
                    </div>
                ) : null}

                {!isOnboardingPhase && (
                    <RegistrationChatQuickReplies
                        replies={authFlow.quickReplies}
                        disabled={busy}
                        onSelect={authFlow.handleQuickReply}
                    />
                )}

                {isOnboardingPhase && onboardingFlow.awaitingLocationConfirmation && onboardingFlow.status?.pending_location && (
                    <RegistrationLocationConfirmCard
                        pendingLocation={onboardingFlow.status.pending_location}
                        disabled={busy}
                        onConfirm={() => onboardingFlow.handleQuickReply('yes')}
                        onReject={() => onboardingFlow.handleQuickReply('no')}
                    />
                )}

                {isOnboardingPhase
                    && onboardingFlow.status?.geocoding_debug != null
                    && onboardingFlow.status.geocoding_debug.length > 0 && (
                    <RegistrationGeocodingDebugPanel entries={onboardingFlow.status.geocoding_debug} />
                )}

                {isOnboardingPhase && onboardingFlow.quickReplies.length > 0 && !onboardingFlow.awaitingLocationConfirmation && (
                    <RegistrationChatQuickReplies
                        replies={onboardingFlow.quickReplies}
                        disabled={busy}
                        onSelect={onboardingFlow.handleQuickReply}
                    />
                )}

                {isOnboardingPhase && onboardingFlow.lookingForOptions && (
                    <OnboardingLookingForChips
                        key="looking-for"
                        selection={onboardingFlow.lookingForOptions}
                        disabled={busy}
                        onSubmit={(value) => void onboardingFlow.handleLookingForSelection(value)}
                    />
                )}

                {isOnboardingPhase && onboardingFlow.appearanceSelection && (
                    <OnboardingAppearanceChips
                        key={onboardingFlow.appearanceSelection.group_slug}
                        selection={onboardingFlow.appearanceSelection}
                        disabled={busy}
                        onSubmit={(ids) => void onboardingFlow.handleAppearanceSelection(ids)}
                    />
                )}

                {isOnboardingPhase && onboardingFlow.photoPhaseActive && (
                    <>
                        <RegistrationChatPhotoStrip
                            photos={onboardingFlow.status?.photos ?? []}
                            uploading={busy}
                            disabled={!onboardingFlow.canAttachPhoto}
                            onUpload={(file) => void onboardingFlow.handlePhotoUpload(file)}
                            onDelete={(photoId) => void onboardingFlow.handleDeletePhoto(photoId)}
                            onSetPrimary={(photoId) => void onboardingFlow.handleSetPrimaryPhoto(photoId)}
                        />
                        {onboardingFlow.canSkipPhoto && (
                            <div className="z-10 shrink-0 px-3 pb-2">
                                <button
                                    type="button"
                                    disabled={busy}
                                    onClick={() => void onboardingFlow.handleSkipPhoto()}
                                    className={cn(
                                        'chat-glass-surface w-full rounded-full px-4 py-2.5 text-sm font-medium text-muted-foreground ring-1 ring-border/60',
                                        'transition-all hover:bg-muted/40 active:scale-[0.99] disabled:opacity-50',
                                    )}
                                >
                                    {t('onboarding.skipPhoto')}
                                </button>
                            </div>
                        )}
                    </>
                )}

                {isOnboardingPhase && onboardingFlow.matchPreviewActive && onboardingFlow.currentMatchCandidate && onboardingFlow.matchPreview && (
                    <RegistrationChatMatchPreview
                        candidate={onboardingFlow.currentMatchCandidate}
                        index={onboardingFlow.matchPreview.feedback.current_index}
                        total={onboardingFlow.matchPreview.feedback.total}
                        disabled={busy}
                        onSubmit={(candidateId, liked, reason) =>
                            void onboardingFlow.handleMatchFeedback(candidateId, liked, reason)
                        }
                    />
                )}

                {isOnboardingPhase && onboardingFlow.canFinish && (
                    <div className="z-10 shrink-0 px-3 pb-2">
                        <button
                            type="button"
                            disabled={busy}
                            onClick={() => void onboardingFlow.handleComplete()}
                            className={cn(
                                'chat-glass-surface w-full rounded-full px-4 py-2.5 text-sm font-semibold text-brand ring-1 ring-brand/20',
                                'transition-all hover:bg-brand/10 active:scale-[0.99] disabled:opacity-50',
                            )}
                        >
                            {t('auth.chat.finishProfile')}
                        </button>
                    </div>
                )}

                <input
                    ref={fileInputRef}
                    type="file"
                    accept="image/*"
                    className="hidden"
                    onChange={(e) => {
                        const file = e.target.files?.[0];
                        if (file && canAttachPhoto) {
                            void onboardingFlow.handlePhotoUpload(file);
                        }
                        e.target.value = '';
                    }}
                />

                <ChatComposer
                    value={draft}
                    onChange={setDraft}
                    onSend={handleSend}
                    onAttach={handleAttach}
                    attachLabel={t('chat.attachMedia')}
                    attachDisabled={!canAttachPhoto}
                    sending={busy}
                    placeholder={composerPlaceholder}
                    disabled={composerDisabled}
                />
            </ChatWallpaperSurface>

            {isDev && seedLogins.length > 0 && phase === 'auth' && (
                <div className="shrink-0 border-t border-border/80 bg-card/95 px-4 py-3">
                    <p className="mb-2 text-xs font-medium text-muted-foreground">{t('auth.devSeedTitle')}</p>
                    <div className="flex gap-2 overflow-x-auto pb-1">
                        {seedLogins.slice(0, 8).map((login) => (
                            <button
                                key={login.external_user_id}
                                type="button"
                                disabled={devLoading || busy}
                                onClick={() => void handleSeedLogin(login.external_user_id)}
                                className={cn(
                                    'shrink-0 rounded-full border border-dashed border-border px-3 py-1.5 text-xs',
                                    'hover:bg-muted disabled:opacity-50',
                                )}
                            >
                                {login.display_name ?? login.external_user_id}
                            </button>
                        ))}
                    </div>
                </div>
            )}
        </PageTransition>
    );
}
