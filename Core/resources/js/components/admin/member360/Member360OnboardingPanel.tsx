import { useState } from 'react';
import { ChevronDown, ChevronUp, RefreshCw, Unlock } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { adminMembersApi } from '@/api/admin/members';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { useToast } from '@/components/ui/toast';
import { useLocale } from '@/hooks/useLocale';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { formatDateTime } from '@/lib/utils';
import type { AdminMemberOnboarding } from '@/types/admin';
import { cn } from '@/lib/utils';

interface Member360OnboardingPanelProps {
    memberId: number;
    onboarding: AdminMemberOnboarding;
    onRefresh: () => void;
}

export function Member360OnboardingPanel({
    memberId,
    onboarding,
    onRefresh,
}: Member360OnboardingPanelProps) {
    const { t } = useTranslation();
    const { toast } = useToast();
    const { locale } = useLocale();
    const [transcriptOpen, setTranscriptOpen] = useState(false);
    const [actionLoading, setActionLoading] = useState<'restart' | 'allow' | null>(null);
    const session = onboarding.latest_session;
    const messages = session?.messages ?? [];

    const runAction = async (action: 'restart' | 'allow') => {
        setActionLoading(action);
        try {
            if (action === 'restart') {
                await adminMembersApi.restartOnboardingTags(memberId);
                toast({ title: t('admin.member360.onboarding.restartSuccess') });
            } else {
                await adminMembersApi.allowOnboardingTagRestart(memberId);
                toast({ title: t('admin.member360.onboarding.allowRestartSuccess') });
            }
            onRefresh();
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setActionLoading(null);
        }
    };

    return (
        <Card>
            <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
                <h3 className="font-semibold">{t('admin.member360.onboarding.title')}</h3>
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="gap-2"
                        disabled={actionLoading !== null || !onboarding.onboarding_completed}
                        onClick={() => void runAction('restart')}
                    >
                        <RefreshCw className={cn('h-4 w-4', actionLoading === 'restart' && 'animate-spin')} />
                        {t('admin.member360.onboarding.restartTags')}
                    </Button>
                    {onboarding.onboarding_tag_restart_used_at && (
                        <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            className="gap-2"
                            disabled={actionLoading !== null}
                            onClick={() => void runAction('allow')}
                        >
                            <Unlock className="h-4 w-4" />
                            {t('admin.member360.onboarding.allowRestartQuota')}
                        </Button>
                    )}
                </div>
            </CardHeader>
            <CardContent className="space-y-4 text-sm">
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Stat
                        label={t('admin.member360.onboarding.completed')}
                        value={onboarding.onboarding_completed ? t('admin.member360.yes') : t('admin.member360.no')}
                    />
                    <Stat
                        label={t('admin.member360.onboarding.sessionStatus')}
                        value={session?.status ?? t('admin.member360.none')}
                    />
                    <Stat
                        label={t('admin.member360.onboarding.sessions')}
                        value={String(onboarding.sessions_summary.total)}
                    />
                    <Stat
                        label={t('admin.member360.onboarding.abandoned')}
                        value={String(onboarding.sessions_summary.abandoned_count)}
                    />
                </div>

                <div className="grid gap-3 sm:grid-cols-2">
                    <Stat
                        label={t('admin.member360.onboarding.tagRestartAvailable')}
                        value={
                            onboarding.onboarding_tag_restart_available
                                ? t('admin.member360.yes')
                                : t('admin.member360.no')
                        }
                    />
                    <Stat
                        label={t('admin.member360.onboarding.tagRestartUsedAt')}
                        value={
                            onboarding.onboarding_tag_restart_used_at
                                ? formatDateTime(onboarding.onboarding_tag_restart_used_at, locale)
                                : t('admin.member360.none')
                        }
                    />
                </div>

                {session?.kind === 'tag_restart' && (
                    <Badge variant="secondary">{t('admin.member360.onboarding.sessionKindTagRestart')}</Badge>
                )}
                {session?.kind === 'admin_forced' && (
                    <Badge variant="secondary">{t('admin.member360.onboarding.sessionKindAdminForced')}</Badge>
                )}

                {session?.conversation_phase && (
                    <p>
                        <span className="text-muted-foreground">{t('admin.member360.onboarding.phase')}: </span>
                        <span className="font-medium">{session.conversation_phase}</span>
                    </p>
                )}

                {session?.nearby_match_estimate != null && (
                    <p>
                        <span className="text-muted-foreground">
                            {t('admin.member360.onboarding.matchEstimate')}:{' '}
                        </span>
                        <span className="font-medium">{session.nearby_match_estimate}</span>
                    </p>
                )}

                {session?.pending_location && (
                    <p>
                        <span className="text-muted-foreground">
                            {t('admin.member360.onboarding.pendingLocation')}:{' '}
                        </span>
                        <span className="font-medium">
                            {[session.pending_location.city_name, session.pending_location.province_name, session.pending_location.country_name]
                                .filter(Boolean)
                                .join(' · ')}
                        </span>
                    </p>
                )}

                {(session?.missing_requirements?.length ?? 0) > 0 && (
                    <div>
                        <p className="mb-2 text-muted-foreground">{t('admin.member360.onboarding.missing')}</p>
                        <div className="flex flex-wrap gap-1.5">
                            {session!.missing_requirements.map((req) => (
                                <Badge key={req} variant="outline">
                                    {req}
                                </Badge>
                            ))}
                        </div>
                    </div>
                )}

                {onboarding.sessions_summary.started_at && (
                    <p className="text-xs text-muted-foreground">
                        {t('admin.member360.onboarding.startedAt')}:{' '}
                        {formatDateTime(onboarding.sessions_summary.started_at, locale)}
                    </p>
                )}

                {messages.length > 0 && (
                    <div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="gap-2"
                            onClick={() => setTranscriptOpen((open) => !open)}
                        >
                            {transcriptOpen ? (
                                <ChevronUp className="h-4 w-4" />
                            ) : (
                                <ChevronDown className="h-4 w-4" />
                            )}
                            {t('admin.member360.onboarding.transcript', { count: messages.length })}
                        </Button>
                        {transcriptOpen && (
                            <ul className="mt-3 max-h-96 space-y-2 overflow-y-auto rounded-lg border bg-muted/30 p-3">
                                {messages.map((message, index) => (
                                    <li
                                        key={index}
                                        className={cn(
                                            'rounded-lg px-3 py-2',
                                            message.role === 'user'
                                                ? 'ms-6 bg-primary/10'
                                                : 'me-6 bg-background',
                                        )}
                                    >
                                        <p className="mb-1 text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">
                                            {message.role === 'user'
                                                ? t('admin.member360.onboarding.roleUser')
                                                : t('admin.member360.onboarding.roleAssistant')}
                                        </p>
                                        <p className="whitespace-pre-wrap text-sm">
                                            {message.content_type === 'image' ? (
                                                message.photo_url ? (
                                                    <img
                                                        src={message.photo_url}
                                                        alt=""
                                                        className="max-h-40 rounded-lg object-cover"
                                                    />
                                                ) : (
                                                    t('admin.member360.onboarding.imageMessage')
                                                )
                                            ) : (
                                                message.content
                                            )}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                )}

                {!session && onboarding.sessions_summary.total === 0 && (
                    <p className="text-muted-foreground">{t('admin.member360.onboarding.noSession')}</p>
                )}
            </CardContent>
        </Card>
    );
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-lg bg-muted/40 px-3 py-2">
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className="font-medium">{value}</p>
        </div>
    );
}
