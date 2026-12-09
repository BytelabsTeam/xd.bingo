import { useEffect } from 'react';
import { createPortal } from 'react-dom';
import { Loader2, MessageCircle } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { ChatInboxItem } from '@/types/api';

interface SessionPickerSheetProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    sessions: ChatInboxItem[];
    loading?: boolean;
    onSelect: (sessionId: number) => void;
    starting?: boolean;
}

export function SessionPickerSheet({
    open,
    onOpenChange,
    sessions,
    loading = false,
    onSelect,
    starting = false,
}: SessionPickerSheetProps) {
    const { t } = useTranslation();
    const activeSessions = sessions.filter((item) => item.is_active);

    useEffect(() => {
        if (!open) return;
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            document.body.style.overflow = prev;
        };
    }, [open]);

    if (!open) return null;

    return createPortal(
        <div className="fixed inset-0 z-[200]">
            <button
                type="button"
                className="absolute inset-0 bg-black/45"
                aria-label={t('common.cancel')}
                onClick={() => onOpenChange(false)}
            />

            <div className="absolute inset-x-0 bottom-0 mx-auto w-full max-w-[430px] sm:inset-x-auto sm:bottom-auto sm:left-1/2 sm:top-1/2 sm:-translate-x-1/2 sm:-translate-y-1/2 sm:max-w-sm">
                <div
                    role="dialog"
                    aria-modal="true"
                    className={cn(
                        'relative max-h-[70vh] overflow-hidden bg-card shadow-2xl',
                        'rounded-t-[20px] p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))]',
                        'sm:rounded-2xl sm:pb-6',
                    )}
                >
                    <h2 className="text-lg font-semibold">{t('games.pickChat')}</h2>
                    <p className="mt-1 text-sm text-muted-foreground">{t('games.pickChatHint')}</p>

                    <div className="mt-4 max-h-[45vh] space-y-2 overflow-y-auto">
                        {loading ? (
                            <div className="flex justify-center py-8">
                                <Loader2 className="h-6 w-6 animate-spin text-brand" />
                            </div>
                        ) : activeSessions.length === 0 ? (
                            <p className="py-6 text-center text-sm text-muted-foreground">
                                {t('games.noActiveChats')}
                            </p>
                        ) : (
                            activeSessions.map((item) => {
                                const label =
                                    item.partner.visibility === 'Revealed' &&
                                    item.partner.display_name
                                        ? item.partner.display_name
                                        : t('common.anonymous');

                                return (
                                    <button
                                        key={item.session_id}
                                        type="button"
                                        disabled={starting}
                                        onClick={() => onSelect(item.session_id)}
                                        className="flex w-full items-center gap-3 rounded-xl border border-border bg-muted/40 p-3 text-start transition-colors hover:bg-muted disabled:opacity-60"
                                    >
                                        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand/15">
                                            <MessageCircle className="h-5 w-5 text-brand" />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate font-medium">{label}</p>
                                            {item.last_message_preview ? (
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {item.last_message_preview}
                                                </p>
                                            ) : null}
                                        </div>
                                    </button>
                                );
                            })
                        )}
                    </div>

                    <Button
                        variant="ghost"
                        className="mt-4 w-full"
                        onClick={() => onOpenChange(false)}
                        disabled={starting}
                    >
                        {t('common.cancel')}
                    </Button>
                </div>
            </div>
        </div>,
        document.body,
    );
}
