import { useState } from 'react';
import { CheckCircle2, Link2, Loader2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Link, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { anonymousLinkApi } from '@/api/anonymous-link';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { LocaleToggle } from '@/components/layout/LocaleToggle';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useToast } from '@/components/ui/toast';
import { ChatComposer } from '@/components/chat/ChatComposer';
import { storeGuestSenderTokenForSlug, rememberGuestToken } from '@/lib/guest-token';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { Skeleton } from '@/components/ui/skeleton';

export function AnonymousLinkComposePage() {
    const { slug = '' } = useParams();
    const { t } = useTranslation();
    const { toast } = useToast();
    const [text, setText] = useState('');
    const [sending, setSending] = useState(false);
    const [sent, setSent] = useState(false);
    const [threadId, setThreadId] = useState<number | null>(null);

    const { data: target, isLoading, isError } = useQuery({
        queryKey: ['anonymous-link-resolve', slug],
        queryFn: () => anonymousLinkApi.resolve(slug),
        enabled: !!slug,
        retry: false,
    });

    const handleSend = async () => {
        const body = text.trim();
        if (!body || !slug) return;

        const existingToken = localStorage.getItem(`nahsenas_guest_slug_${slug}`);
        setSending(true);
        try {
            const result = await anonymousLinkApi.send({
                slug,
                content_type: 'Text',
                body,
                guest_sender_token: existingToken,
            });

            if (result.guest_sender_token) {
                storeGuestSenderTokenForSlug(slug, result.guest_sender_token);
                localStorage.setItem(`nahsenas_guest_slug_${slug}`, result.guest_sender_token);
            }

            rememberGuestToken(result.session.id, result.guest_sender_token);
            setThreadId(result.session.id);
            setSent(true);
            setText('');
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

    return (
        <PageTransition className="mx-auto flex h-dvh w-full max-w-[430px] flex-col overflow-hidden bg-background shadow-xl shadow-black/5">
            <header className="sticky top-0 z-40 border-b border-border/80 bg-card/90 backdrop-blur-md safe-top">
                <div className="flex h-14 items-center px-4">
                    <div className="flex items-center gap-2">
                        <Link2 className="h-5 w-5 text-brand" />
                        <span className="font-semibold text-brand">{t('app.name')}</span>
                    </div>
                </div>
            </header>

            <PageScroll className="flex flex-col gap-6 p-6">
                <div className="flex items-center justify-between gap-3 rounded-xl border border-border bg-muted/50 px-4 py-3">
                    <p className="text-sm font-medium text-foreground">{t('common.language')}</p>
                    <LocaleToggle className="shrink-0" />
                </div>
                {isLoading ? (
                    <Skeleton className="h-24 w-full rounded-xl" />
                ) : isError || !target ? (
                    <Card>
                        <CardContent className="p-5 text-center text-sm text-muted-foreground">
                            {t('anonymousLink.invalidLink')}
                        </CardContent>
                    </Card>
                ) : sent ? (
                    <div className="flex flex-1 flex-col items-center justify-center gap-4 text-center">
                        <CheckCircle2 className="h-14 w-14 text-brand" />
                        <h1 className="text-xl font-bold">{t('anonymousLink.sentTitle')}</h1>
                        <p className="text-sm text-muted-foreground">{t('anonymousLink.sentDesc')}</p>
                        {threadId && (
                            <Button asChild variant="outline">
                                <Link to={`/anonymous-link/thread/${threadId}`}>
                                    {t('anonymousLink.viewThread')}
                                </Link>
                            </Button>
                        )}
                    </div>
                ) : (
                    <>
                        <Card className="border-brand/20 bg-brand/5">
                            <CardContent className="p-5">
                                <p className="text-sm font-medium">{target.display_hint}</p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {t('anonymousLink.composeHint')}
                                </p>
                            </CardContent>
                        </Card>

                        <div className="mt-auto">
                            <ChatComposer
                                value={text}
                                onChange={setText}
                                onSend={() => void handleSend()}
                                sending={sending}
                                placeholder={t('anonymousLink.composePlaceholder')}
                            />
                        </div>
                    </>
                )}
            </PageScroll>
        </PageTransition>
    );
}
