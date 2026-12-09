import { useCallback, useEffect, useRef, useState, type PointerEvent as ReactPointerEvent } from 'react';
import { Eye, Share2, Shield, Sparkles } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { profileApi } from '@/api/profile';
import { LikeMemberButton } from '@/components/likes/LikeMemberButton';
import { PublicProfileBody } from '@/components/profile/PublicProfileBody';
import { UserDisplayName } from '@/components/ui/verified-badge';
import { isVerifiedMember } from '@/lib/verification';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { UnmatchMemberButton } from '@/components/chat/UnmatchMemberButton';
import { BlockMemberButton } from '@/components/safety/BlockMemberButton';
import { ReportUserSheet } from '@/components/safety/ReportUserSheet';
import { cn, formatTime } from '@/lib/utils';
import type { ChatProductLine } from '@/types/api';

const DRAG_DISMISS_PX = 96;

interface ChatProfilePanelProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    partnerLabel: string;
    partnerInitial: string;
    partnerAnonymous: boolean;
    partnerId?: number | null;
    isRandomMatch: boolean;
    productLine: ChatProductLine | undefined;
    sessionId?: number | null;
    startedAt: string | null | undefined;
    locale: string;
    canUnmatch?: boolean;
    onReveal?: () => void;
    onShareProfile?: () => void;
    sharingProfile?: boolean;
    onUnmatched?: () => void;
    className?: string;
}

function productLineLabel(productLine: ChatProductLine | undefined, t: (key: string) => string): string {
    switch (productLine) {
        case 'RandomMatch':
            return t('chat.randomMatchChat');
        case 'AnonymousLink':
            return t('chat.anonymousLinkChat');
        case 'DirectRequest':
            return t('chat.directRequestChat');
        case 'DirectChat':
            return t('chat.directChatChat');
        default:
            return t('chat.title');
    }
}

