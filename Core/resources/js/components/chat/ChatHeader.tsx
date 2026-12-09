import { ChevronDown, ThumbsUp } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { ChatBackIcon } from '@/components/icons/chat/ChatBackIcon';
import { ChatIconButton } from '@/components/chat/ChatIconButton';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { UserDisplayName } from '@/components/ui/verified-badge';
import { cn } from '@/lib/utils';

interface ChatHeaderProps {
    partnerLabel: string;
    partnerVerified?: boolean;
    partnerInitial: string;
    partnerAvatarUrl?: string | null;
    statusSubtitle?: string;
    profileExpanded?: boolean;
    matchedViaLike?: boolean;
    onBack: () => void;
    onOpenProfile: () => void;
    className?: string;
}

export function ChatHeader({
    partnerLabel,
    partnerVerified = false,
    partnerInitial,
    partnerAvatarUrl,
    statusSubtitle = '',
    profileExpanded = false,
    matchedViaLike = false,
    onBack,
    onOpenProfile,
    className,
}: ChatHeaderProps) {
    const { t } = useTranslation();

    return (
        <header
            className={cn(
                'z-20 flex h-[52px] items-center gap-1.5 border-b border-border/80 bg-card/95 px-1.5 shadow-sm backdrop-blur-md safe-top',
                className,
            )}
        >
            <ChatIconButton onClick={onBack} aria-label={t('common.back')} className="shrink-0">
                <ChatBackIcon />
            </ChatIconButton>

            <button
                type="button"
                onClick={onOpenProfile}
                className={cn(
                    'flex min-w-0 flex-1 items-center gap-2.5 rounded-xl px-2 py-1.5 text-start transition-colors',
                    'hover:bg-muted active:bg-muted',
                )}
            >
                <Avatar className="h-9 w-9 shrink-0 ring-2 ring-card">
                    {partnerAvatarUrl && <AvatarImage src={partnerAvatarUrl} alt="" />}
                    <AvatarFallback className="bg-gradient-to-br from-brand/20 to-brand/5 text-sm font-semibold text-brand">
                        {partnerInitial}
                    </AvatarFallback>
                </Avatar>

                <div className="min-w-0 flex-1">
                    <div className="flex min-w-0 items-center gap-1.5">
                        <UserDisplayName
                            verified={partnerVerified}
                            className="truncate text-[15px] font-semibold leading-tight text-foreground"
                        >
                            {partnerLabel}
                        </UserDisplayName>
                        {matchedViaLike ? (
                            <span
                                className="inline-flex shrink-0 items-center justify-center"
                                title={t('likes.matchBadge')}
                                aria-label={t('likes.matchBadge')}
                            >
                                <ThumbsUp
                                    className={cn(
                                        'h-4 w-4 fill-rose-500 text-rose-500',
                                        'animate-[likes-match-pulse_1.6s_ease-in-out_infinite]',
                                        'motion-reduce:animate-none',
                                    )}
                                />
                            </span>
                        ) : null}
                    </div>
                    {statusSubtitle ? (
                        <p className="truncate text-xs text-muted-foreground">{statusSubtitle}</p>
                    ) : null}
                </div>

                <ChevronDown
                    className={cn(
                        'h-4 w-4 shrink-0 text-muted-foreground transition-transform duration-300 ease-out motion-reduce:transition-none',
                        profileExpanded && 'rotate-180',
                    )}
                    aria-hidden
                />
            </button>

            <style>{`
                @keyframes likes-match-pulse {
                    0%, 100% { transform: scale(1); opacity: 1; }
                    50% { transform: scale(1.18); opacity: 0.85; }
                }
            `}</style>
        </header>
    );
}
