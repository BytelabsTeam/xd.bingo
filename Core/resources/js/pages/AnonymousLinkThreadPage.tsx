import { useEffect, useRef, useState } from 'react';
import { Loader2, ShieldBan } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useLocation, useNavigate, useParams } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { anonymousLinkApi } from '@/api/anonymous-link';
import { ChatComposer } from '@/components/chat/ChatComposer';
import { AnonymousMessageBubble } from '@/components/anonymous-link/AnonymousMessageBubble';
import { TopBar } from '@/components/layout/TopBar';
import { PageTransition } from '@/components/layout/PageTransition';
import { Button } from '@/components/ui/button';
import { ConfirmSheet } from '@/components/ui/confirm-sheet';
import { useToast } from '@/components/ui/toast';
import { useAuth } from '@/hooks/useAuth';
import { useLocale } from '@/hooks/useLocale';
import { getGuestSenderToken, storeGuestSenderToken } from '@/lib/guest-token';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import type { AnonymousLinkMessage } from '@/types/api';

export function AnonymousLinkThreadPage() {
    const { threadId: paramId } = useParams();
    const threadId = Number(paramId);
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { member } = useAuth();
    const navigate = useNavigate();
    const location = useLocation();
    const threadRole = (location.state as { role?: 'inbox' | 'outbox' } | null)?.role ?? 'inbox';
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const bottomRef = useRef<HTMLDivElement>(null);

    const [text, setText] = useState('');
    const [sending, setSending] = useState(false);
    const [revealingId, setRevealingId] = useState<number | null>(null);
    const [blockOpen, setBlockOpen] = useState(false);
    const [blocking, setBlocking] = useState(false);
    const [messages, setMessages] = useState<AnonymousLinkMessage[]>([]);

    const guestToken = getGuestSenderToken(threadId);

    const { data: thread, isLoading, refetch } = useQuery({
        queryKey: ['anonymous-link-thread', threadId, guestToken],
        queryFn: () => anonymousLinkApi.thread(threadId, guestToken),
        enabled: Number.isFinite(threadId) && threadId > 0,
    });

    useEffect(() => {
        if (thread?.messages) {
            setMessages(thread.messages);
        }
    }, [thread]);

    useEffect(() => {
        bottomRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [messages.length]);

    const isRecipient = threadRole === 'inbox' && !!member;

    const handleReveal = async (messageId: number) => {
        setRevealingId(messageId);
        try {
            const revealed = await anonymousLinkApi.viewMessage(messageId);
            setMessages((prev) =>
                prev.map((m) => (m.id === messageId ? { ...m, ...revealed } : m)),
            );
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setRevealingId(null);
        }
    };

    const handleLike = async (messageId: number) => {
        try {
            const liked = await anonymousLinkApi.like(messageId);
            setMessages((prev) => prev.map((m) => (m.id === messageId ? { ...m, ...liked } : m)));
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        }
    };

    const handleSend = async () => {
        const body = text.trim();
        if (!body) return;
        setSending(true);
        try {
            const sent = await anonymousLinkApi.reply(threadId, {
                content_type: 'Text',
                body,
                guest_sender_token: guestToken,
            });
            setMessages((prev) => [...prev, sent]);
            setText('');
            void refetch();
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setSending(false);
        }
    };

    const handleBlock = async () => {
        setBlocking(true);
        try {
            const senderMessage = messages.find(
                (m) => member && m.sender_id && m.sender_id !== member.id,
            );
            await anonymousLinkApi.block({
                blocked_user_id: senderMessage?.sender_id ?? undefined,
                guest_sender_token: guestToken ?? undefined,
            });
            toast({ title: t('safety.blocked') });
            setBlockOpen(false);
            navigate('/anonymous-link');
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setBlocking(false);
        }
    };

    if (isLoading) {
        return (
            <PageTransition>
                <TopBar title={t('anonymousLink.thread')} showBalance={false} />
                <div className="flex flex-1 items-center justify-center">
                    <Loader2 className="h-8 w-8 animate-spin text-muted-foreground" />
                </div>
            </PageTransition>
        );
    }

    return (
        <PageTransition>
            <TopBar
                title={thread?.anonymous_alias ?? t('anonymousLink.thread')}
                showBalance={false}
                trailing={
                    isRecipient ? (
                        <Button variant="ghost" size="sm" onClick={() => setBlockOpen(true)}>
                            <ShieldBan className="h-4 w-4" />
                        </Button>
                    ) : undefined
                }
            />

            <div className="flex min-h-0 flex-1 flex-col">
                <div className="app-scrollbar min-h-0 flex-1 space-y-3 overflow-y-auto overscroll-contain p-4">
                    {messages.map((message) => {
                        const isOwnMessage = member
                            ? message.sender_id === member.id
                            : threadRole === 'outbox';
                        return (
                            <AnonymousMessageBubble
                                key={message.id}
                                message={message}
                                isRecipient={isRecipient && !isOwnMessage}
                                locale={locale}
                                onReveal={handleReveal}
                                onLike={handleLike}
                                revealing={revealingId === message.id}
                            />
                        );
                    })}
                    <div ref={bottomRef} />
                </div>

                <ChatComposer
                    value={text}
                    onChange={setText}
                    onSend={() => void handleSend()}
                    sending={sending}
                    placeholder={t('anonymousLink.replyPlaceholder')}
                />
            </div>

            <ConfirmSheet
                open={blockOpen}
                onOpenChange={setBlockOpen}
                title={t('safety.blockConfirmTitle')}
                description={t('anonymousLink.blockDesc')}
                confirmLabel={t('safety.block')}
                cancelLabel={t('common.cancel')}
                onConfirm={() => void handleBlock()}
                confirming={blocking}
                destructive
            />
        </PageTransition>
    );
}