export function ChatProfilePanel({
    open,
    onOpenChange,
    partnerLabel,
    partnerInitial,
    partnerAnonymous,
    partnerId,
    isRandomMatch,
    productLine,
    sessionId,
    startedAt,
    locale,
    canUnmatch = false,
    onReveal,
    onShareProfile,
    sharingProfile = false,
    onUnmatched,
    className,
}: ChatProfilePanelProps) {
    const { t } = useTranslation();
    const [dragY, setDragY] = useState(0);
    const [dragging, setDragging] = useState(false);
    const dragYRef = useRef(0);
    const dragStartYRef = useRef<number | null>(null);
    const draggingRef = useRef(false);

    const showPublicProfile = !partnerAnonymous && partnerId != null;

    const {
        data: publicProfile,
        isLoading: profileLoading,
        isError: profileError,
    } = useQuery({
        queryKey: ['public-profile', partnerId],
        queryFn: () => profileApi.getPublic(partnerId!),
        enabled: open && showPublicProfile,
    });

    useEffect(() => {
        if (!open) {
            setDragY(0);
            setDragging(false);
            dragYRef.current = 0;
            dragStartYRef.current = null;
            draggingRef.current = false;
        }
    }, [open]);

    const onDragPointerDown = useCallback((e: ReactPointerEvent<HTMLDivElement>) => {
        if (e.button !== 0) return;
        draggingRef.current = true;
        setDragging(true);
        dragStartYRef.current = e.clientY;
        e.currentTarget.setPointerCapture(e.pointerId);
    }, []);

    const onDragPointerMove = useCallback((e: ReactPointerEvent<HTMLDivElement>) => {
        if (!draggingRef.current || dragStartYRef.current == null) return;
        const dy = e.clientY - dragStartYRef.current;
        const next = Math.min(0, dy);
        dragYRef.current = next;
        setDragY(next);
    }, []);

    const endDrag = useCallback(
        (e: ReactPointerEvent<HTMLDivElement>) => {
            if (!draggingRef.current) return;
            draggingRef.current = false;
            setDragging(false);
            dragStartYRef.current = null;
            if (e.currentTarget.hasPointerCapture(e.pointerId)) {
                e.currentTarget.releasePointerCapture(e.pointerId);
            }
            if (dragYRef.current <= -DRAG_DISMISS_PX) {
                onOpenChange(false);
            }
            dragYRef.current = 0;
            setDragY(0);
        },
        [onOpenChange],
    );

    return (
        <div
            className={cn(
                'relative z-10 overflow-hidden bg-card/95 backdrop-blur-md shadow-lg',
                'transition-[max-height] duration-300 ease-out motion-reduce:transition-none',
                open
                    ? 'max-h-[calc(100dvh-52px-env(safe-area-inset-top,0px))] border-b border-border/80'
                    : 'max-h-0',
                dragging && 'transition-none',
                className,
            )}
            aria-expanded={open}
            aria-hidden={!open}
        >
            <div
                className={cn(
                    'flex max-h-[calc(100dvh-52px-env(safe-area-inset-top,0px))] flex-col motion-reduce:animate-none',
                    open && dragY === 0
                        ? 'animate-in fade-in slide-in-from-top-2 duration-300 ease-out'
                        : !open && 'animate-out fade-out slide-out-to-top-2 duration-300 ease-out',
                )}
                style={dragY !== 0 ? { transform: `translateY(${dragY}px)` } : undefined}
            >
                <div
                    className="flex shrink-0 touch-none flex-col items-center"
                    onPointerDown={onDragPointerDown}
                    onPointerMove={onDragPointerMove}
                    onPointerUp={endDrag}
                    onPointerCancel={endDrag}
                >
                    <div className="flex w-full cursor-grab justify-center py-2.5 active:cursor-grabbing">
                        <div className="h-1 w-10 rounded-full bg-border" aria-hidden />
                    </div>
                </div>

                <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain px-6 pb-6 pt-1">
                    {showPublicProfile ? (
                        <>
                            <PublicProfileBody
                                profile={publicProfile}
                                loading={profileLoading}
                                error={profileError}
                                fallbackInitial={partnerInitial}
                                avatarSize="lg"
                            />
                            <p className="mt-2 text-center text-sm text-muted-foreground">
                                {productLineLabel(productLine, t)}
                            </p>
                            <span className="mx-auto mt-3 flex w-fit items-center gap-1.5 rounded-full bg-emerald-500/15 px-3 py-1 text-xs font-medium text-emerald-700">
                                {t('chat.profileRevealed')}
                            </span>
                        </>
                    ) : (
                        <div className="flex flex-col items-center text-center">
                            <Avatar className="h-24 w-24 ring-4 ring-muted">
                                <AvatarFallback className="bg-gradient-to-br from-brand/25 to-brand/5 text-3xl font-semibold text-brand">
                                    {partnerInitial}
                                </AvatarFallback>
                            </Avatar>

                            <UserDisplayName
                                verified={isVerifiedMember(publicProfile?.verification_status)}
                                as="h2"
                                className="mt-4 justify-center text-xl font-bold text-foreground"
                            >
                                {partnerLabel}
                            </UserDisplayName>

                            <p className="mt-1 text-sm text-muted-foreground">
                                {productLineLabel(productLine, t)}
                            </p>

                            <span className="mt-3 inline-flex items-center gap-1.5 rounded-full bg-muted px-3 py-1 text-xs font-medium text-muted-foreground">
                                <Shield className="h-3.5 w-3.5" />
                                {t('chat.profileHidden')}
                            </span>
                        </div>
                    )}

                    <div className="mt-6 space-y-3">
                        {startedAt && (
                            <div className="flex items-center justify-between rounded-2xl bg-muted px-4 py-3.5">
                                <span className="text-sm text-muted-foreground">{t('chat.chatStarted')}</span>
                                <span className="text-sm font-medium text-foreground">
                                    {formatTime(startedAt, locale)}
                                </span>
                            </div>
                        )}

                        {isRandomMatch && (
                            <div className="flex items-start gap-3 rounded-2xl bg-muted px-4 py-3.5">
                                <Sparkles className="mt-0.5 h-4 w-4 shrink-0 text-brand" />
                                <p className="text-sm leading-relaxed text-muted-foreground">
                                    {partnerAnonymous
                                        ? t('chat.anonymousProfileDesc')
                                        : t('chat.revealedProfileDesc')}
                                </p>
                            </div>
                        )}
                    </div>

                    {showPublicProfile && partnerId ? (
                        <LikeMemberButton
                            userId={partnerId}
                            liked={Boolean(publicProfile?.liked)}
                            className="mt-6 w-full rounded-2xl"
                            size="lg"
                            onLiked={(info) => {
                                if (!info.alreadyChatting) {
                                    onOpenChange(false);
                                }
                            }}
                        />
                    ) : null}

                    {isRandomMatch && partnerAnonymous && onReveal && (
                        <Button className="mt-6 w-full rounded-2xl" size="lg" onClick={onReveal}>
                            <Eye className="h-4 w-4" />
                            {t('chat.revealProfile')}
                        </Button>
                    )}

                    {isRandomMatch && onShareProfile && (
                        <Button
                            className="mt-3 w-full rounded-2xl"
                            variant="outline"
                            size="lg"
                            onClick={onShareProfile}
                            disabled={sharingProfile}
                        >
                            <Share2 className="h-4 w-4" />
                            {sharingProfile ? t('common.loading') : t('chat.shareProfile')}
                        </Button>
                    )}

                    {partnerId && (
                        <div className="mt-4 flex flex-wrap gap-2">
                            {canUnmatch && sessionId != null ? (
                                <UnmatchMemberButton
                                    sessionId={sessionId}
                                    onUnmatched={onUnmatched}
                                />
                            ) : null}
                            <BlockMemberButton userId={partnerId} />
                            <ReportUserSheet userId={partnerId} />
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
